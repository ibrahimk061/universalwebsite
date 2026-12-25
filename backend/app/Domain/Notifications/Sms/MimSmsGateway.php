<?php

namespace App\Domain\Notifications\Sms;

use App\Domain\Integrations\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** MiMSMS JSON API (api.mimsms.com/api/SmsSending/SMS): UserName + Apikey, statusCode "200" = accepted. */
final class MimSmsGateway implements SmsGateway
{
    public const DEFAULT_URL = 'https://api.mimsms.com/api/SmsSending/SMS';

    public function __construct(private readonly Integration $integration) {}

    public function send(string $phone, string $text): void
    {
        $key = $this->integration->credential('api_key') ?? throw new SmsException('MiMSMS API key is missing.');
        $user = $this->integration->setting('username') ?? throw new SmsException('MiMSMS username is missing.');
        try {
            $res = Http::asJson()->acceptJson()->timeout(15)->connectTimeout(6)
                ->post($this->integration->setting('base_url') ?? self::DEFAULT_URL, [
                    'UserName' => $user,
                    'Apikey' => $key,
                    'MobileNumber' => ltrim($phone, '+'),
                    'CampaignId' => 'null',
                    'SenderName' => (string) $this->integration->setting('sender_id'),
                    'TransactionType' => 'T', // transactional
                    'Message' => $text,
                ]);
        } catch (ConnectionException) {
            throw new SmsException('Could not reach MiMSMS.');
        }
        $data = (array) ($res->json() ?? []);
        if (! $res->successful() || (string) ($data['statusCode'] ?? '') !== '200') {
            throw new SmsException('MiMSMS: '.mb_substr((string) ($data['responseResult'] ?? 'HTTP '.$res->status()), 0, 200)
                .(isset($data['statusCode']) ? ' (code '.$data['statusCode'].')' : ''));
        }
    }
}
