<?php

namespace Tests\Feature\Customers;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Customers\Services\CustomerAuthService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Wishlist\Models\WishlistItem;
use App\Domain\Wishlist\Services\WishlistService;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WishlistApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->category = app(CategoryService::class)->create(['name' => 'Toys']);
    }

    private function product(string $name, string $status = 'active'): Product
    {
        return app(ProductService::class)->create([
            'type' => 'simple', 'name' => $name, 'product_code' => strtoupper(substr(md5($name), 0, 8)),
            'category_ids' => [$this->category->id], 'status' => $status, 'variant' => ['regular_price' => 50000],
        ], $this->owner);
    }

    private function signIn(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, [CustomerAuthService::TOKEN_ABILITY]);

        return $user;
    }

    public function test_add_list_and_remove_with_newest_first(): void
    {
        $bear = $this->product('Teddy Bear');
        $car = $this->product('Toy Car');
        $this->signIn();

        $this->postJson('/api/v1/me/wishlist', ['product_id' => $bear->id])->assertCreated()->assertJsonPath('data', [$bear->id]);
        $this->travel(1)->seconds();
        $this->postJson('/api/v1/me/wishlist', ['product_id' => $car->id])->assertCreated();
        $this->postJson('/api/v1/me/wishlist', ['product_id' => $car->id])->assertCreated(); // twice is fine

        $this->getJson('/api/v1/me/wishlist')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'toy-car')->assertJsonPath('data.1.slug', 'teddy-bear')
            ->assertJsonPath('data.0.price.min.amount', 50000);
        $this->assertEqualsCanonicalizing([$bear->id, $car->id], $this->getJson('/api/v1/me/wishlist/ids')->json('data'));

        $this->deleteJson('/api/v1/me/wishlist/'.$bear->id)->assertOk()->assertJsonPath('data', [$car->id]);
        $this->deleteJson('/api/v1/me/wishlist/'.$bear->id)->assertOk();
    }

    public function test_hidden_products_cannot_be_added_and_drop_out_of_the_list(): void
    {
        $draft = $this->product('Secret Toy', 'draft');
        $bear = $this->product('Teddy Bear');
        $user = $this->signIn();

        $this->postJson('/api/v1/me/wishlist', ['product_id' => $draft->id])->assertStatus(422);
        $this->postJson('/api/v1/me/wishlist', ['product_id' => 999999])->assertStatus(422);
        $this->postJson('/api/v1/me/wishlist', ['product_id' => 'x'])->assertStatus(422);

        $this->postJson('/api/v1/me/wishlist', ['product_id' => $bear->id])->assertCreated();
        $bear->forceFill(['status' => 'draft'])->save();
        $this->getJson('/api/v1/me/wishlist')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/me/wishlist/ids')->assertJsonPath('data', []);
        $this->assertSame(1, WishlistItem::query()->where('user_id', $user->id)->count()); // kept, shown again if republished
    }

    public function test_each_customer_sees_only_their_own_and_guests_are_refused(): void
    {
        $bear = $this->product('Teddy Bear');
        $other = User::factory()->create();
        app(WishlistService::class)->add($other, $bear->id);

        $this->getJson('/api/v1/me/wishlist')->assertUnauthorized();
        $this->postJson('/api/v1/me/wishlist', ['product_id' => $bear->id])->assertUnauthorized();

        $this->signIn();
        $this->getJson('/api/v1/me/wishlist')->assertJsonCount(0, 'data');
        $this->deleteJson('/api/v1/me/wishlist/'.$bear->id)->assertOk();
        $this->assertSame(1, WishlistItem::query()->where('user_id', $other->id)->count());
    }
}
