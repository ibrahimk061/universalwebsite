<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

/** Records every staff sign-in (who, when, IP) in the audit log. */
class LogStaffSignIn
{
    public function handle(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User || ! $user->is_staff) {
            return;
        }

        activity('staff')
            ->performedOn($user)
            ->causedBy($user)
            ->event('staff.signed_in')
            ->withProperties(['ip' => request()->ip()])
            ->log('Staff signed in');
    }
}
