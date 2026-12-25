<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Notifications\Jobs\SendOrderSms;
use App\Domain\Notifications\Models\OrderNotification;
use App\Domain\Notifications\Models\SmsTemplate;
use App\Domain\Notifications\Sms\BulkSmsBdGateway;
use App\Domain\Notifications\Sms\MimSmsGateway;
use App\Domain\Notifications\Sms\SmsException;
use App\Domain\Notifications\Sms\SmsGateway;
use App\Domain\Notifications\Sms\TwilioGateway;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use App\Support\Money\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * SMS to the customer when their order is received, confirmed, shipped or
 * delivered. Sends only when an SMS provider is active in Integrations and
 * the event's message is switched on; each order + event is sent at most once.
 */
final class OrderSmsNotifier
{
    public const EVENTS = [
        'order_received' => 'Order received',
        'order_confirmed' => 'Order confirmed',
        'order_shipped' => 'Order shipped',
        'order_delivered' => 'Order delivered',
    ];

    public const PLACEHOLDERS = ['{store}', '{name}', '{order}', '{total}', '{cod}', '{courier}', '{tracking}'];

    public const GATEWAYS = ['bulksmsbd' => BulkSmsBdGateway::class, 'mimsms' => MimSmsGateway::class, 'twilio' => TwilioGateway::class];

    /** Queue the message after the surrounding transaction commits; never blocks the order flow. */
    public static function queue(Order $order, string $event): void
    {
        if (! array_key_exists($event, self::EVENTS)) {
            return;
        }
        $orderId = $order->id;
        DB::afterCommit(function () use ($orderId, $event) {
            if (self::provider() === null) {
                return; // SMS is off: don't even queue
            }
            $job = new SendOrderSms($orderId, $event);
            config('queue.default') === 'sync' ? dispatch($job)->afterResponse() : dispatch($job);
        });
    }

    /** The active SMS provider (the most recently saved one if several are on). */
    public static function provider(): ?Integration
    {
        return Integration::query()->where('category', IntegrationCategory::Sms->value)->where('is_active', true)
            ->whereIn('provider', array_keys(self::GATEWAYS))->latest('updated_at')->first();
    }

    public function send(Order $order, string $event): void
    {
        $integration = self::provider();
        $template = SmsTemplate::query()->where('event', $event)->first();
        if ($integration === null || $template === null || ! $template->is_enabled) {
            return;
        }
        $phone = $order->address?->phone ?: $order->customer_phone;
        if (! is_string($phone) || preg_match('/^\+[1-9]\d{7,14}$/', $phone) !== 1) {
            return;
        }

        try {
            $row = OrderNotification::query()->create([
                'order_id' => $order->id, 'event' => $event, 'channel' => 'sms',
                'provider' => $integration->provider, 'status' => 'sending',
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // already sent (or being sent) for this order and event
        }

        $text = self::render($template->body, $order);
        $masked = substr($phone, 0, 6).'****'.substr($phone, -3);
        try {
            /** @var SmsGateway $gateway */
            $gateway = new (self::GATEWAYS[$integration->provider])($integration);
            $gateway->send($phone, $text);
            $row->forceFill(['status' => 'sent'])->save();
            IntegrationService::log($integration, 'send_sms', true, self::EVENTS[$event].' '.$order->reference.' to '.$masked);
        } catch (SmsException $e) {
            $row->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)])->save();
            IntegrationService::log($integration, 'send_sms', false, self::EVENTS[$event].' '.$order->reference.' to '.$masked.': '.$e->getMessage());
        }
    }

    public static function render(string $body, Order $order): string
    {
        $shipment = $order->latestShipment;
        $cod = $order->payment_status === PaymentStatus::Unpaid ? (int) $order->grand_total_amount : 0;

        return trim(strtr($body, [
            '{store}' => (string) config('store.name'),
            '{name}' => (string) ($order->address?->recipient_name ?: $order->customer_name),
            '{order}' => $order->reference,
            '{total}' => self::plainMoney((int) $order->grand_total_amount),
            '{cod}' => $cod > 0 ? self::plainMoney($cod) : 'paid',
            '{courier}' => $shipment?->courierLabel() ?? '',
            '{tracking}' => (string) ($shipment?->tracking_number ?? ''),
        ]));
    }

    /** "Tk 1,110" — the ৳ sign would turn the whole SMS into a costlier unicode message. */
    private static function plainMoney(int $paisa): string
    {
        return 'Tk '.str_replace([config('store.currency_symbol'), '৳'], '', Money::format($paisa));
    }
}
