<?php

namespace Tests\Feature\Returns;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Domain\Returns\Enums\ReturnStatus;
use App\Domain\Returns\Exceptions\ReturnRuleViolation;
use App\Domain\Returns\Models\ReturnRequest;
use App\Domain\Returns\Services\ReturnService;
use App\Filament\Resources\Returns\Pages\ViewReturnRequest;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class ReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $blanket;

    private Product $bottle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Http::fake();
        Storage::fake('local');
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $category = app(CategoryService::class)->create(['name' => 'Baby']);
        $make = fn (string $name, string $code, bool $returnable) => app(ProductService::class)->create([
            'type' => 'simple', 'status' => 'active', 'name' => $name, 'product_code' => $code, 'is_returnable' => $returnable,
            'category_ids' => [$category->id], 'variant' => ['regular_price' => 50000],
        ], $this->owner);
        $this->blanket = $make('Baby Blanket', 'BB1', true);
        $this->bottle = $make('Feeding Bottle', 'FB1', false);
    }

    /** Delivered order: 2 blankets (৳1,000 + ৳50 VAT, ৳100 coupon share) + 1 bottle (not returnable), ৳60 delivery. */
    private function deliveredOrder(?\DateTimeInterface $deliveredAt = null): Order
    {
        $order = OrderWorkflowTest::makeOrder('delivered', [
            'delivered_at' => $deliveredAt ?? now()->subDays(2), 'shipping_amount' => 6000,
            'subtotal_amount' => 150000, 'discount_amount' => 10000, 'vat_amount' => 5000, 'grand_total_amount' => 151000,
        ]);
        $order->items()->update(['product_id' => $this->blanket->id, 'discount_amount' => 10000]);
        $order->items()->create([
            'product_id' => $this->bottle->id, 'product_name' => 'Feeding Bottle', 'sku' => 'FB1',
            'unit_price_amount' => 50000, 'quantity' => 1, 'vat_rate_bp' => 0, 'vat_amount' => 0, 'line_total_amount' => 50000,
        ]);

        return $order->fresh();
    }

    private function blanketItemId(Order $order): int
    {
        return (int) $order->items()->where('product_id', $this->blanket->id)->value('id');
    }

    private function submit(Order $order, array $overrides = [], string $token = 'secret-token'): TestResponse
    {
        return $this->post("/api/v1/orders/{$order->reference}/returns?t={$token}", array_merge([
            'items' => [['order_item_id' => $this->blanketItemId($order), 'quantity' => 1]],
            'reason' => 'damaged',
            'details' => 'The <b>stitching</b> came apart.',
            'photos' => [UploadedFile::fake()->image('item.jpg', 800, 600)],
        ], $overrides), ['Accept' => 'application/json']);
    }

    public function test_customer_can_request_a_return_within_seven_days_with_a_photo(): void
    {
        $order = $this->deliveredOrder();
        $this->getJson("/api/v1/orders/{$order->reference}?t=secret-token")->assertOk()
            ->assertJsonPath('data.returns.can_request', true)
            ->assertJsonPath('data.returns.returnable.'.$this->blanketItemId($order), 2);

        $this->submit($order, [], 'wrong-token')->assertNotFound();
        $this->submit($order)->assertCreated()
            ->assertJsonPath('data.returns.requests.0.status', 'requested')
            ->assertJsonPath('data.returns.returnable.'.$this->blanketItemId($order), 1);

        $return = ReturnRequest::query()->sole();
        $this->assertSame($order->reference.'-R1', $return->reference);
        $this->assertSame('The stitching came apart.', $return->details);
        // Half the blanket line: (100000 − 10000 + 5000) / 2.
        $this->assertSame(47500, $return->items_amount);
        $this->assertTrue($return->delivery_refundable);
        $photo = $return->photos()->sole();
        Storage::disk('local')->assertExists($photo->path);
        $this->assertStringStartsWith("returns/{$return->id}/", $photo->path);
    }

    public function test_return_rules_are_enforced(): void
    {
        $order = $this->deliveredOrder();
        $bottleId = (int) $order->items()->where('product_id', $this->bottle->id)->value('id');

        $this->submit($order, ['photos' => []])->assertUnprocessable()->assertJsonValidationErrors(['photos'], 'error.fields');
        $this->submit($order, ['photos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])
            ->assertUnprocessable()->assertJsonValidationErrors(['photos.0'], 'error.fields');
        $this->submit($order, ['items' => [['order_item_id' => $bottleId, 'quantity' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0'], 'error.fields');
        $this->submit($order, ['items' => [['order_item_id' => $this->blanketItemId($order), 'quantity' => 3]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0'], 'error.fields');
        $this->submit($order, ['items' => [['order_item_id' => $this->blanketItemId($order), 'quantity' => 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items'], 'error.fields');

        // The window closes 7 days after delivery.
        $late = $this->deliveredOrder(now()->subDays(8));
        $this->submit($late)->assertUnprocessable()->assertJsonValidationErrors(['items' => 'window'], 'error.fields');
        $this->getJson("/api/v1/orders/{$late->reference}?t=secret-token")->assertJsonPath('data.returns.can_request', false);

        // Not before delivery.
        $shipped = OrderWorkflowTest::makeOrder('shipped');
        $shipped->items()->update(['product_id' => $this->blanket->id]);
        $this->submit($shipped)->assertUnprocessable()->assertJsonValidationErrors(['items' => 'delivered'], 'error.fields');

        $this->assertSame(0, ReturnRequest::query()->count());
    }

    public function test_quantities_cannot_be_claimed_twice_until_rejected(): void
    {
        $order = $this->deliveredOrder();
        $item = $this->blanketItemId($order);
        $this->submit($order, ['items' => [['order_item_id' => $item, 'quantity' => 2]]])->assertCreated();
        $this->submit($order)->assertUnprocessable();

        $first = ReturnRequest::query()->sole();
        app(ReturnService::class)->reject($first, $this->owner, 'Photo shows normal wear.');
        $this->submit($order)->assertCreated();
        $this->assertSame($order->reference.'-R2', ReturnRequest::query()->latest('id')->first()->reference);
    }

    public function test_delivered_at_is_set_by_the_workflow(): void
    {
        $order = OrderWorkflowTest::makeOrder('shipped');
        $this->assertNull($order->delivered_at);
        app(OrderWorkflow::class)->transition($order, OrderStatus::Delivered, $this->owner);
        $this->assertNotNull($order->fresh()->delivered_at);
    }

    public function test_refund_limits_and_payment_status(): void
    {
        $service = app(ReturnService::class);
        $order = $this->deliveredOrder();

        // Changed mind: delivery is not refunded.
        $this->submit($order, ['reason' => 'changed_mind'])->assertCreated();
        $return = ReturnRequest::query()->sole();
        $this->assertFalse($return->delivery_refundable);
        $this->assertSame(47500, $service->maxRefund($return));

        try {
            $service->recordRefund($return, $this->owner, '475', 'bkash', 'TX1');
            $this->fail('Refund before approval');
        } catch (ReturnRuleViolation $e) {
            $this->assertSame('status', $e->field);
        }
        $service->approve($return, $this->owner);
        try {
            $service->recordRefund($return->fresh(), $this->owner, '475.01', 'bkash', 'TX1');
            $this->fail('Refund above the maximum');
        } catch (ReturnRuleViolation $e) {
            $this->assertSame('refund_amount', $e->field);
        }
        $service->recordRefund($return->fresh(), $this->owner, '475', 'bkash', 'TX1');
        $order->refresh();
        $this->assertSame(ReturnStatus::Refunded, $return->fresh()->status);
        $this->assertSame(PaymentStatus::PartiallyRefunded, $order->payment_status);
        $this->assertSame('payment_status', $order->statusHistory()->latest('id')->first()->field);

        // Damaged: the second blanket plus the ৳60 delivery charge.
        $this->submit($order)->assertCreated();
        $second = ReturnRequest::query()->latest('id')->first();
        $this->assertSame(47500 + 6000, $service->maxRefund($second));
    }

    public function test_staff_permissions_and_admin_actions(): void
    {
        $order = $this->deliveredOrder();
        $this->submit($order)->assertCreated();
        $return = ReturnRequest::query()->sole();
        $service = app(ReturnService::class);

        $editor = User::factory()->staff(StaffRole::ContentEditor)->create();
        try {
            $service->approve($return, $editor);
            $this->fail('Content editors cannot approve returns');
        } catch (AuthorizationException) {
            $this->assertSame(ReturnStatus::Requested, $return->fresh()->status);
        }

        Filament::setCurrentPanel('admin');
        $this->actingAs($editor);
        $this->get('/admin/returns')->assertForbidden();
        $this->get(route('filament.admin.returns.photo', $return->photos()->sole()))->assertForbidden();

        // Order & Support can approve but not record refunds.
        $support = User::factory()->staff(StaffRole::OrderSupport)->create();
        $this->actingAs($support);
        $this->get('/admin/returns')->assertOk()->assertSee($return->reference);
        $this->get(route('filament.admin.returns.photo', $return->photos()->sole()))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        Livewire::test(ViewReturnRequest::class, ['record' => $return->reference])
            ->callAction('approve', ['note' => 'Pickup arranged'])
            ->assertHasNoActionErrors()
            ->assertActionHidden('refund');
        $this->assertSame(ReturnStatus::Approved, $return->fresh()->status);
        $this->assertSame($support->id, $return->fresh()->decided_by);

        $manager = User::factory()->staff(StaffRole::Manager)->create();
        $this->actingAs($manager);
        Livewire::test(ViewReturnRequest::class, ['record' => $return->reference])
            ->callAction('refund', ['amount' => '535', 'method' => 'nagad', 'reference' => 'NG-77'])
            ->assertHasNoActionErrors();
        $fresh = $return->fresh();
        $this->assertSame(ReturnStatus::Refunded, $fresh->status);
        $this->assertSame(53500, $fresh->refund_amount);
        $this->assertSame($manager->id, $fresh->refunded_by);
    }
}
