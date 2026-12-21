<?php

namespace Tests\Feature\Integrations;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Integrations\Jobs\SendGa4Refund;
use App\Domain\Integrations\Jobs\SendMetaPurchase;
use App\Domain\Integrations\Models\IntegrationLog;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Integrations\Services\ServerTracking;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class ServerTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
    }

    private function enableMeta(): void
    {
        app(IntegrationService::class)->save('facebook_pixel', ['is_active' => true, 'values' => [
            'pixel_id' => '123456789012345', 'access_token' => 'EAAsecret-token-value', 'test_event_code' => 'TEST123',
        ]], $this->owner);
    }

    private function enableGa4(): void
    {
        app(IntegrationService::class)->save('google_analytics', ['is_active' => true, 'values' => [
            'measurement_id' => 'G-ABC1234', 'api_secret' => 'mp-secret-value',
        ]], $this->owner);
    }

    private function reportPurchase(Order $order, array $body = []): void
    {
        $this->postJson("/api/v1/orders/{$order->reference}/tracking/purchase-sent?t=secret-token", $body + [
            'ga_client_id' => '1234567890.1700000000', 'fbp' => 'fb.1.1700000000000.987654321',
            'fbc' => 'fb.1.1700000000000.IwAR-abc_123', 'user_agent' => 'Mozilla/5.0 Test',
        ])->assertOk();
    }

    public function test_purchase_report_keeps_valid_ids_and_queues_capi_once(): void
    {
        Http::fake();
        Bus::fake();
        $order = OrderWorkflowTest::makeOrder();

        // No Conversions API token: ids kept, nothing queued.
        $this->reportPurchase($order, ['fbp' => '<script>']);
        $order->refresh();
        $this->assertNotNull($order->purchase_tracked_at);
        $this->assertSame('1234567890.1700000000', $order->tracking_ids['ga_client_id']);
        $this->assertArrayNotHasKey('fbp', $order->tracking_ids);
        $this->assertSame('Mozilla/5.0 Test', $order->tracking_ids['user_agent']);
        Bus::assertNotDispatched(SendMetaPurchase::class);

        $this->enableMeta();
        $second = OrderWorkflowTest::makeOrder();
        $this->reportPurchase($second);
        $this->reportPurchase($second); // reload: no second server event
        Bus::assertDispatchedTimes(SendMetaPurchase::class, 1);
    }

    public function test_capi_purchase_payload_is_hashed_and_deduplicated_with_the_pixel(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1]), '*' => Http::response()]);
        $this->enableMeta();
        $order = OrderWorkflowTest::makeOrder('pending', ['customer_email' => ' Rahima@Example.com ']);
        $order->forceFill(['purchase_tracked_at' => now(), 'tracking_ids' => ['fbp' => 'fb.1.1700000000000.1', 'ip' => '203.0.113.9', 'user_agent' => 'UA']])->save();

        (new SendMetaPurchase($order->id))->handle(app(ServerTracking::class));

        Http::assertSent(function (Request $request) use ($order) {
            $event = $request['data'][0];

            return str_contains($request->url(), '/v26.0/123456789012345/events')
                && ! str_contains($request->url(), 'secret')
                && $request['access_token'] === 'EAAsecret-token-value'
                && $request['test_event_code'] === 'TEST123'
                && $event['event_name'] === 'Purchase'
                && $event['event_id'] === $order->reference
                && $event['user_data']['ph'] === [hash('sha256', '8801712345678')]
                && $event['user_data']['em'] === [hash('sha256', 'rahima@example.com')]
                && $event['user_data']['fbp'] === 'fb.1.1700000000000.1'
                && $event['user_data']['client_ip_address'] === '203.0.113.9'
                && $event['custom_data']['value'] === 1110.0
                && $event['custom_data']['content_ids'] === ['BB-1'];
        });
        $this->assertNotNull($order->fresh()->capi_purchase_sent_at);
        $log = IntegrationLog::query()->where('action', 'capi_purchase')->sole();
        $this->assertSame('success', $log->status);
        $this->assertStringNotContainsString('EAAsecret', json_encode($log->toArray()));
        $this->assertStringNotContainsString('Rahima', json_encode($log->toArray()));

        // Already sent: the job does nothing on a retry.
        (new SendMetaPurchase($order->id))->handle(app(ServerTracking::class));
        Http::assertSentCount(1);
    }

    public function test_failed_capi_call_is_logged_and_retried(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'bad']], 400), '*' => Http::response()]);
        $this->enableMeta();
        $order = OrderWorkflowTest::makeOrder();
        $order->forceFill(['purchase_tracked_at' => now()])->save();

        try {
            (new SendMetaPurchase($order->id))->handle(app(ServerTracking::class));
            $this->fail('Expected an exception so the queue retries');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('EAAsecret', $e->getMessage());
        }
        $this->assertNull($order->fresh()->capi_purchase_sent_at);
        $this->assertSame('failed', IntegrationLog::query()->where('action', 'capi_purchase')->sole()->status);
    }

    public function test_cancel_after_a_reported_purchase_sends_one_ga4_refund(): void
    {
        Http::fake();
        $this->enableGa4();
        Bus::fake();
        $workflow = app(OrderWorkflow::class);

        // Shopper never accepted cookies: no purchase report, so no refund either.
        $silent = OrderWorkflowTest::makeOrder();
        $workflow->cancel($silent, $this->owner, 'Customer asked');
        Bus::assertNotDispatched(SendGa4Refund::class);

        $order = OrderWorkflowTest::makeOrder();
        $this->reportPurchase($order);
        $workflow->cancel($order, $this->owner, 'Customer asked');
        Bus::assertDispatched(SendGa4Refund::class, fn (SendGa4Refund $job) => $job->orderId === $order->id && $job->amount === null);
        $this->assertNotNull($order->fresh()->refund_tracked_at);

        // Refused at the door (Returned) counts the same.
        $refused = OrderWorkflowTest::makeOrder('shipped');
        $this->reportPurchase($refused);
        $workflow->transition($refused, OrderStatus::Returned, $this->owner);
        Bus::assertDispatchedTimes(SendGa4Refund::class, 2);
    }

    public function test_ga4_refund_job_posts_the_measurement_protocol_event(): void
    {
        Http::fake(['www.google-analytics.com/*' => Http::response('', 204), '*' => Http::response()]);
        $this->enableGa4();
        $order = OrderWorkflowTest::makeOrder();
        $order->forceFill(['purchase_tracked_at' => now(), 'tracking_ids' => ['ga_client_id' => '111.222']])->save();

        (new SendGa4Refund($order->id, 50000))->handle(app(ServerTracking::class));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'measurement_id=G-ABC1234')
            && $r['client_id'] === '111.222'
            && $r['events'][0] === ['name' => 'refund', 'params' => ['currency' => 'BDT', 'transaction_id' => $order->reference, 'value' => 500.0]]);
        $log = IntegrationLog::query()->where('action', 'refund')->sole();
        $this->assertSame('success', $log->status);
        $this->assertStringNotContainsString('mp-secret', json_encode($log->toArray()));
    }
}
