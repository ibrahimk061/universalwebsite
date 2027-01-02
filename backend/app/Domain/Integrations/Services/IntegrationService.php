<?php

namespace App\Domain\Integrations\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Domain\Integrations\Exceptions\IntegrationRuleViolation;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\Models\IntegrationLog;
use App\Models\User;
use App\Support\Storefront\StorefrontRevalidator;
use Illuminate\Support\Facades\DB;

/**
 * Saves provider settings. Owner only (settings.manage). A secret left empty
 * keeps its saved value, so saved secrets never need to be shown again. The
 * activity log records which secrets changed, never their values.
 */
final class IntegrationService
{
    private const MAX_VALUE = 4000; // RSA keys (Nagad) are long

    public function __construct(private readonly StorefrontRevalidator $revalidator) {}

    /**
     * @param  array{display_name?: mixed, is_active?: mixed, values?: array<string, mixed>}  $data
     */
    public function save(string $providerKey, array $data, User $actor): Integration
    {
        $this->authorize($actor);
        $provider = IntegrationCatalog::find($providerKey)
            ?? throw new IntegrationRuleViolation('Unknown provider.', 'provider');

        /** @var Integration $integration */
        $integration = Integration::query()->where('provider', $provider->key)->first() ?? new Integration;
        $integration->provider = $provider->key;
        $credentials = $integration->credentials ?? [];
        $settings = $integration->settings ?? [];
        $changedSecrets = [];
        $values = (array) ($data['values'] ?? []);

        foreach ($provider->fields as $field) {
            $raw = $values[$field->key] ?? null;
            $value = is_scalar($raw) ? trim((string) $raw) : '';
            if (mb_strlen($value) > self::MAX_VALUE) {
                throw new IntegrationRuleViolation("{$field->label} is too long.", $field->key);
            }

            if ($field->secret) {
                if ($value !== '') {
                    if (($credentials[$field->key] ?? null) !== $value) {
                        $changedSecrets[] = $field->key;
                    }
                    $credentials[$field->key] = $value;
                }

                continue;
            }

            if ($field->options !== null && $value !== '' && ! in_array($value, $field->options, true)) {
                throw new IntegrationRuleViolation("Choose a valid {$field->label}.", $field->key);
            }
            if ($field->url && $value !== '' && (filter_var($value, FILTER_VALIDATE_URL) === false || ! str_starts_with($value, 'https://'))) {
                throw new IntegrationRuleViolation("{$field->label} must be an https:// address.", $field->key);
            }
            if ($field->pattern !== null && $value !== '' && preg_match($field->pattern, $value) !== 1) {
                throw new IntegrationRuleViolation("Check the {$field->label}: it does not look right.", $field->key);
            }
            $settings[$field->key] = $value;
        }

        $active = (bool) ($data['is_active'] ?? $integration->is_active);
        if ($active) {
            foreach ($provider->fields as $field) {
                $present = $field->secret ? ($credentials[$field->key] ?? '') !== '' : ($settings[$field->key] ?? '') !== '';
                if ($field->required && ! $present) {
                    throw new IntegrationRuleViolation("{$field->label} is required to turn this on.", $field->key);
                }
            }
        }

        $saved = DB::transaction(function () use ($integration, $provider, $data, $credentials, $settings, $active, $changedSecrets, $actor) {
            $before = $integration->exists ? ['is_active' => $integration->is_active, 'settings' => $integration->settings] : null;
            $displayName = trim((string) ($data['display_name'] ?? ''));

            $integration->category = $provider->category;
            $integration->display_name = $displayName === '' ? null : mb_substr($displayName, 0, 120);
            $integration->is_active = $active;
            $integration->settings = $settings;
            $integration->credentials = $credentials === [] ? null : $credentials;
            $integration->save();

            activity('integrations')->performedOn($integration)->causedBy($actor)
                ->event($before === null ? 'created' : 'updated')
                ->withProperties([
                    'old' => $before,
                    'attributes' => ['is_active' => $active, 'settings' => $settings],
                    'secrets_changed' => $changedSecrets,
                ])
                ->log("Integration {$provider->label} saved");

            return $integration;
        });
        $this->refreshStorefront($provider->category);

        return $saved;
    }

    public function remove(Integration $integration, User $actor): void
    {
        $this->authorize($actor);
        DB::transaction(function () use ($integration, $actor) {
            activity('integrations')->performedOn($integration)->causedBy($actor)->event('deleted')
                ->log('Integration '.$integration->label().' removed');
            $integration->delete();
        });
        $this->refreshStorefront($integration->category);
    }

    /** Tracking IDs and checkout payment options are part of GET /appearance, so the storefront must refetch it. */
    private function refreshStorefront(IntegrationCategory $category): void
    {
        if ($category === IntegrationCategory::Marketing || $category === IntegrationCategory::Payment) {
            $this->revalidator->revalidate(['appearance'], $category === IntegrationCategory::Payment ? 'payment settings' : 'tracking settings');
        }
    }

    /**
     * @param  array<string, mixed>  $context  no secrets or full personal data
     */
    public static function log(Integration|string $integration, string $action, bool $ok, ?string $message = null, array $context = []): IntegrationLog
    {
        return IntegrationLog::query()->create([
            'integration_id' => $integration instanceof Integration ? $integration->id : null,
            'provider' => $integration instanceof Integration ? $integration->provider : $integration,
            'action' => mb_substr($action, 0, 60),
            'status' => $ok ? 'success' : 'failed',
            'message' => $message === null ? null : mb_substr($message, 0, 500),
            'context' => $context === [] ? null : $context,
        ]);
    }

    private function authorize(User $actor): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::SettingsManage->value)) {
            throw new IntegrationRuleViolation('Only the Owner can change integrations.', 'permission');
        }
    }
}
