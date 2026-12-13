<?php

namespace App\Domain\Routing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $from_path
 * @property string $to_path
 * @property int $status_code
 * @property int $hits
 */
class Redirect extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status_code' => 'integer', 'hits' => 'integer'];
    }
}
