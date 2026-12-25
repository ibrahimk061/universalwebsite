<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Notifications\Email\EmailException;
use App\Domain\Notifications\Email\EmailGateway;
use App\Domain\Notifications\Email\EmailMessage;
use App\Domain\Notifications\Email\ResendEmailGateway;
use App\Domain\Notifications\Email\SendGridEmailGateway;
use App\Domain\Notifications\Email\SmtpEmailGateway;
use App\Domain\Notifications\Jobs\SendOrderEmail;
use App\Domain\Notifications\Models\EmailTemplate;
use App\Domain\Notifications\Models\OrderNotification;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use App\Filament\Resources\Orders\OrderResource;
use App\Support\Money\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Order emails: to the customer (when the order has an email address) at
 * received / confirmed / shipped / delivered, and a new-order alert to the
 * staff addresses saved on the email provider. Sends only while an email
 * provider is switched on in Integrations; each order + event goes out once.
 */
final class OrderEmailNotifier
{
    public const CUSTOMER_EVENTS = [
        'order_received' => 'Order received',
        'order_confirmed' => 'Order confirmed',
        'order_shipped' => 'Order shipped',
        'order_delivered' => 'Order delivered',
    ];

    public const STAFF_EVENT = 'staff_new_order';

    public const PLACEHOLDERS = OrderSmsNotifier::PLACEHOLDERS;

    public const GATEWAYS = ['smtp' => SmtpEmailGateway::class, 'resend' => ResendEmailGateway::class, 'sendgrid' => SendGridEmailGateway::class];

    public const MAX_STAFF_RECIPIENTS = 5;

    /** @return array<string, string> every event with its admin label */
    public static function events(): array
    {
        return self::CUSTOMER_EVENTS + [self::STAFF_EVENT => 'New order alert (to staff)'];
    }

    /** Queue the email after the surrounding transaction commits; never blocks the order flow. */
    public static function queue(Order $order, string $event): void
    {
        if (! array_key_exists($event, self::events())) {
            return;
        }
        $orderId = $order->id;
        DB::afterCommit(function () use ($orderId, $event) {
            if (self::provider() === null) {
                return; // email is off: don't even queue
            }
            $job = new SendOrderEmail($orderId, $event);
            config('queue.default') === 'sync' ? dispatch($job)->afterResponse() : dispatch($job);
        });
    }

    /** The active email provider that can send (the most recently saved one if several are on). */
    public static function provider(): ?Integration
    {
        return Integration::query()->where('category', IntegrationCategory::Email->value)->where('is_active', true)
            ->whereIn('provider', array_keys(self::GATEWAYS))->latest('updated_at')->first();
    }

    public static function gateway(Integration $integration): EmailGateway
    {
        return new (self::GATEWAYS[$integration->provider])($integration);
    }

    /** @return list<string> valid addresses from the provider's "New order alert to" setting */
    public static function staffRecipients(Integration $integration): array
    {
        $list = array_map('trim', explode(',', (string) $integration->setting('notify_to')));
        $valid = array_values(array_unique(array_filter($list, fn (string $e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false)));

        return array_slice($valid, 0, self::MAX_STAFF_RECIPIENTS);
    }

    public function send(Order $order, string $event): void
    {
        $integration = self::provider();
        $template = EmailTemplate::query()->where('event', $event)->first();
        if ($integration === null || $template === null || ! $template->is_enabled) {
            return;
        }
        $staff = $event === self::STAFF_EVENT;
        $to = $staff ? self::staffRecipients($integration) : array_values(array_filter([self::customerEmail($order)]));
        if ($to === []) {
            return;
        }

        try {
            $row = OrderNotification::query()->create([
                'order_id' => $order->id, 'event' => $event, 'channel' => 'email',
                'provider' => $integration->provider, 'status' => 'sending',
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // already sent (or being sent) for this order and event
        }

        $message = $this->compose($template, $order, $to, $staff);
        $who = $staff ? count($to).' staff address'.(count($to) === 1 ? '' : 'es') : self::mask($to[0]);
        try {
            self::gateway($integration)->send($message);
            $row->forceFill(['status' => 'sent'])->save();
            IntegrationService::log($integration, 'send_email', true, self::events()[$event].' '.$order->reference.' to '.$who);
        } catch (EmailException $e) {
            $row->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)])->save();
            IntegrationService::log($integration, 'send_email', false, self::events()[$event].' '.$order->reference.' to '.$who.': '.$e->getMessage());
        }
    }

    /** @param list<string> $to */
    public function compose(EmailTemplate $template, Order $order, array $to, bool $staff): EmailMessage
    {
        $values = self::values($order);
        $subject = trim(str_replace(["\r", "\n"], ' ', strtr($template->subject, $values)));
        $body = trim(strtr($template->body, $values));
        $data = [
            'store' => (string) config('store.name'),
            'storeUrl' => rtrim((string) config('store.storefront_url'), '/').'/',
            'paragraphs' => array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', $body) ?: []))),
            'order' => $order,
            'items' => $order->items,
            'address' => $order->address,
            'money' => fn (int $paisa) => Money::format($paisa),
            'paymentLine' => $order->payment_status === PaymentStatus::Unpaid
                ? 'Cash on delivery: '.Money::format((int) $order->grand_total_amount)
                : $order->payment_status->label(),
            'staff' => $staff,
            'adminUrl' => $staff ? self::adminUrl($order) : null,
        ];

        return new EmailMessage(
            $to,
            mb_substr($subject, 0, 191),
            view('emails.order', $data)->render(),
            view('emails.order-text', $data)->render(),
        );
    }

    /** @return array<string, string> */
    public static function values(Order $order): array
    {
        $shipment = $order->latestShipment;
        $cod = $order->payment_status === PaymentStatus::Unpaid ? (int) $order->grand_total_amount : 0;

        return [
            '{store}' => (string) config('store.name'),
            '{name}' => (string) ($order->address?->recipient_name ?: $order->customer_name),
            '{order}' => $order->reference,
            '{total}' => Money::format((int) $order->grand_total_amount),
            '{cod}' => $cod > 0 ? Money::format($cod) : 'paid',
            '{courier}' => $shipment?->courierLabel() ?? '',
            '{tracking}' => (string) ($shipment?->tracking_number ?? ''),
        ];
    }

    private static function customerEmail(Order $order): ?string
    {
        $email = trim((string) $order->customer_email);

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    private static function adminUrl(Order $order): ?string
    {
        try {
            return OrderResource::getUrl('view', ['record' => $order], panel: 'admin');
        } catch (Throwable) {
            return null;
        }
    }

    /** "ra****@example.com" for logs. */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).'****@'.$domain;
    }
}
