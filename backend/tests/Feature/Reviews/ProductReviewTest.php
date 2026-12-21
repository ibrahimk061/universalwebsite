<?php

namespace Tests\Feature\Reviews;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Customers\Services\CustomerAuthService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Orders\Models\Order;
use App\Domain\Reviews\Enums\ReviewStatus;
use App\Domain\Reviews\Exceptions\ReviewRuleViolation;
use App\Domain\Reviews\Models\ProductReview;
use App\Domain\Reviews\Services\ReviewService;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class ProductReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $blanket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Http::fake();
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $category = app(CategoryService::class)->create(['name' => 'Baby']);
        $this->blanket = app(ProductService::class)->create([
            'type' => 'simple', 'status' => 'active', 'name' => 'Baby Blanket', 'product_code' => 'BB1',
            'category_ids' => [$category->id], 'variant' => ['regular_price' => 50000],
        ], $this->owner);
    }

    private function customer(string $name = 'Rina Khatun'): User
    {
        return User::factory()->customer()->create(['name' => $name]);
    }

    private function order(User $customer, string $status, ?Product $product = null): Order
    {
        $order = OrderWorkflowTest::makeOrder($status, ['user_id' => $customer->id]);
        $order->items()->create([
            'product_id' => ($product ?? $this->blanket)->id, 'product_name' => 'Baby Blanket', 'sku' => 'BB1',
            'unit_price_amount' => 50000, 'quantity' => 1, 'vat_rate_bp' => 0, 'vat_amount' => 0, 'line_total_amount' => 50000,
        ]);

        return $order;
    }

    private function submit(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/me/reviews', array_merge([
            'product_id' => $this->blanket->id, 'rating' => 5, 'title' => 'So soft', 'body' => 'Lovely <b>soft</b> blanket, washes well.',
        ], $overrides));
    }

    public function test_only_customers_with_a_delivered_order_can_review_once(): void
    {
        $this->postJson('/api/v1/me/reviews', [])->assertUnauthorized();

        $buyer = $this->customer();
        $this->order($buyer, 'shipped');
        Sanctum::actingAs($buyer, [CustomerAuthService::TOKEN_ABILITY]);
        $this->submit()->assertUnprocessable()->assertJsonValidationErrors(['product_id' => 'delivered orders'], 'error.fields');
        $this->getJson('/api/v1/me/reviewable')->assertOk()->assertJsonCount(0, 'data');

        $this->order($buyer, 'delivered');
        $this->getJson('/api/v1/me/reviewable')->assertOk()->assertJsonPath('data.0.name', 'Baby Blanket');
        $this->submit(['rating' => 6])->assertUnprocessable()->assertJsonValidationErrors('rating', 'error.fields');
        $this->submit(['body' => 'short'])->assertUnprocessable()->assertJsonValidationErrors('body', 'error.fields');
        $this->submit()->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->submit()->assertUnprocessable()->assertJsonValidationErrors(['product_id' => 'already reviewed'], 'error.fields');
        $this->getJson('/api/v1/me/reviewable')->assertOk()->assertJsonCount(0, 'data');

        $review = ProductReview::query()->sole();
        $this->assertSame('Lovely soft blanket, washes well.', $review->body); // tags stripped
        $this->assertNotNull($review->order_item_id);

        // Someone else's delivered order does not make this customer a verified buyer.
        Sanctum::actingAs($this->customer('Other Person'), [CustomerAuthService::TOKEN_ABILITY]);
        $this->submit()->assertUnprocessable()->assertJsonValidationErrors('product_id', 'error.fields');
    }

    public function test_reviews_are_hidden_until_approved_and_the_rating_follows_approved_ones_only(): void
    {
        config(['store.revalidate_url' => 'https://shop.example/api/revalidate/', 'store.storefront_secret' => str_repeat('s', 40)]);
        $service = app(ReviewService::class);
        $make = function (string $name, int $rating) use ($service) {
            $c = $this->customer($name);
            $this->order($c, 'delivered');

            return $service->submit($c, ['product_id' => $this->blanket->id, 'rating' => $rating, 'body' => 'Good quality for the price.']);
        };
        $a = $make('Rina Khatun', 5);
        $b = $make('Sumon', 3);
        $c = $make('Spam Bot', 1);

        $this->getJson('/api/v1/products/baby-blanket')->assertOk()->assertJsonPath('data.rating', null);
        $this->getJson('/api/v1/products/baby-blanket/reviews')->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('summary.count', 0);

        $service->approve($a, $this->owner);
        $service->approve($b, $this->owner);
        $service->reject($c, $this->owner);

        $this->getJson('/api/v1/products/baby-blanket')->assertOk()
            ->assertJsonPath('data.rating.count', 2)
            ->assertJsonPath('data.rating.average', 4);
        $this->getJson('/api/v1/products/baby-blanket/reviews')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.author', 'Rina K.')  // first name + initial only
            ->assertJsonPath('data.0.author', 'Sumon')
            ->assertJsonPath('data.0.verified_buyer', true)
            ->assertJsonPath('summary.distribution.5', 1)
            ->assertJsonPath('summary.distribution.1', 0);

        // Un-approving moves the numbers back.
        $service->reject($a, $this->owner);
        $this->assertSame(1, $this->blanket->fresh()->reviews_count);
        $this->assertSame('3.00', $this->blanket->fresh()->rating_avg);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'reviews', 'causer_id' => $this->owner->id]);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/api/revalidate/') && $r['tags'] === ['products']);
    }

    public function test_only_staff_with_reviews_permission_moderate(): void
    {
        $buyer = $this->customer();
        $this->order($buyer, 'delivered');
        $review = app(ReviewService::class)->submit($buyer, ['product_id' => $this->blanket->id, 'rating' => 4, 'body' => 'Nice and warm blanket.']);

        $support = User::factory()->staff(StaffRole::OrderSupport)->create();
        try {
            app(ReviewService::class)->approve($review, $support);
            $this->fail('Order support should not moderate reviews');
        } catch (AuthorizationException) {
            $this->assertSame(ReviewStatus::Pending, $review->fresh()->status);
        }

        Filament::setCurrentPanel('admin');
        $this->actingAs($support);
        $this->get('/admin/reviews')->assertForbidden();

        $editor = User::factory()->staff(StaffRole::ContentEditor)->create();
        $this->actingAs($editor);
        Livewire::test(ListReviews::class)
            ->assertCanSeeTableRecords([$review])
            ->callTableAction('approve', $review)
            ->assertHasNoTableActionErrors();
        $this->assertSame(ReviewStatus::Approved, $review->fresh()->status);
        $this->assertSame($editor->id, $review->fresh()->moderated_by);
    }

    public function test_staff_accounts_cannot_post_reviews(): void
    {
        $this->order($this->owner, 'delivered');
        Sanctum::actingAs($this->owner, [CustomerAuthService::TOKEN_ABILITY]);
        $this->submit()->assertUnauthorized(); // customer routes refuse staff accounts
        $this->expectException(ReviewRuleViolation::class);
        app(ReviewService::class)->submit($this->owner, ['product_id' => $this->blanket->id, 'rating' => 5, 'body' => 'Staff writing a review.']);
    }
}
