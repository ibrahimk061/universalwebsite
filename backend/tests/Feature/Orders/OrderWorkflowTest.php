<?php

namespace Tests\Feature\Orders;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Orders\Enums\FulfilmentStatus;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Exceptions\OrderRuleViolation;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private OrderWorkflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->workflow = app(OrderWorkflow::class);
    }

    public static function makeOrder(string $status = 'pending', array $overrides = []): Order
    {
        $order = new Order;
        $order->forceFill(array_merge([
            'reference' => 'ORD-'.strtoupper(Str::random(6)),
            'access_token_hash' => Order::hashToken('secret-token'),
            'customer_name' => 'Rahima', 'customer_phone' => '+8801712345678',
            'status' => $status, 'payment_status' => 'unpaid', 'fulfilment_status' => 'unfulfilled',
            'payment_method' => 'cod', 'currency' => 'BDT',
            'subtotal_amount' => 100000, 'vat_amount' => 5000, 'shipping_amount' => 6000, 'grand_total_amount' => 111000,
            'shipping_method_title' => 'Home delivery', 'placed_at' => now(),
        ], $overrides))->save();
        $order->address()->create([
            'recipient_name' => 'Rahima', 'phone' => '+8801712345678', 'district' => 'Dhaka',
            'police_station' => 'Gulshan', 'address_line' => 'House 1, Road 2',
        ]);
        $order->items()->create([
            'product_name' => 'Baby Blanket', 'sku' => 'BB-1', 'unit_price_amount' => 50000, 'quantity' => 2,
            'vat_rate_bp' => 500, 'vat_amount' => 5000, 'line_total_amount' => 100000,
        ]);

        return $order;
    }

    private function staff(StaffRole $role): User
    {
        return User::factory()->staff($role)->create();
    }

    public function test_happy_path_to_delivered_and_cash_collected_with_history(): void
    {
        $support = $this->staff(StaffRole::OrderSupport);
        $order = self::makeOrder();

        $this->workflow->transition($order, OrderStatus::Confirmed, $support, 'Called, all in stock');
        $this->assertNotNull($order->confirmed_at);
        $this->workflow->transition($order, OrderStatus::Processing, $support);
        $this->workflow->transition($order, OrderStatus::Packed, $support);
        $this->assertSame(FulfilmentStatus::Packed, $order->fulfilment_status);
        $this->workflow->ship($order, $support, 'steadfast', 'SF123');
        $this->workflow->transition($order, OrderStatus::Delivered, $support);
        $this->workflow->markCodCollected($order, $support);

        $order->refresh();
        $this->assertSame([OrderStatus::Delivered, PaymentStatus::Paid, FulfilmentStatus::Delivered],
            [$order->status, $order->payment_status, $order->fulfilment_status]);
        $shipment = $order->shipments()->sole();
        $this->assertSame(['steadfast', 'SF123', 'delivered', 111000], [$shipment->courier, $shipment->tracking_number, $shipment->status, $shipment->cod_collected_amount]);

        $history = $order->statusHistory()->get();
        $this->assertSame(
            ['confirmed', 'processing', 'packed', 'packed', 'shipped', 'shipped', 'delivered', 'delivered', 'paid'],
            $history->pluck('to')->all(),
        );
        $this->assertTrue($history->every(fn ($h) => $h->actor_id === $support->id));
    }

    public function test_illegal_transitions_are_rejected(): void
    {
        $owner = $this->staff(StaffRole::Owner);
        $order = self::makeOrder();

        foreach ([OrderStatus::Delivered, OrderStatus::Packed, OrderStatus::Returned, OrderStatus::Refunded] as $to) {
            try {
                $this->workflow->transition($order, $to, $owner);
                $this->fail("pending → {$to->value} should be rejected");
            } catch (OrderRuleViolation) {
                $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
            }
        }

        $this->expectException(OrderRuleViolation::class);
        $this->workflow->transition($order, OrderStatus::Shipped, $owner); // must use ship()
    }

    public function test_cash_cannot_be_recorded_before_shipping_or_twice(): void
    {
        $owner = $this->staff(StaffRole::Owner);
        $order = self::makeOrder('confirmed');

        try {
            $this->workflow->markCodCollected($order, $owner);
            $this->fail('Should not record cash before shipping');
        } catch (OrderRuleViolation) {
        }

        $shipped = self::makeOrder('shipped');
        $this->workflow->markCodCollected($shipped, $owner);
        $this->expectException(OrderRuleViolation::class);
        $this->workflow->markCodCollected($shipped, $owner);
    }

    public function test_d8_cancel_rules_by_role(): void
    {
        $support = $this->staff(StaffRole::OrderSupport);
        $manager = $this->staff(StaffRole::Manager);

        // Order & Support can cancel pending and on-hold orders.
        $this->workflow->cancel(self::makeOrder('pending'), $support, 'Customer asked');
        $this->workflow->cancel(self::makeOrder('on_hold'), $support, 'No answer');

        // After confirmation only a Manager/Owner can cancel, until shipped.
        $confirmed = self::makeOrder('confirmed');
        $this->assertFalse($this->workflow->canCancel($confirmed, $support));
        try {
            $this->workflow->cancel($confirmed, $support, 'Out of stock');
            $this->fail('Order & Support must not cancel a confirmed order');
        } catch (AuthorizationException) {
            $this->assertSame(OrderStatus::Confirmed, $confirmed->fresh()->status);
        }
        $this->assertTrue($this->workflow->canCancel($confirmed, $manager));
        $this->workflow->cancel($confirmed, $manager, 'Out of stock');
        $this->assertSame('Out of stock', $confirmed->fresh()->cancel_reason);
        $this->assertNotNull($confirmed->fresh()->cancelled_at);

        // Shipped orders cannot be cancelled at all, and a reason is required.
        $this->assertFalse($this->workflow->canCancel(self::makeOrder('shipped'), $manager));
        $this->expectException(OrderRuleViolation::class);
        $this->workflow->cancel(self::makeOrder('pending'), $manager, '  ');
    }

    public function test_roles_without_order_permissions_are_refused(): void
    {
        $editor = $this->staff(StaffRole::ContentEditor);
        $this->expectException(AuthorizationException::class);
        $this->workflow->transition(self::makeOrder(), OrderStatus::Confirmed, $editor);
    }

    public function test_customer_cancel_api_only_while_pending(): void
    {
        $order = self::makeOrder();
        $this->postJson("/api/v1/orders/{$order->reference}/cancel")->assertNotFound();
        $this->postJson("/api/v1/orders/{$order->reference}/cancel?t=secret-token", ['reason' => 'Ordered twice'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.can_cancel', false);
        $this->assertSame('Cancelled by customer: Ordered twice', $order->fresh()->cancel_reason);
        $this->assertNull($order->statusHistory()->latest('id')->first()->actor_id);

        $confirmed = self::makeOrder('confirmed');
        $this->postJson("/api/v1/orders/{$confirmed->reference}/cancel?t=secret-token")
            ->assertStatus(409)->assertJsonPath('error.code', 'cannot_cancel');
        $this->assertSame(OrderStatus::Confirmed, $confirmed->fresh()->status);
    }
}
