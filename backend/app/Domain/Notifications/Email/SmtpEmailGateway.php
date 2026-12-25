<?php

namespace App\Domain\Notifications\Email;

use App\Domain\Integrations\Models\Integration;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/** The store's own mail server (Integrations → Email → SMTP). */
final class SmtpEmailGateway implements EmailGateway
{
    public function __construct(private readonly Integration $integration) {}

    /**
     * Laravel mailer config for the saved settings. ssl = implicit TLS
     * (usually port 465), tls = STARTTLS required, none = plain.
     *
     * @return array<string, mixed>
     */
    public function transportConfig(): array
    {
        $host = trim((string) $this->integration->setting('host'));
        $port = (int) $this->integration->setting('port');
        if ($host === '' || $port < 1 || $port > 65535) {
            throw new EmailException('Set the SMTP host and port.');
        }
        $encryption = $this->integration->setting('encryption') ?? 'tls';

        return [
            'transport' => 'smtp',
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $host,
            'port' => $port,
            'username' => $this->integration->setting('username') ?: null,
            'password' => $this->integration->credential('password') ?: null,
            'timeout' => 15,
            'require_tls' => $encryption === 'tls',
            'auto_tls' => $encryption !== 'none',
        ];
    }

    public function send(EmailMessage $message): void
    {
        $from = Sender::of($this->integration);
        $config = $this->transportConfig();
        try {
            Mail::build($config)->send([], [], function (Message $m) use ($message, $from) {
                $m->from($from['email'], $from['name'])->to($message->to)->subject($message->subject)
                    ->html($message->html)->text($message->text);
            });
        } catch (TransportExceptionInterface $e) {
            throw new EmailException('SMTP: '.mb_substr(self::withoutSecrets($e->getMessage(), $config), 0, 200));
        } catch (Throwable $e) {
            throw new EmailException('SMTP: could not send ('.class_basename($e).').');
        }
    }

    /** @param array<string, mixed> $config */
    private static function withoutSecrets(string $text, array $config): string
    {
        $password = $config['password'] ?? null;

        return is_string($password) && $password !== '' ? str_replace($password, '****', $text) : $text;
    }
}
