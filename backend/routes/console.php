<?php

use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Orders\Models\IdempotencyKey;
use App\Domain\Payments\Services\PaymentService;
use App\Support\Storefront\StorefrontRevalidator;
use Illuminate\Support\Facades\Schedule;

// Remove customer API tokens that expired more than 24 hours ago.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Delete guest carts 30 days after their last change.
Schedule::call(fn () => Cart::query()->whereNull('user_id')->where('expires_at', '<', now())->delete())
    ->name('carts:prune-guest')->daily();

// Idempotency keys are only needed for 24 hours.
Schedule::call(fn () => IdempotencyKey::query()->where('expires_at', '<', now())->delete())
    ->name('idempotency-keys:prune')->daily();

// Scheduled sales: keep listing prices (sort, filter) in step when a sale starts or ends,
// and tell the storefront to drop its cached product data. Carts and checkout always
// price live, so they never wait for this.
Schedule::call(function () {
    if (app(ProductService::class)->refreshScheduledSalePrices() > 0) {
        app(StorefrontRevalidator::class)->revalidate(['products'], 'scheduled sale started or ended');
    }
})->name('catalog:scheduled-sale-prices')->everyMinute()->withoutOverlapping();

// Payments whose customer closed the browser before returning: ask bKash/Nagad again.
Schedule::call(fn () => app(PaymentService::class)->reconcile())
    ->name('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();
