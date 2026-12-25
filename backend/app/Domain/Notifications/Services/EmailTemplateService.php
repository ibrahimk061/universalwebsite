<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Exceptions\IntegrationRuleViolation;
use App\Domain\Notifications\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Integrations → Email messages: subject and text for each order email. Owner only. */
final class EmailTemplateService
{
    public const SUBJECT_MAX = 191;

    public const BODY_MAX = 2000;

    /** @return array<string, array{is_enabled: bool, subject: string, body: string}> */
    public function values(): array
    {
        $rows = EmailTemplate::query()->get()->keyBy('event');
        $out = [];
        foreach (array_keys(OrderEmailNotifier::events()) as $event) {
            $out[$event] = [
                'is_enabled' => (bool) ($rows[$event]->is_enabled ?? false),
                'subject' => (string) ($rows[$event]->subject ?? ''),
                'body' => (string) ($rows[$event]->body ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, array{is_enabled?: mixed, subject?: mixed, body?: mixed}>  $data
     *
     * @throws IntegrationRuleViolation field is "<event>.subject" or "<event>.body"
     */
    public function save(array $data, User $actor): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::SettingsManage->value)) {
            throw new IntegrationRuleViolation('Only the Owner can change email messages.', 'permission');
        }
        $clean = [];
        foreach (array_keys(OrderEmailNotifier::events()) as $event) {
            $enabled = (bool) ($data[$event]['is_enabled'] ?? false);
            $subject = trim(str_replace(["\r", "\n"], ' ', strip_tags((string) ($data[$event]['subject'] ?? ''))));
            $body = trim(strip_tags(str_replace("\r\n", "\n", (string) ($data[$event]['body'] ?? ''))));
            foreach (['subject' => [$subject, self::SUBJECT_MAX], 'body' => [$body, self::BODY_MAX]] as $field => [$value, $max]) {
                if ($value === '' && $enabled) {
                    throw new IntegrationRuleViolation('Write the '.$field.' or switch this email off.', "{$event}.{$field}");
                }
                if (mb_strlen($value) > $max) {
                    throw new IntegrationRuleViolation("Use up to {$max} characters.", "{$event}.{$field}");
                }
                preg_match_all('/\{[a-z_]+\}/', $value, $m);
                $unknown = array_diff(array_unique($m[0]), OrderEmailNotifier::PLACEHOLDERS);
                if ($unknown !== []) {
                    throw new IntegrationRuleViolation('Unknown placeholder '.implode(', ', $unknown).'. Use '.implode(' ', OrderEmailNotifier::PLACEHOLDERS).'.', "{$event}.{$field}");
                }
            }
            $clean[$event] = ['is_enabled' => $enabled, 'subject' => $subject, 'body' => $body];
        }

        DB::transaction(function () use ($clean, $actor) {
            foreach ($clean as $event => $values) {
                EmailTemplate::query()->updateOrCreate(['event' => $event], $values);
            }
            activity('integrations')->causedBy($actor)->event('updated')
                ->withProperties(['email_templates' => array_map(fn ($v) => ['enabled' => $v['is_enabled']], $clean)])
                ->log('Email messages updated');
        });
    }
}
