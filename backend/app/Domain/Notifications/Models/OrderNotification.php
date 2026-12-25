<?php

namespace App\Domain\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

/** One message per order + event + channel (unique), so it is never sent twice. */
class OrderNotification extends Model
{
    protected $guarded = ['id'];
}
