<?php

namespace App\Domain\Integrations\Services;

use App\Domain\Integrations\Enums\IntegrationCategory as C;
use App\Domain\Integrations\Services\IntegrationField as F;

/**
 * Providers offered under the admin "Integrations" menu. Same list as the
 * owner's FlowTech store (src/pages/integrations: Courier Providers and the
 * Marketing & Notifications hub). Adding a provider here only stores its
 * settings; sending orders, SMS or events needs that provider's adapter.
 */
final class IntegrationCatalog
{
    /** @var array<string, IntegrationProvider>|null */
    private static ?array $providers = null;

    /** @return array<string, IntegrationProvider> */
    public static function all(): array
    {
        if (self::$providers !== null) {
            return self::$providers;
        }

        $list = [
            // Couriers
            new IntegrationProvider('steadfast', C::Courier, 'Steadfast Courier', 'Book parcels and get delivery status updates (portal.packzy.com).', [
                F::secret('api_key', 'API key'), F::secret('secret_key', 'Secret key'),
                F::secret('webhook_token', 'Webhook bearer token', required: false),
                F::url('base_url', 'API base URL', 'Leave empty for https://portal.packzy.com/api/v1'),
            ]),
            new IntegrationProvider('pathao', C::Courier, 'Pathao Courier', 'Book parcels with Pathao Merchant API.', [
                F::choice('environment', 'Environment', ['sandbox', 'live']),
                F::secret('client_id', 'Client ID'), F::secret('client_secret', 'Client secret'),
                F::text('username', 'Merchant username (email)', true), F::secret('password', 'Merchant password'),
                F::text('store_id', 'Store ID', true), F::text('delivery_type', 'Delivery type', help: '48 = normal, 12 = on demand'),
                F::text('item_weight', 'Default parcel weight (kg)', help: 'Sent with every parcel, 0.5 to 10. Leave empty for 0.5.', pattern: '/^(?:[0-9](?:\.[0-9])?|10)$/'),
                F::secret('webhook_secret', 'Webhook secret', required: false),
                F::text('webhook_integration_secret', 'Webhook integration secret', help: 'The value Pathao shows when you add the webhook. Leave empty to use Pathao\'s documented default.'),
            ]),
            new IntegrationProvider('carrybee', C::Courier, 'Carrybee', 'Book parcels with Carrybee.', [
                F::secret('client_id', 'Client ID'), F::secret('client_secret', 'Client secret'),
                F::secret('client_context', 'Client context'),
                F::text('store_id', 'Pickup store ID', true),
                F::text('delivery_type', 'Delivery type', help: '1 = normal, 2 = express. Leave empty for normal.', pattern: '/^[12]$/'),
                F::text('item_weight', 'Default parcel weight (grams)', help: '1 to 25000. Leave empty for 500.', pattern: '/^[1-9][0-9]{0,4}$/'),
                F::url('base_url', 'API base URL', 'Leave empty for https://developers.carrybee.com. Use the sandbox URL Carrybee gave you while testing.'),
                F::secret('webhook_secret', 'Webhook signature', required: false),
                F::text('webhook_integration_header', 'Webhook integration header value', help: 'The value Carrybee shows when you add the webhook. Leave empty to use Carrybee\'s documented default.'),
            ]),
            new IntegrationProvider('redx', C::Courier, 'RedX', 'Manual for now: record RedX tracking numbers on orders.', [], hasApi: false),
            new IntegrationProvider('paperfly', C::Courier, 'Paperfly', 'Manual for now: record Paperfly tracking numbers on orders.', [], hasApi: false),
            new IntegrationProvider('sundarban', C::Courier, 'Sundarban Courier', 'Manual courier (no API).', [], hasApi: false),
            new IntegrationProvider('sa_paribahan', C::Courier, 'SA Paribahan', 'Manual courier (no API).', [], hasApi: false),
            new IntegrationProvider('manual_courier', C::Courier, 'Other courier (manual)', 'Any courier booked by phone or in person.', [], hasApi: false),

            // Online payments (owner, 2027-01-02): verified by the gateway's API, never by the browser redirect.
            new IntegrationProvider('bkash', C::Payment, 'bKash', 'bKash Tokenized Checkout. Keys from your bKash merchant account (PGW).', [
                F::choice('environment', 'Environment', ['sandbox', 'live']),
                F::secret('app_key', 'App key'), F::secret('app_secret', 'App secret'),
                F::secret('username', 'Username'), F::secret('password', 'Password'),
            ]),
            new IntegrationProvider('nagad', C::Payment, 'Nagad', 'Nagad merchant checkout. Keys from your Nagad merchant account.', [
                F::choice('environment', 'Environment', ['sandbox', 'live']),
                F::text('merchant_id', 'Merchant ID', true, pattern: '/^[0-9A-Za-z]{4,40}$/'),
                F::secret('merchant_private_key', 'Merchant private key', required: true),
                F::secret('pg_public_key', 'Nagad public key', required: true),
            ]),

            // SMS
            new IntegrationProvider('bulksmsbd', C::Sms, 'BulkSMSBD', 'Local Bangladesh SMS gateway.', [
                F::secret('api_key', 'API key'), F::text('sender_id', 'Sender ID', true), F::url('base_url', 'API base URL', 'Leave empty for https://bulksmsbd.net/api/smsapi'),
            ]),
            new IntegrationProvider('mimsms', C::Sms, 'Mimsms', 'Bangladesh SMS service provider.', [
                F::text('username', 'Username (account email)', true), F::secret('api_key', 'API key'),
                F::text('sender_id', 'Sender ID', true), F::url('base_url', 'API base URL', 'Leave empty for https://api.mimsms.com/api/SmsSending/SMS'),
            ]),
            new IntegrationProvider('twilio', C::Sms, 'Twilio', 'International SMS.', [
                F::text('account_sid', 'Account SID', true), F::secret('auth_token', 'Auth token'), F::text('from_number', 'From number', true),
            ]),

            // Email
            new IntegrationProvider('smtp', C::Email, 'SMTP email', 'Your own mail server for order emails.', [
                F::text('host', 'SMTP host', true), F::text('port', 'Port', true), F::choice('encryption', 'Encryption', ['tls', 'ssl', 'none']),
                F::text('username', 'Username'), F::secret('password', 'Password', required: false),
                F::text('from_email', 'From email', true), F::text('notify_to', 'New order alert to', help: 'Admin emails, comma separated'),
            ]),
            new IntegrationProvider('resend', C::Email, 'Resend', 'Transactional email API.', [
                F::secret('api_key', 'API key'), F::text('from_email', 'From email', true), F::text('notify_to', 'New order alert to', help: 'Admin emails, comma separated'),
            ]),
            new IntegrationProvider('sendgrid', C::Email, 'SendGrid', 'Email delivery service.', [
                F::secret('api_key', 'API key'), F::text('from_email', 'From email', true), F::text('notify_to', 'New order alert to', help: 'Admin emails, comma separated'),
            ]),
            new IntegrationProvider('amazon_ses', C::Email, 'Amazon SES', 'Keys saved for later. For order emails, use the SMTP option with your SES SMTP credentials.', [
                F::text('access_key', 'Access key ID', true), F::secret('secret_key', 'Secret access key'),
                F::text('region', 'Region', true), F::text('from_email', 'From email', true),
            ]),
            new IntegrationProvider('mailchimp', C::Email, 'Mailchimp', 'Email marketing audience (not used for order emails).', [
                F::secret('api_key', 'API key'), F::text('list_id', 'Audience / list ID', true),
            ]),

            // Messaging
            new IntegrationProvider('whatsapp', C::Messaging, 'WhatsApp Business', 'Order updates and support on WhatsApp.', [
                F::text('phone_number_id', 'Phone number ID', true), F::secret('access_token', 'Access token'),
                F::text('chat_number', 'Chat button number', help: 'Shown on the store, e.g. 8801XXXXXXXXX'),
            ]),
            new IntegrationProvider('messenger', C::Messaging, 'Facebook Messenger', 'Customer support through Messenger.', [
                F::text('page_id', 'Page ID', true), F::secret('page_token', 'Page access token'),
            ]),
            new IntegrationProvider('instagram', C::Messaging, 'Instagram messaging', 'Direct messages from Instagram.', [
                F::text('ig_user_id', 'IG user ID', true), F::secret('access_token', 'Access token'),
            ]),
            new IntegrationProvider('telegram', C::Messaging, 'Telegram', 'Order alerts to a Telegram chat.', [
                F::secret('bot_token', 'Bot token'), F::text('chat_id', 'Chat ID', true),
            ]),

            // Marketing & tracking (docs/TRACKING.md)
            // When Tag Manager is on, the store loads only GTM; add GA4 and the Pixel as tags inside it.
            new IntegrationProvider('google_tag_manager', C::Marketing, 'Google Tag Manager', 'Loads the dataLayer tags on the store. When on, GA4 and Pixel below are not loaded directly: add them as tags in GTM.', [
                F::text('container_id', 'Container ID', true, 'GTM-XXXXXXX', '/^GTM-[A-Z0-9]{4,12}$/'),
            ]),
            new IntegrationProvider('google_analytics', C::Marketing, 'Google Analytics 4', 'Website analytics and e-commerce events (loaded directly only when Tag Manager is off).', [
                F::text('measurement_id', 'Measurement ID', true, 'G-XXXXXXXXXX', '/^G-[A-Z0-9]{4,16}$/'),
                F::secret('api_secret', 'Measurement Protocol API secret', required: false),
            ]),
            new IntegrationProvider('facebook_pixel', C::Marketing, 'Facebook Pixel + Conversions API', 'Conversions and retargeting (Pixel loaded directly only when Tag Manager is off).', [
                F::text('pixel_id', 'Pixel ID', true, 'Numbers only, from Events Manager.', '/^[0-9]{8,20}$/'), F::secret('access_token', 'Conversions API token', required: false),
                F::text('test_event_code', 'Test event code', help: 'Only while testing in Events Manager.'),
            ]),
        ];

        $providers = [];
        foreach ($list as $provider) {
            $providers[$provider->key] = $provider;
        }

        return self::$providers = $providers;
    }

    public static function find(string $key): ?IntegrationProvider
    {
        return self::all()[$key] ?? null;
    }

    /** @return array<string, IntegrationProvider> */
    public static function forCategory(C $category): array
    {
        return array_filter(self::all(), fn (IntegrationProvider $p) => $p->category === $category);
    }
}
