<?php

namespace App\Domain\Orders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $key_hash
 * @property string $scope
 * @property string $request_hash
 * @property int|null $response_code
 * @property array<string, mixed>|null $response_body
 * @property int|null $resource_id
 * @property Carbon $expires_at
 */
class IdempotencyKey extends Model
{
    protected $primaryKey = 'key_hash';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['response_body' => 'encrypted:array', 'expires_at' => 'datetime', 'response_code' => 'integer'];
    }
}
