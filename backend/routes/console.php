<?php

use App\Domain\Cart\Models\Cart;
use App\Domain\Orders\Models\IdempotencyKey;
use Illuminate\Support\Facades\Schedule;

// Remove customer API tokens that expired more than 24 hours ago.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Delete guest carts 30 days after their last change.
Schedule::call(fn () => Cart::query()->whereNull('user_id')->where('expires_at', '<', now())->delete())
    ->name('carts:prune-guest')->daily();

// Idempotency keys are only needed for 24 hours.
Schedule::call(fn () => IdempotencyKey::query()->where('expires_at', '<', now())->delete())
    ->name('idempotency-keys:prune')->daily();
