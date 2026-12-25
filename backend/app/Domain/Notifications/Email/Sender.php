<?php

namespace App\Domain\Notifications\Email;

use App\Domain\Integrations\Models\Integration;

/** The "From" of every store email: the integration's from_email and the store name. */
final class Sender
{
    /** @return array{email: string, name: string} */
    public static function of(Integration $integration): array
    {
        $email = trim((string) $integration->setting('from_email'));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new EmailException('Set a valid "From email" for '.$integration->label().'.');
        }

        return ['email' => $email, 'name' => trim(str_replace(['"', "\r", "\n"], '', (string) config('store.name')))];
    }
}
