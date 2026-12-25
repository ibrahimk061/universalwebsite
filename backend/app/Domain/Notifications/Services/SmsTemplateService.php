<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Exceptions\IntegrationRuleViolation;
use App\Domain\Notifications\Models\SmsTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Integrations → SMS messages: the text sent for each order event. Owner only. */
final class SmsTemplateService
{
    public const MAX_LENGTH = 480;

    /** @return array<string, array{is_enabled: bool, body: string}> */
    public function values(): array
    {
        $rows = SmsTemplate::query()->get()->keyBy('event');
        $out = [];
        foreach (array_keys(OrderSmsNotifier::EVENTS) as $event) {
            $out[$event] = ['is_enabled' => (bool) ($rows[$event]->is_enabled ?? false), 'body' => (string) ($rows[$event]->body ?? '')];
        }

        return $out;
    }

    /**
     * @param  array<string, array{is_enabled?: mixed, body?: mixed}>  $data
     *
     * @throws IntegrationRuleViolation field is "<event>.body"
     */
    public function save(array $data, User $actor): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::SettingsManage->value)) {
            throw new IntegrationRuleViolation('Only the Owner can change SMS messages.', 'permission');
        }
        $clean = [];
        foreach (array_keys(OrderSmsNotifier::EVENTS) as $event) {
            $body = trim(strip_tags((string) ($data[$event]['body'] ?? '')));
            $enabled = (bool) ($data[$event]['is_enabled'] ?? false);
            if ($body === '' && $enabled) {
                throw new IntegrationRuleViolation('Write the message or switch it off.', "{$event}.body");
            }
            if (mb_strlen($body) > self::MAX_LENGTH) {
                throw new IntegrationRuleViolation('Use up to '.self::MAX_LENGTH.' characters.', "{$event}.body");
            }
            preg_match_all('/\{[a-z_]+\}/', $body, $m);
            $unknown = array_diff(array_unique($m[0]), OrderSmsNotifier::PLACEHOLDERS);
            if ($unknown !== []) {
                throw new IntegrationRuleViolation('Unknown placeholder '.implode(', ', $unknown).'. Use '.implode(' ', OrderSmsNotifier::PLACEHOLDERS).'.', "{$event}.body");
            }
            $clean[$event] = ['is_enabled' => $enabled, 'body' => $body];
        }

        DB::transaction(function () use ($clean, $actor) {
            foreach ($clean as $event => $values) {
                SmsTemplate::query()->updateOrCreate(['event' => $event], $values);
            }
            activity('integrations')->causedBy($actor)->event('updated')
                ->withProperties(['sms_templates' => array_map(fn ($v) => ['enabled' => $v['is_enabled']], $clean)])
                ->log('SMS messages updated');
        });
    }
}
