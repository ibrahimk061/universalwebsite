<?php

namespace App\Domain\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $event
 * @property bool $is_enabled
 * @property string $body
 */
class SmsTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }
}
