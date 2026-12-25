<?php

namespace Tests\Feature\Notifications;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Integrations\Exceptions\IntegrationRuleViolation;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Notifications\Jobs\SendOrderSms;
use App\Domain\Notifications\Models\OrderNotification;
use App\Domain\Notifications\Services\OrderSmsNotifier;
use App\Domain\Notifications\Services\SmsTemplateService;
use App\Domain\Notifications\Sms\SmsText;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Filament\Pages\SmsMessagesPage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class OrderSmsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
    }

    private function bulkSms(): void
    {
        app(IntegrationService::class)->save('bulksmsbd', ['is_active' => true, 'values' => ['api_key' => 'sms-key', 'sender_id' => '8809617000000']], $this->owner);
    }

    public function test_nothing_is_queued_or_sent_while_sms_is_off(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();
        Http::fake();
        $order = OrderWorkflowTest::makeOrder('pending');
        app(OrderWorkflow::class)->transition($order, OrderStatus::Confirmed, $this->owner);

        Queue::assertNothingPushed();
        app(OrderSmsNotifier::class)->send($order, 'order_confirmed');
        Http::assertNothingSent();
    }

    public function test_workflow_steps_queue_their_message_once_sms_is_on(): void
    {
        $this->bulkSms();
        config(['queue.default' => 'database']);
        Queue::fake();
        $order = OrderWorkflowTest::makeOrder('pending');
        $w = app(OrderWorkflow::class);
        $w->transition($order, OrderStatus::Confirmed, $this->owner);
        $w->transition($order, OrderStatus::Processing, $this->owner);
        $w->transition($order, OrderStatus::Packed, $this->owner);
        $w->ship($order, $this->owner, 'steadfast', 'TRK-9');
        $w->transition($order, OrderStatus::Delivered, $this->owner);

        Queue::assertPushed(SendOrderSms::class, 3);
        foreach (['order_confirmed', 'order_shipped', 'order_delivered'] as $event) {
            Queue::assertPushed(SendOrderSms::class, fn (SendOrderSms $j) => $j->event === $event && $j->orderId === $order->id);
        }
    }

    public function test_bulksmsbd_send_renders_placeholders_and_is_sent_once(): void
    {
        $this->bulkSms();
        Http::fake(['bulksmsbd.net/*' => Http::response(['response_code' => 202, 'success_message' => 'SMS Submitted Successfully'])]);
        $order = OrderWorkflowTest::makeOrder('shipped');
        $order->shipments()->create(['courier' => 'pathao', 'tracking_number' => 'DL121224', 'status' => 'shipped', 'shipped_at' => now()]);
        $order->load('address', 'latestShipment');

        app(OrderSmsNotifier::class)->send($order, 'order_shipped');
        app(OrderSmsNotifier::class)->send($order, 'order_shipped');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r['api_key'] === 'sms-key' && $r['number'] === '8801712345678' && $r['type'] === 'text'
            && $r['message'] === config('store.name').': Your order '.$order->reference.' has shipped with Pathao. Tracking: DL121224. Amount to pay: Tk 1,110.');
        $this->assertSame('sent', OrderNotification::query()->sole()->status);
        $this->assertDatabaseHas('integration_logs', ['action' => 'send_sms', 'status' => 'success']);
        $this->assertDatabaseMissing('integration_logs', ['message' => '%712345678%']);
    }

    public function test_failures_are_recorded_and_switched_off_messages_are_not_sent(): void
    {
        $this->bulkSms();
        Http::fake(['bulksmsbd.net/*' => Http::response(['response_code' => 1007, 'error_message' => 'Balance Insufficient'])]);
        $order = OrderWorkflowTest::makeOrder('confirmed');
        app(OrderSmsNotifier::class)->send($order->load('address'), 'order_confirmed');
        $row = OrderNotification::query()->sole();
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('Balance Insufficient', $row->error);

        $values = app(SmsTemplateService::class)->values();
        $values['order_delivered']['is_enabled'] = false;
        app(SmsTemplateService::class)->save($values, $this->owner);
        app(OrderSmsNotifier::class)->send($order, 'order_delivered');
        $this->assertSame(1, OrderNotification::query()->count());
    }

    public function test_mimsms_and_twilio_requests(): void
    {
        Http::fake([
            'api.mimsms.com/*' => Http::response(['statusCode' => '200', 'responseResult' => 'OK']),
            'api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201),
        ]);
        $order = OrderWorkflowTest::makeOrder('pending');
        $order->load('address');

        app(IntegrationService::class)->save('mimsms', ['is_active' => true, 'values' => ['username' => 'shop@example.com', 'api_key' => 'mk', 'sender_id' => 'BUBELLE']], $this->owner);
        app(OrderSmsNotifier::class)->send($order, 'order_received');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.mimsms.com') && $r['UserName'] === 'shop@example.com'
            && $r['MobileNumber'] === '8801712345678' && $r['TransactionType'] === 'T' && str_contains($r['Message'], 'We received your order'));

        app(IntegrationService::class)->save('mimsms', ['is_active' => false], $this->owner);
        app(IntegrationService::class)->save('twilio', ['is_active' => true, 'values' => ['account_sid' => 'AC'.str_repeat('a', 32), 'auth_token' => 'tt', 'from_number' => '+15005550006']], $this->owner);
        app(OrderSmsNotifier::class)->send($order, 'order_confirmed');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.twilio.com') && $r['To'] === '+8801712345678' && $r->hasHeader('Authorization'));
    }

    public function test_template_rules_and_owner_only(): void
    {
        $svc = app(SmsTemplateService::class);
        $values = $svc->values();
        $values['order_confirmed']['body'] = 'Hi {customer}';
        try {
            $svc->save($values, $this->owner);
            $this->fail('unknown placeholder accepted');
        } catch (IntegrationRuleViolation $e) {
            $this->assertSame('order_confirmed.body', $e->field);
        }

        $this->expectException(IntegrationRuleViolation::class);
        $svc->save($svc->values(), User::factory()->staff(StaffRole::OrderSupport)->create());
    }

    public function test_admin_page_saves_and_unicode_parts(): void
    {
        $this->actingAs($this->owner);
        Livewire::test(SmsMessagesPage::class)
            ->set('data.order_received.body', '{store}: ধন্যবাদ! Order {order} received.')
            ->call('save')->assertHasNoErrors()->assertNotified();
        $this->assertSame('{store}: ধন্যবাদ! Order {order} received.', app(SmsTemplateService::class)->values()['order_received']['body']);

        $this->assertTrue(SmsText::isUnicode('ধন্যবাদ'));
        $this->assertSame(1, SmsText::parts(str_repeat('a', 160)));
        $this->assertSame(2, SmsText::parts(str_repeat('a', 161)));
        $this->assertSame(2, SmsText::parts(str_repeat('ক', 71)));

        $this->actingAs(User::factory()->staff(StaffRole::OrderSupport)->create())->get(SmsMessagesPage::getUrl())->assertForbidden();
    }
}
