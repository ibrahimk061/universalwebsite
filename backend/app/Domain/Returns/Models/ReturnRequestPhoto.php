<?php

namespace App\Domain\Returns\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Customer photo, kept on the private "local" disk; staff see it through
 * an authenticated admin route only.
 *
 * @property int $id
 * @property int $return_request_id
 * @property string $path
 * @property string $mime
 * @property int $size
 */
class ReturnRequestPhoto extends Model
{
    public const DISK = 'local';

    protected $guarded = ['id'];
}
