<?php

namespace App\Domain\Appearance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $status draft|published|backup
 * @property string $theme
 * @property array<string, mixed> $data
 * @property string|null $note
 * @property int|null $created_by
 * @property int|null $published_by
 * @property Carbon|null $published_at
 * @property Carbon $created_at
 */
class AppearanceVersion extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const BACKUP = 'backup';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'published_at' => 'datetime'];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
