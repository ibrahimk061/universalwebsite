<?php

namespace App\Domain\Integrations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Sync logs": one row per call to or from a provider. Context must not
 * hold secrets or full personal data.
 *
 * @property int $id
 * @property int|null $integration_id
 * @property string $provider
 * @property string $action
 * @property string $status
 * @property string|null $message
 * @property array<string, mixed>|null $context
 */
class IntegrationLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['integration_id', 'provider', 'action', 'status', 'message', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }
}
