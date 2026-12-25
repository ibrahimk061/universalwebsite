<?php

namespace App\Domain\Notifications\Email;

use App\Domain\Integrations\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** SendGrid (POST https://api.sendgrid.com/v3/mail/send, Bearer API key; 202 = accepted). */
final class SendGridEmailGateway implements EmailGateway
{
    public const URL = 'https://api.sendgrid.com/v3/mail/send';

    public function __construct(private readonly Integration $integration) {}

    public function send(EmailMessage $message): void
    {
        $key = $this->integration->credential('api_key') ?? throw new EmailException('SendGrid API key is missing.');
        $from = Sender::of($this->integration);
        try {
            $res = Http::withToken($key)->acceptJson()->timeout(15)->connectTimeout(6)->post(self::URL, [
                'personalizations' => [['to' => array_map(fn (string $e) => ['email' => $e], $message->to)]],
                'from' => array_filter(['email' => $from['email'], 'name' => $from['name']]),
                'subject' => $message->subject,
                'content' => [
                    ['type' => 'text/plain', 'value' => $message->text],
                    ['type' => 'text/html', 'value' => $message->html],
                ],
            ]);
        } catch (ConnectionException) {
            throw new EmailException('Could not reach SendGrid.');
        }
        if (! $res->successful()) {
            throw new EmailException('SendGrid: '.mb_substr((string) ($res->json('errors.0.message') ?? 'HTTP '.$res->status()), 0, 200));
        }
    }
}
