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

class PathaoCourierTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://courier-api-sandbox.pathao.com/aladdin/api/v1';

    private User $owner;

    private User $support;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->support = User::factory()->staff(StaffRole::OrderSupport)->create();
        app(IntegrationService::class)->save('pathao', ['is_active' => true, 'values' => [
            'environment' => 'sandbox', 'client_id' => 'cid', 'client_secret' => 'csecret',
            'username' => 'shop@example.com', 'password' => 'pw', 'store_id' => '149', 'delivery_type' => '48',
            'webhook_secret' => 'pathao-hook-1',
        ]], $this->owner);
    }

    private function fakePathao(array $extra = []): void
    {
        Http::fake($extra + [
            self::BASE.'/issue-token' => Http::response(['token_type' => 'Bearer', 'expires_in' => 432000, 'access_token' => 'TOKEN-1']),
            self::BASE.'/city-list' => Http::response(['data' => ['data' => [['city_id' => 1, 'city_name' => 'Dhaka'], ['city_id' => 2, 'city_name' => 'Chittagong']]]]),
            self::BASE.'/cities/1/zone-list' => Http::response(['data' => ['data' => [['zone_id' => 298, 'zone_name' => 'Gulshan'], ['zone_id' => 52, 'zone_name' => 'Banani']]]]),
            self::BASE.'/orders' => Http::response(['type' => 'success', 'code' => 200, 'data' => [
                'consignment_id' => 'DL121224VS8TTJ', 'merchant_order_id' => 'x', 'order_status' => 'Pending', 'delivery_fee' => 80,
            ]]),
        ]);
    }

    private function book(Order $order): array
    {
        return app(CourierBookingService::class)->book(collect([$order]), 'pathao', $this->support);
    }

    public function test_booking_logs_in_matches_city_and_zone_and_sends_whole_taka(): void
    {
        $this->fakePathao();
        $order = OrderWorkflowTest::makeOrder('packed');

        $result = $this->book($order);

        $this->assertSame([$order->reference], $result['booked'], json_encode($result['failed']));
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE.'/issue-token'
            && $r['grant_type'] === 'password' && $r['client_id'] === 'cid' && $r['username'] === 'shop@example.com');
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE.'/orders'
            && $r->hasHeader('Authorization', 'Bearer TOKEN-1')
            && $r['store_id'] === 149 && $r['merchant_order_id'] === $order->reference
            && $r['recipient_phone'] === '01712345678'
            && $r['recipient_city'] === 1 && $r['recipient_zone'] === 298
            && $r['amount_to_collect'] === 1110 && $r['delivery_type'] === 48 && $r['item_type'] === 2);
        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertSame('DL121224VS8TTJ', $order->latestShipment->consignment_id);
        $this->assertSame('DL121224VS8TTJ', $order->latestShipment->tracking_number);
        $this->assertSame('pending', $order->latestShipment->courier_status);
    }

    public function test_unknown_district_leaves_city_out_and_token_is_reused(): void
    {
        $this->fakePathao();
        $a = OrderWorkflowTest::makeOrder('packed');
        $a->address()->update(['district' => 'Nowhere']);
        $b = OrderWorkflowTest::makeOrder('packed');

        app(CourierBookingService::class)->book(Order::query()->whereKey([$a->id, $b->id])->get(), 'pathao', $this->support);

        Http::assertSent(fn (Request $r) => $r->url() === self::BASE.'/orders' && $r['merchant_order_id'] === $a->reference && ! isset($r['recipient_city']));
        $this->assertCount(1, Http::recorded(fn (Request $r) => $r->url() === self::BASE.'/issue-token'));
    }

    public function test_validation_errors_are_reported(): void
    {
        $this->fakePathao([self::BASE.'/orders' => Http::response(['message' => 'Please fix the given errors', 'errors' => ['recipient_address' => ['The recipient address must be at least 10 characters.']]], 422)]);
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->assertStringContainsString('at least 10 characters', $this->book($order)['failed'][$order->reference]);
        $this->assertSame(OrderStatus::Packed, $order->refresh()->status);
    }

    public function test_bad_login_is_reported(): void
    {
        $order = OrderWorkflowTest::makeOrder('packed');
        Http::fake([self::BASE.'/issue-token' => Http::response(['message' => 'The user credentials were incorrect.'], 400)]);
        $this->assertStringContainsString('refused the login', $this->book($order)['failed'][$order->reference]);
    }

    public function test_refresh_reads_order_info(): void
    {
        $this->fakePathao([self::BASE.'/orders/DL121224VS8TTJ/info' => Http::response(['data' => ['consignment_id' => 'DL121224VS8TTJ', 'order_status' => 'Delivered', 'order_status_slug' => 'Delivered']])]);
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->book($order);

        $this->assertSame('delivered', app(CourierBookingService::class)->refresh($order->refresh()->latestShipment, $this->support));
        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);
    }

    private function webhook(array $body, ?string $secret = 'pathao-hook-1')
    {
        return $this->withHeaders($secret ? ['X-PATHAO-Signature' => $secret] : [])
            ->postJson('/api/v1/webhooks/couriers/pathao', $body);
    }

    public function test_webhook_integration_check_gets_202_and_the_secret_header(): void
    {
        $this->webhook(['event' => 'webhook_integration'])->assertStatus(202)
            ->assertHeader('X-Pathao-Merchant-Webhook-Integration-Secret', 'f3992ecc-59da-4cbe-a049-a13da2018d51');
        $this->webhook(['event' => 'webhook_integration'], 'wrong')->assertStatus(401);
        $this->webhook(['event' => 'webhook_integration'], null)->assertStatus(401);
        $this->webhook(['consignment_id' => 'x'])->assertStatus(422);
        $this->assertSame(0, CourierEvent::query()->count());
    }

    public function test_webhook_events_update_status_and_delivered_moves_the_order(): void
    {
        $this->fakePathao();
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->book($order);

        $this->webhook(['consignment_id' => 'DL121224VS8TTJ', 'merchant_order_id' => $order->reference, 'event' => 'order.in-transit', 'updated_at' => '2026-12-24 10:00:00'])->assertStatus(202);
        $this->assertSame('in_transit', $order->refresh()->latestShipment->courier_status);
        $this->assertSame(OrderStatus::Shipped, $order->status);

        $body = ['consignment_id' => 'DL121224VS8TTJ', 'event' => 'order.delivered', 'collected_amount' => 1110, 'delivery_fee' => 80, 'updated_at' => '2026-12-24 15:00:00'];
        $this->webhook($body)->assertStatus(202);
        $this->webhook($body)->assertStatus(202); // replay ignored
        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame(8000, $order->latestShipment->courier_charge_amount);
        $this->assertSame('unpaid', $order->payment_status->value);
        $this->assertSame(3, CourierEvent::query()->where('shipment_id', $order->latestShipment->id)->count()); // booking + 2
    }

    public function test_partial_delivery_is_recorded_only(): void
    {
        $this->fakePathao();
        $order = OrderWorkflowTest::makeOrder('packed');
        $this->book($order);
        $this->webhook(['consignment_id' => 'DL121224VS8TTJ', 'event' => 'order.partial-delivery', 'updated_at' => '2026-12-24 15:00:00'])->assertStatus(202);
        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertSame('partial_delivery', $order->latestShipment->courier_status);
    }
}
