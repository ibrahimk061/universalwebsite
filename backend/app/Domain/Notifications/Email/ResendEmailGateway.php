<?php

namespace App\Domain\Notifications\Email;

use App\Domain\Integrations\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Resend (POST https://api.resend.com/emails, Bearer API key). */
final class ResendEmailGateway implements EmailGateway
{
    public const URL = 'https://api.resend.com/emails';

    public function __construct(private readonly Integration $integration) {}

    public function send(EmailMessage $message): void
    {
        $key = $this->integration->credential('api_key') ?? throw new EmailException('Resend API key is missing.');
        $from = Sender::of($this->integration);
        try {
            $res = Http::withToken($key)->acceptJson()->timeout(15)->connectTimeout(6)->post(self::URL, [
                'from' => ($from['name'] !== '' ? $from['name'].' ' : '').'<'.$from['email'].'>',
                'to' => $message->to,
                'subject' => $message->subject,
                'html' => $message->html,
                'text' => $message->text,
            ]);
        } catch (ConnectionException) {
            throw new EmailException('Could not reach Resend.');
        }
        if (! $res->successful()) {
            throw new EmailException('Resend: '.mb_substr((string) ($res->json('message') ?? 'HTTP '.$res->status()), 0, 200));
        }
    }
}
