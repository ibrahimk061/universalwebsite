<?php

namespace App\Domain\Notifications\Sms;

use App\Domain\Integrations\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Twilio Programmable Messaging (Messages.json, basic auth). */
final class TwilioGateway implements SmsGateway
{
    public function __construct(private readonly Integration $integration) {}

    public function send(string $phone, string $text): void
    {
        $sid = $this->integration->setting('account_sid') ?? throw new SmsException('Twilio account SID is missing.');
        $token = $this->integration->credential('auth_token') ?? throw new SmsException('Twilio auth token is missing.');
        if (preg_match('/^AC[a-zA-Z0-9]{32}$/', $sid) !== 1) {
            throw new SmsException('Twilio account SID looks wrong (it starts with AC).');
        }
        try {
            $res = Http::asForm()->acceptJson()->withBasicAuth($sid, $token)->timeout(15)->connectTimeout(6)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                    'To' => $phone,
                    'From' => (string) $this->integration->setting('from_number'),
                    'Body' => $text,
                ]);
        } catch (ConnectionException) {
            throw new SmsException('Could not reach Twilio.');
        }
        if (! $res->successful()) {
            throw new SmsException('Twilio: '.mb_substr((string) ($res->json('message') ?? 'HTTP '.$res->status()), 0, 200));
        }
    }
}
