<?php

namespace App\Domain\Promotions\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $coupon_id
 * @property string $target_type category|product
 * @property int $target_id
 */
class CouponTarget extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];
}
