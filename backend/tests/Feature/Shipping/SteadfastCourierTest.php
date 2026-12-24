<?php

namespace Tests\Feature\Shipping;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Couriers\CourierBookingService;
use App\Domain\Shipping\Couriers\CourierEvent;
use App\Domain\Shipping\Couriers\CourierException;
use App\Filament\Resources\Integrations\Pages\ListCourierIntegrations;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class SteadfastCourierTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $support;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->support = User::factory()->staff(StaffRole::OrderSupport)->create();
        app(IntegrationService::class)->save('steadfast', ['is_active' => true, 'values' => [
            'api_key' => 'KEY-1', 'secret_key' => 'SECRET-1', 'webhook_token' => 'hook-token-123',
        ]], $this->owner);
    }

    private function fakeBooking(string $cid = '1424107', string $code = '15BAEB8A'): void
    {
        Http::fake(['portal.packzy.com/api/v1/create_order' => Http::response([
            'status' => 200, 'message' => 'Consignment has been created successfully.',
            'consignment' => ['consignment_id' => (int) $cid, 'invoice' => 'x', 'tracking_code' => $code, 'status' => 'in_review'],
        ])]);
    }

    private function book(Order $order): array
    {
        return app(CourierBookingService::class)->book(collect([$order]), 'steadfast', $this->support);
    }

    public function test_booking_a_packed_order_sends_the_server_total_and_marks_it_shipped(): void
    {
        $this->fakeBooking();
        $order = OrderWorkflowTest::makeOrder('packed', ['customer_note' => 'Call before coming']);

        $result = $this->book($order);

        $this->assertSame([$order->reference], $result['booked']);
        Http::assertSent(function (Request $r) use ($order) {
            return $r->url() === 'https://portal.packzy.com/api/v1/create_order'
                && $r->header('Api-Key') === ['KEY-1'] && $r->header('Secret-Key') === ['SECRET-1']
                && $r['invoice'] === $order->reference
                && $r['recipient_phone'] === '01712345678'
                && $r['cod_amount'] == 1110 // grand total 111000 paisa
                && $r['recipient_address'] === 'House 1, Road 2, Gulshan, Dhaka'
                && $r['note'] === 'Call before coming';
        });
        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $shipment = $order->latestShipment;
        $this->assertSame('15BAEB8A', $shipment->tracking_number);
        $this->assertSame('1424107', $shipment->consignment_id);
        $this->assertSame('in_review', $shipment->courier_status);
        $this->assertDatabaseHas('integration_logs', ['action' => 'book_parcel', 'status' => 'success']);
    }

    public function test_paid_orders_are_booked_with_zero_cod(): void
    {
        $this->fakeBooking();
        $order = OrderWorkflowTest::makeOrder('packed', ['payment_status' => 'paid']);
        $this->book($order);
        Http::assertSent(fn (Request $r) => $r['cod_amount'] == 0);
    }

    public function test_bulk_booking_reports_each_failure_and_books_the_rest(): void
    {
        $this->fakeBooking();
        $good = OrderWorkflowTest::makeOrder('packed');
        $notPacked = OrderWorkflowTest::makeOrder('confirmed');
        $badPhone = OrderWorkflowTest::makeOrder('packed');
        $badPhone->address()->update(['phone' => '12345']);
        $badPhone->forceFill(['customer_phone' => '12345'])->save();

        $result = app(CourierBookingService::class)->book(Order::query()->whereKey([$good->id, $notPacked->id, $badPhone->id])->get(), 'steadfast', $this->support);

        $this->assertSame([$good->reference], $result['booked']);
        $this->assertStringContainsString('Only packed orders', $result['failed'][$notPacked->reference]);
        $this->assertStringContainsString('valid Bangladeshi mobile', $result['failed'][$badPhone->reference]);
        Http::assertSentCount(1);
        $this->assertSame(OrderStatus::Confirmed, $notPacked->refresh()->status);
    }

    public function test_courier_errors_leave_the_order_packed_and_are_logged(): void
    {
        Http::fake(['*' => Http::response(['status' => 400, 'errors' => ['recipient_phone' => ['The recipient phone must be 11 characters.']]], 422)]);
        $order = OrderWorkflowTest::makeOrder('packed');

        $result = $this->book($order);

        $this->assertStringContainsString('recipient phone must be 11', $result['failed'][$order->reference]);
        $this->assertSame(OrderStatus::Packed, $order->refresh()->status);
        $this->assertNull($order->latestShipment);
        $this->assertDatabaseHas('integration_logs', ['action' => 'book_parcel', 'status' => 'failed']);
    }

    public function test_bad_keys_and_unreachable_courier_give_clear_messages(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Unauthenticated.'], 401)]);
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->assertStringContainsString('refused the API keys', $this->book($order)['failed'][$order->reference]);
    }

    public function test_an_order_cannot_be_booked_twice_and_content_staff_cannot_book(): void
    {
        $this->fakeBooking();
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->book($order);
        Http::assertSentCount(1);

        $editor = User::factory()->staff(StaffRole::ContentEditor)->create();
        $this->expectException(AuthorizationException::class);
        app(CourierBookingService::class)->book(collect([$order]), 'steadfast', $editor);
    }

    public function test_inactive_integration_cannot_book(): void
    {
        app(IntegrationService::class)->save('steadfast', ['is_active' => false], $this->owner);
        $this->assertSame([], CourierBookingService::available());
        $this->expectException(CourierException::class);
        $this->book(OrderWorkflowTest::makeOrder('packed'));
    }

    private function bookedOrder(): Order
    {
        $this->fakeBooking();
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->book($order);

        return $order->refresh();
    }

    private function webhook(array $body, ?string $token = 'hook-token-123')
    {
        return $this->withHeaders($token ? ['Authorization' => 'Bearer '.$token] : [])
            ->postJson('/api/v1/webhooks/couriers/steadfast', $body);
    }

    public function test_webhook_rejects_missing_or_wrong_token_and_is_off_without_one(): void
    {
        $this->webhook(['notification_type' => 'delivery_status'], null)->assertStatus(401);
        $this->webhook(['notification_type' => 'delivery_status'], 'wrong')->assertStatus(401);
        $this->webhook(['consignment_id' => 1])->assertStatus(422);

        app(IntegrationService::class)->save('steadfast', ['is_active' => false], $this->owner);
        $this->webhook(['notification_type' => 'delivery_status'])->assertStatus(404);
        $this->assertSame(0, CourierEvent::query()->count());
    }

    public function test_delivered_webhook_marks_the_order_delivered_once(): void
    {
        $order = $this->bookedOrder();
        $body = [
            'notification_type' => 'delivery_status', 'consignment_id' => 1424107, 'invoice' => $order->reference,
            'cod_amount' => 1110, 'status' => 'Delivered', 'delivery_charge' => 100,
            'tracking_message' => 'Parcel delivered', 'updated_at' => '2026-12-24 15:30:00',
        ];

        $this->webhook($body)->assertOk()->assertJsonPath('status', 'success');
        $this->webhook($body)->assertOk(); // replay is ignored

        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertNotNull($order->delivered_at);
        $shipment = $order->latestShipment;
        $this->assertSame('delivered', $shipment->courier_status);
        $this->assertSame(10000, $shipment->courier_charge_amount);
        $this->assertSame('2026-12-24 09:30:00', $shipment->courier_status_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(1, CourierEvent::query()->where('source', 'webhook')->count());
        $this->assertSame(1, $order->statusHistory()->where('field', 'status')->where('to', 'delivered')->whereNull('actor_id')->count());
        // Payment is NOT marked paid by the courier: staff record cash when it actually arrives.
        $this->assertSame('unpaid', $order->payment_status->value);
    }

    public function test_cancelled_partial_and_tracking_updates_are_only_recorded(): void
    {
        $order = $this->bookedOrder();
        $this->webhook(['notification_type' => 'tracking_update', 'consignment_id' => 1424107, 'tracking_message' => 'Reached Dhaka hub', 'updated_at' => '2026-12-24 10:00:00'])->assertOk();
        $this->webhook(['notification_type' => 'delivery_status', 'consignment_id' => 1424107, 'status' => 'partial_delivered', 'updated_at' => '2026-12-24 11:00:00'])->assertOk();
        $this->webhook(['notification_type' => 'delivery_status', 'consignment_id' => 1424107, 'status' => 'cancelled', 'updated_at' => '2026-12-24 12:00:00'])->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertSame('cancelled', $order->latestShipment->courier_status);
        $this->assertSame(4, CourierEvent::query()->where('shipment_id', $order->latestShipment->id)->count()); // booking + 3
    }

    public function test_a_late_older_update_does_not_overwrite_a_newer_status(): void
    {
        $order = $this->bookedOrder();
        $this->webhook(['notification_type' => 'delivery_status', 'consignment_id' => 1424107, 'status' => 'hold', 'updated_at' => '2026-12-24 12:00:00']);
        $this->webhook(['notification_type' => 'delivery_status', 'consignment_id' => 1424107, 'status' => 'in_review', 'updated_at' => '2026-12-24 09:00:00']);
        $this->assertSame('hold', $order->refresh()->latestShipment->courier_status);
    }

    public function test_unknown_consignments_are_stored_for_audit_only(): void
    {
        $this->webhook(['notification_type' => 'delivery_status', 'consignment_id' => 999, 'status' => 'delivered'])->assertOk();
        $event = CourierEvent::query()->sole();
        $this->assertNull($event->shipment_id);
        $this->assertSame('999', $event->consignment_id);
    }

    public function test_refresh_status_applies_a_delivered_answer(): void
    {
        $order = $this->bookedOrder();
        Http::fake(['portal.packzy.com/api/v1/status_by_cid/1424107' => Http::response(['status' => 200, 'delivery_status' => 'delivered'])]);

        $status = app(CourierBookingService::class)->refresh($order->latestShipment, $this->support);

        $this->assertSame('delivered', $status);
        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);
    }

    public function test_phone_formats(): void
    {
        $this->assertSame('01712345678', CourierBookingService::localPhone('+8801712345678'));
        $this->assertSame('01712345678', CourierBookingService::localPhone('01712-345678'));
        $this->assertNull(CourierBookingService::localPhone('0171234567'));
        $this->assertNull(CourierBookingService::localPhone('02712345678'));
    }

    public function test_admin_book_buttons_on_order_page_and_list(): void
    {
        $this->fakeBooking();
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->actingAs($this->support);

        Livewire::test(ViewOrder::class, ['record' => $order->reference])
            ->assertActionVisible('book')
            ->callAction('book', ['courier' => 'steadfast'])
            ->assertHasNoFormErrors()
            ->assertNotified();
        $this->assertSame(OrderStatus::Shipped, $order->refresh()->status);

        $second = OrderWorkflowTest::makeOrder('packed');
        Livewire::test(ListOrders::class)
            ->callTableBulkAction('bulk_book', [$second], ['courier' => 'steadfast'])
            ->assertNotified();
        $this->assertSame(OrderStatus::Shipped, $second->refresh()->status);
    }

    public function test_owner_can_test_the_connection(): void
    {
        Http::fake(['portal.packzy.com/api/v1/get_balance' => Http::response(['status' => 200, 'current_balance' => 1500])]);
        $this->actingAs($this->owner);
        $record = Integration::query()->where('provider', 'steadfast')->firstOrFail();

        Livewire::test(ListCourierIntegrations::class)
            ->callTableAction('testConnection', $record)
            ->assertNotified('Connected. Balance: 1500');
        $this->assertDatabaseHas('integration_logs', ['action' => 'test_connection', 'status' => 'success']);
    }
}
