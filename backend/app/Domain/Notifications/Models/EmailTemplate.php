<?php

namespace App\Domain\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $event
 * @property bool $is_enabled
 * @property string $subject
 * @property string $body plain text with placeholders
 */
class EmailTemplate extends Model
{
    protected $fillable = ['event', 'is_enabled', 'subject', 'body'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }
}
