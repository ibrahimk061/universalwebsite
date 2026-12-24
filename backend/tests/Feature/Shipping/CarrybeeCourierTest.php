<?php

namespace Tests\Feature\Shipping;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Couriers\CourierBookingService;
use App\Domain\Shipping\Couriers\CourierEvent;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class CarrybeeCourierTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://developers.carrybee.com/api/v2';

    private User $owner;

    private User $support;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->support = User::factory()->staff(StaffRole::OrderSupport)->create();
        app(IntegrationService::class)->save('carrybee', ['is_active' => true, 'values' => [
            'client_id' => 'cb-id', 'client_secret' => 'cb-secret', 'client_context' => 'cb-ctx',
            'store_id' => '77', 'webhook_secret' => 'cb-hook-1',
        ]], $this->owner);
    }

    private function fakeCarrybee(array $extra = []): void
    {
        Http::fake($extra + [
            self::BASE.'/address-details' => Http::response(['error' => false, 'data' => ['city_id' => 14, 'zone_id' => 1021]]),
            self::BASE.'/orders' => Http::response(['error' => false, 'message' => 'Order created', 'data' => ['order' => ['consignment_id' => 'CB2412ABC']]]),
        ]);
    }

    private function book(Order $order): array
    {
        return app(CourierBookingService::class)->book(collect([$order]), 'carrybee', $this->support);
    }

    public function test_booking_sends_headers_resolved_area_quantity_and_whole_taka(): void
    {
        $this->fakeCarrybee();
        $order = OrderWorkflowTest::makeOrder('packed', ['customer_note' => 'Gate 2']);

        $result = $this->book($order);

        $this->assertSame([$order->reference], $result['booked'], json_encode($result['failed']));
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE.'/orders'
            && $r->hasHeader('Client-ID', 'cb-id') && $r->hasHeader('Client-Secret', 'cb-secret') && $r->hasHeader('Client-Context', 'cb-ctx')
            && $r['store_id'] === '77' && $r['merchant_order_id'] === $order->reference
            && $r['city_id'] === 14 && $r['zone_id'] === 1021
            && $r['collectable_amount'] === 1110 && $r['item_quantity'] === 2 && $r['item_weight'] === 500
            && $r['delivery_type'] === 1 && $r['special_instruction'] === 'Gate 2');
        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertSame('CB2412ABC', $order->latestShipment->consignment_id);
    }

    public function test_unknown_area_and_over_limit_cod_fail_without_booking(): void
    {
        $this->fakeCarrybee([self::BASE.'/address-details' => Http::response(['error' => true, 'message' => 'Not found'], 404)]);
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->assertStringContainsString('city and zone', $this->book($order)['failed'][$order->reference]);

        $big = OrderWorkflowTest::makeOrder('packed', ['grand_total_amount' => 10_000_100]); // 100,001 Tk
        $this->assertStringContainsString('at most 100,000 Tk', $this->book($big)['failed'][$big->reference]);
        Http::assertNotSent(fn (Request $r) => $r->url() === self::BASE.'/orders');
        $this->assertSame(OrderStatus::Packed, $big->refresh()->status);
    }

    public function test_error_flag_in_a_200_answer_is_a_failure(): void
    {
        $this->fakeCarrybee([self::BASE.'/orders' => Http::response(['error' => true, 'message' => 'Validation failed', 'errors' => ['recipient_phone' => ['Invalid phone']]])]);
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->assertStringContainsString('recipient_phone: Invalid phone', $this->book($order)['failed'][$order->reference]);
    }

    public function test_refresh_reads_transfer_status(): void
    {
        $this->fakeCarrybee([self::BASE.'/orders/CB2412ABC/details' => Http::response(['error' => false, 'data' => ['transfer_status' => 'Delivered']])]);
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->book($order);
        $this->assertSame('delivered', app(CourierBookingService::class)->refresh($order->refresh()->latestShipment, $this->support));
        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);
    }

    private function webhook(array $body, ?string $sig = 'cb-hook-1')
    {
        return $this->withHeaders($sig ? ['X-Carrybee-Webhook-Signature' => $sig] : [])
            ->postJson('/api/v1/webhooks/couriers/carrybee', $body);
    }

    public function test_webhook_verification_and_signature(): void
    {
        $this->webhook([])->assertStatus(202)->assertHeader('X-CB-Webhook-Integration-Header', '40489fe0-9386-4fc9-8e92-2b2fcb9d451c');
        $this->webhook(['event' => 'order.delivered'], 'nope')->assertStatus(401);
        $this->webhook(['event' => 'order.delivered'], null)->assertStatus(401);
        $this->assertSame(0, CourierEvent::query()->count());
    }

    public function test_webhook_events_and_delivered(): void
    {
        $this->fakeCarrybee();
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->book($order);

        $this->webhook(['data' => ['consignment_id' => 'CB2412ABC', 'event' => 'order.delivery-on-hold', 'reason' => 'Customer not reachable', 'timestamptz' => '2026-12-24T10:00:00+06:00']])->assertStatus(202);
        $order->refresh();
        $this->assertSame('delivery_on_hold', $order->latestShipment->courier_status);
        $this->assertSame(OrderStatus::Shipped, $order->status);

        $this->webhook(['consignment_id' => 'CB2412ABC', 'merchant_order_id' => $order->reference, 'event' => 'order.delivered', 'collected_amount' => 1110, 'timestamptz' => '2026-12-24T16:00:00+06:00'])->assertStatus(202);
        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame('unpaid', $order->payment_status->value);
        $this->assertSame('Customer not reachable', CourierEvent::query()->where('status', 'delivery_on_hold')->value('message'));
    }
}
