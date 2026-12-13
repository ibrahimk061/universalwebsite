<?php

namespace App\Domain\Settings\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Settings\Exceptions\SettingsRuleViolation;
use App\Domain\Settings\Models\BusinessSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\CauserResolver;

/**
 * Business rules the owner sets in the admin instead of in code.
 * Owner only (settings.manage); every change is in the activity log.
 */
final class BusinessSettings
{
    /** Max quantity of one item (cart line) per order. Owner request 2026-12-13. */
    public const MAX_QTY_PER_LINE = 'max_qty_per_line';

    /** Max open (unfinished) COD orders per phone number. D-4, 2026-12-13. */
    public const MAX_OPEN_COD_ORDERS_PER_PHONE = 'max_open_cod_orders_per_phone';

    private const CACHE_KEY = 'business_settings.v1';

    /**
     * @return array<string, array{label: string, help: string, default: int, min: int, max: int}>
     */
    public static function definitions(): array
    {
        return [
            self::MAX_QTY_PER_LINE => [
                'label' => 'Max quantity per item in one order',
                'help' => 'Customers cannot add more than this of one product option to an order.',
                'default' => 5, 'min' => 1, 'max' => 999,
            ],
            self::MAX_OPEN_COD_ORDERS_PER_PHONE => [
                'label' => 'Max open cash-on-delivery orders per phone',
                'help' => 'A phone number with this many unfinished COD orders cannot place another until one is completed or cancelled.',
                'default' => 3, 'min' => 1, 'max' => 50,
            ],
        ];
    }

    public function int(string $key): int
    {
        $definition = self::definitions()[$key] ?? throw new SettingsRuleViolation("Unknown setting {$key}.", $key);
        $value = $this->all()[$key] ?? null;

        return is_int($value) ? $value : $definition['default'];
    }

    public function maxQtyPerLine(): int
    {
        return $this->int(self::MAX_QTY_PER_LINE);
    }

    public function maxOpenCodOrdersPerPhone(): int
    {
        return $this->int(self::MAX_OPEN_COD_ORDERS_PER_PHONE);
    }

    /** @return array<string, int> saved values merged over defaults */
    public function values(): array
    {
        $values = [];
        foreach (array_keys(self::definitions()) as $key) {
            $values[$key] = $this->int($key);
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function save(array $input, User $actor): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::SettingsManage->value)) {
            throw new SettingsRuleViolation('Only the Owner can change business settings.', 'permission');
        }

        $clean = [];
        foreach (self::definitions() as $key => $definition) {
            if (! array_key_exists($key, $input)) {
                continue;
            }
            $raw = $input[$key];
            $value = is_int($raw) ? $raw : (is_string($raw) && ctype_digit(trim($raw)) ? (int) trim($raw) : null);
            if ($value === null || $value < $definition['min'] || $value > $definition['max']) {
                throw new SettingsRuleViolation("{$definition['label']} must be between {$definition['min']} and {$definition['max']}.", $key);
            }
            $clean[$key] = $value;
        }

        $causers = app(CauserResolver::class);
        $causers->setCauser($actor);
        try {
            DB::transaction(function () use ($clean) {
                foreach ($clean as $key => $value) {
                    $setting = BusinessSetting::query()->firstOrNew(['key' => $key]);
                    $setting->value = $value;
                    $setting->save();
                }
            });
        } finally {
            $causers->setCauser(null);
            Cache::forget(self::CACHE_KEY);
        }
    }

    /** @return array<string, mixed> */
    private function all(): array
    {
        /** @var array<string, mixed> */
        return Cache::rememberForever(self::CACHE_KEY, fn () => BusinessSetting::query()->pluck('value', 'key')->all());
    }
}
