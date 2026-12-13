<?php

namespace App\Domain\Orders\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A phone number that may not place orders (D-4). Managed by staff.
 *
 * @property int $id
 * @property string $phone
 * @property string|null $reason
 * @property int|null $blocked_by
 */
class BlockedPhone extends Model
{
    use LogsActivity;

    protected $fillable = ['phone', 'reason'];

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    public static function isBlocked(string $e164): bool
    {
        return self::query()->where('phone', $e164)->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('orders')->logOnly(['phone', 'reason'])->logOnlyDirty();
    }
}
