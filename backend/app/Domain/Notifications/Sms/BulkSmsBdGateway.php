<?php

namespace App\Domain\Notifications\Sms;

use App\Domain\Integrations\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** BulkSMSBD (bulksmsbd.net/api/smsapi): api_key, senderid, number 8801…, response_code 202 = accepted. */
final class BulkSmsBdGateway implements SmsGateway
{
    public const DEFAULT_URL = 'https://bulksmsbd.net/api/smsapi';

    public function __construct(private readonly Integration $integration) {}

    public function send(string $phone, string $text): void
    {
        $key = $this->integration->credential('api_key') ?? throw new SmsException('BulkSMSBD API key is missing.');
        try {
            $res = Http::asForm()->acceptJson()->timeout(15)->connectTimeout(6)
                ->post($this->integration->setting('base_url') ?? self::DEFAULT_URL, [
                    'api_key' => $key,
                    'type' => SmsText::isUnicode($text) ? 'unicode' : 'text',
                    'number' => ltrim($phone, '+'),
                    'senderid' => (string) $this->integration->setting('sender_id'),
                    'message' => $text,
                ]);
        } catch (ConnectionException) {
            throw new SmsException('Could not reach BulkSMSBD.');
        }
        $data = (array) ($res->json() ?? []);
        if (! $res->successful() || (int) ($data['response_code'] ?? 0) !== 202) {
            throw new SmsException('BulkSMSBD: '.mb_substr((string) ($data['error_message'] ?? $data['success_message'] ?? 'HTTP '.$res->status()), 0, 200)
                .(isset($data['response_code']) ? ' (code '.$data['response_code'].')' : ''));
        }
    }
}
