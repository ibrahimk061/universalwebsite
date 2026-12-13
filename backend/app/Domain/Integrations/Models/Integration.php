<?php

namespace App\Domain\Integrations\Models;

use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Domain\Integrations\Services\IntegrationCatalog;
use App\Domain\Integrations\Services\IntegrationProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Settings for one provider. Secrets live in `credentials` (encrypted with
 * APP_KEY, hidden from arrays and the activity log); only IntegrationService
 * writes them.
 *
 * @property int $id
 * @property string $provider
 * @property IntegrationCategory $category
 * @property string|null $display_name
 * @property bool $is_active
 * @property array<string, string>|null $credentials
 * @property array<string, string>|null $settings
 */
class Integration extends Model
{
    protected $fillable = ['display_name', 'is_active', 'settings'];

    protected $hidden = ['credentials'];

    protected $attributes = ['is_active' => false];

    protected function casts(): array
    {
        return [
            'category' => IntegrationCategory::class,
            'is_active' => 'boolean',
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'last_tested_at' => 'datetime',
            'last_test_ok' => 'boolean',
        ];
    }

    public function definition(): ?IntegrationProvider
    {
        return IntegrationCatalog::find($this->provider);
    }

    public function label(): string
    {
        return $this->display_name ?: ($this->definition()->label ?? $this->provider);
    }

    /** Secret value for an adapter; never send it to a browser. */
    public function credential(string $key): ?string
    {
        $value = ($this->credentials ?? [])[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function setting(string $key): ?string
    {
        $value = ($this->settings ?? [])[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function logs(): HasMany
    {
        return $this->hasMany(IntegrationLog::class);
    }
}
