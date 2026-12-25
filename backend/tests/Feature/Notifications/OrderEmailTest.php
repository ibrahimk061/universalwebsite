<?php

namespace Tests\Feature\Notifications;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Integrations\Exceptions\IntegrationRuleViolation;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Notifications\Email\SmtpEmailGateway;
use App\Domain\Notifications\Jobs\SendOrderEmail;
use App\Domain\Notifications\Models\OrderNotification;
use App\Domain\Notifications\Services\EmailTemplateService;
use App\Domain\Notifications\Services\OrderEmailNotifier;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Filament\Pages\EmailMessagesPage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class OrderEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        config(['store.name' => 'BUBELLE', 'store.storefront_url' => 'https://shop.example']);
    }

    private function resend(string $notifyTo = 'owner@shop.example, not-an-email, team@shop.example'): void
    {
        app(IntegrationService::class)->save('resend', ['is_active' => true, 'values' => [
            'api_key' => 're_key', 'from_email' => 'orders@shop.example', 'notify_to' => $notifyTo,
        ]], $this->owner);
    }

    public function test_nothing_is_queued_while_email_is_off_and_workflow_queues_once_on(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();
        $order = OrderWorkflowTest::makeOrder('pending', ['customer_email' => 'rahima@example.com']);
        app(OrderWorkflow::class)->transition($order, OrderStatus::Confirmed, $this->owner);
        Queue::assertNotPushed(SendOrderEmail::class);

        $this->resend();
        $w = app(OrderWorkflow::class);
        $w->transition($order, OrderStatus::Processing, $this->owner);
        $w->transition($order, OrderStatus::Packed, $this->owner);
        $w->ship($order, $this->owner, 'steadfast', 'TRK-9');
        $w->transition($order, OrderStatus::Delivered, $this->owner);
        Queue::assertPushed(SendOrderEmail::class, 2);
        Queue::assertPushed(SendOrderEmail::class, fn (SendOrderEmail $j) => $j->event === 'order_shipped');
        Queue::assertPushed(SendOrderEmail::class, fn (SendOrderEmail $j) => $j->event === 'order_delivered');
    }

    public function test_customer_email_via_resend_has_order_summary_escaped_and_goes_once(): void
    {
        $this->resend();
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'em_1'])]);
        $order = OrderWorkflowTest::makeOrder('shipped', ['customer_email' => 'rahima@example.com', 'customer_name' => 'R<script>']);
        $order->shipments()->create(['courier' => 'pathao', 'tracking_number' => 'DL121224', 'status' => 'shipped', 'shipped_at' => now()]);
        $order->items()->first()->forceFill(['product_name' => 'Blanket <b>soft</b>'])->save();
        $order->load('address', 'items', 'latestShipment');

        app(OrderEmailNotifier::class)->send($order, 'order_shipped');
        app(OrderEmailNotifier::class)->send($order, 'order_shipped');

        Http::assertSentCount(1);
        Http::assertSent(function (Request $r) use ($order) {
            return $r->hasHeader('Authorization', 'Bearer re_key')
                && $r['from'] === 'BUBELLE <orders@shop.example>'
                && $r['to'] === ['rahima@example.com']
                && $r['subject'] === 'Your order '.$order->reference.' has shipped'
                && str_contains($r['html'], 'Your order has shipped with Pathao. Tracking number: DL121224.')
                && str_contains($r['html'], 'Blanket &lt;b&gt;soft&lt;/b&gt;')
                && ! str_contains($r['html'], '<b>soft</b>')
                && str_contains($r['html'], '৳1,110')
                && str_contains($r['text'], 'Total: ৳1,110')
                && ! str_contains($r['html'], '+8801712345678'); // customer copy has no phone
        });
        $this->assertSame('sent', OrderNotification::query()->where('channel', 'email')->sole()->status);
        $this->assertDatabaseHas('integration_logs', ['action' => 'send_email', 'status' => 'success']);
        $this->assertDatabaseMissing('integration_logs', ['message' => '%rahima@%']);
    }

    public function test_staff_alert_goes_to_valid_notify_addresses_and_orders_without_email_skip_customer_mail(): void
    {
        $this->resend();
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'em_2'])]);
        $order = OrderWorkflowTest::makeOrder('pending', ['customer_note' => 'Call after 5pm']);
        $order->load('address', 'items');

        app(OrderEmailNotifier::class)->send($order, 'order_received'); // no customer email: skipped
        app(OrderEmailNotifier::class)->send($order, OrderEmailNotifier::STAFF_EVENT);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r['to'] === ['owner@shop.example', 'team@shop.example']
            && str_contains($r['subject'], 'New order '.$order->reference)
            && str_contains($r['html'], '+8801712345678')
            && str_contains($r['html'], 'Call after 5pm')
            && str_contains($r['html'], '/admin/orders/'));
    }

    public function test_sendgrid_failure_is_recorded(): void
    {
        app(IntegrationService::class)->save('sendgrid', ['is_active' => true, 'values' => ['api_key' => 'SG.key', 'from_email' => 'orders@shop.example']], $this->owner);
        Http::fake(['api.sendgrid.com/*' => Http::response(['errors' => [['message' => 'The from address does not match a verified Sender Identity.']]], 403)]);
        $order = OrderWorkflowTest::makeOrder('confirmed', ['customer_email' => 'rahima@example.com']);

        app(OrderEmailNotifier::class)->send($order->load('address', 'items'), 'order_confirmed');

        Http::assertSent(fn (Request $r) => $r['personalizations'][0]['to'][0]['email'] === 'rahima@example.com' && $r['from']['name'] === 'BUBELLE');
        $row = OrderNotification::query()->sole();
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('verified Sender Identity', $row->error);
    }

    public function test_smtp_settings_map_to_mailer_config(): void
    {
        app(IntegrationService::class)->save('smtp', ['is_active' => true, 'values' => [
            'host' => 'mail.shop.example', 'port' => '465', 'encryption' => 'ssl', 'username' => 'orders@shop.example',
            'password' => 'pw', 'from_email' => 'orders@shop.example',
        ]], $this->owner);
        $integration = Integration::query()->where('provider', 'smtp')->sole();
        $config = (new SmtpEmailGateway($integration))->transportConfig();
        $this->assertSame(['smtps', 'mail.shop.example', 465, 'pw', false], [$config['scheme'], $config['host'], $config['port'], $config['password'], $config['require_tls']]);
        $this->assertSame('smtp', OrderEmailNotifier::provider()?->provider);
    }

    public function test_templates_rules_admin_page_and_owner_only(): void
    {
        $svc = app(EmailTemplateService::class);
        $values = $svc->values();
        $this->assertArrayHasKey(OrderEmailNotifier::STAFF_EVENT, $values);
        $values['order_confirmed']['subject'] = 'Hi {customer}';
        try {
            $svc->save($values, $this->owner);
            $this->fail('unknown placeholder accepted');
        } catch (IntegrationRuleViolation $e) {
            $this->assertSame('order_confirmed.subject', $e->field);
        }

        $this->actingAs($this->owner);
        Livewire::test(EmailMessagesPage::class)
            ->set('data.order_received.subject', 'Thanks for order {order}')
            ->call('save')->assertHasNoErrors()->assertNotified();
        $this->assertSame('Thanks for order {order}', $svc->values()['order_received']['subject']);

        $this->actingAs(User::factory()->staff(StaffRole::OrderSupport)->create())->get(EmailMessagesPage::getUrl())->assertForbidden();
    }
}
