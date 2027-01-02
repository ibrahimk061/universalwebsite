<?php

use App\Http\Controllers\Api\V1\Appearance\AppearanceController;
use App\Http\Controllers\Api\V1\Auth\CustomerAuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Cart\CartController;
use App\Http\Controllers\Api\V1\Catalog\CategoryController;
use App\Http\Controllers\Api\V1\Catalog\ProductController;
use App\Http\Controllers\Api\V1\Catalog\ResolvePathController;
use App\Http\Controllers\Api\V1\Catalog\SearchController;
use App\Http\Controllers\Api\V1\Catalog\SitemapController;
use App\Http\Controllers\Api\V1\Content\BlogController;
use App\Http\Controllers\Api\V1\Content\PageController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\Orders\OrderController;
use App\Http\Controllers\Api\V1\Payments\PaymentCallbackController;
use App\Http\Controllers\Api\V1\Reviews\ReviewController;
use App\Http\Controllers\Api\V1\Shipping\ShippingController;
use App\Http\Controllers\Api\V1\Webhooks\CourierWebhookController;
use App\Http\Controllers\Api\V1\WishlistController;
use App\Http\Middleware\EnsureActiveCustomer;
use Illuminate\Support\Facades\Route;

// All routes here are prefixed with /api/v1 (bootstrap/app.php).

Route::get('/health', HealthController::class)
    ->middleware('throttle:60,1')
    ->name('api.v1.health');

// Customer auth (docs/API_CONTRACT.md §7). Limiter "auth" is defined in AppServiceProvider.
Route::prefix('auth')->name('api.v1.auth.')->group(function () {
    Route::middleware('throttle:auth')->group(function () {
        Route::post('/register', [CustomerAuthController::class, 'register'])->name('register');
        Route::post('/login', [CustomerAuthController::class, 'login'])->name('login');
        Route::post('/password/forgot', [PasswordResetController::class, 'forgot'])->name('password.forgot');
        Route::post('/password/reset', [PasswordResetController::class, 'reset'])->name('password.reset');
    });

    Route::post('/logout', [CustomerAuthController::class, 'logout'])
        ->middleware(['auth:sanctum', EnsureActiveCustomer::class])
        ->name('logout');
});

Route::middleware(['auth:sanctum', EnsureActiveCustomer::class, 'throttle:60,1'])
    ->prefix('me')->name('api.v1.me.')->group(function () {
        Route::get('/', [MeController::class, 'show'])->name('show');
        Route::patch('/', [MeController::class, 'update'])->name('update');
        Route::get('/orders', [MeController::class, 'orders'])->name('orders');
        Route::get('/reviewable', [ReviewController::class, 'reviewable'])->name('reviewable');
        Route::post('/reviews', [ReviewController::class, 'store'])->middleware('throttle:reviews')->name('reviews.store');
        Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
        Route::get('/wishlist/ids', [WishlistController::class, 'ids'])->name('wishlist.ids');
        Route::post('/wishlist', [WishlistController::class, 'store'])->name('wishlist.store');
        Route::delete('/wishlist/{product}', [WishlistController::class, 'destroy'])->whereNumber('product')->name('wishlist.destroy');
    });

// Public catalog (docs/API_CONTRACT.md §2). 120/min per IP.
Route::middleware('throttle:120,1')->name('api.v1.')->group(function () {
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('/categories/{path}', [CategoryController::class, 'show'])
        ->where('path', '[a-z0-9\-]+(?:/[a-z0-9\-]+){0,2}')
        ->name('categories.show');
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/{slug}', [ProductController::class, 'show'])
        ->where('slug', '[a-z0-9\-]+')
        ->name('products.show');
    Route::get('/products/{slug}/reviews', [ReviewController::class, 'index'])
        ->where('slug', '[a-z0-9\-]+')
        ->name('products.reviews');
    Route::get('/pages/{slug}', [PageController::class, 'show'])
        ->where('slug', '[a-z0-9\-]+')
        ->name('pages.show');
    Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
    Route::get('/blog/{slug}', [BlogController::class, 'show'])
        ->where('slug', '[a-z0-9\-]+')
        ->name('blog.show');
    Route::get('/resolve', ResolvePathController::class)->name('resolve');
    Route::get('/sitemap', SitemapController::class)->name('sitemap');
    Route::get('/appearance', [AppearanceController::class, 'show'])->name('appearance');
    Route::get('/sections', [AppearanceController::class, 'sections'])->name('sections');
});

// Product search (docs/API_CONTRACT.md §2). Suggestions fire while typing, so they get a looser limit.
Route::prefix('search')->name('api.v1.search.')->group(function () {
    Route::get('/', [SearchController::class, 'index'])->middleware('throttle:30,1')->name('index');
    Route::get('/suggest', [SearchController::class, 'suggest'])->middleware('throttle:90,1')->name('suggest');
});

// Delivery areas and charge estimates (docs/API_CONTRACT.md §3).
Route::prefix('shipping')->name('api.v1.shipping.')->group(function () {
    Route::get('/areas', [ShippingController::class, 'areas'])->middleware('throttle:120,1')->name('areas');
    Route::post('/estimate', [ShippingController::class, 'estimate'])->middleware('throttle:60,1')->name('estimate');
});

// Cart (docs/API_CONTRACT.md §4). Guests send X-Cart-Token; customers may add a Bearer token.
Route::prefix('cart')->name('api.v1.cart.')->middleware('throttle:60,1')->group(function () {
    Route::post('/', [CartController::class, 'store'])->name('store');
    Route::get('/', [CartController::class, 'show'])->name('show');
    Route::post('/items', [CartController::class, 'addItem'])->name('items.store');
    Route::patch('/items/{item}', [CartController::class, 'updateItem'])->whereNumber('item')->name('items.update');
    Route::delete('/items/{item}', [CartController::class, 'removeItem'])->whereNumber('item')->name('items.destroy');
    Route::post('/validate', [CartController::class, 'validateCart'])->name('validate');
    Route::post('/coupon', [CartController::class, 'applyCoupon'])->middleware('throttle:coupons')->name('coupon.store');
    Route::delete('/coupon', [CartController::class, 'removeCoupon'])->name('coupon.destroy');
});

// Checkout and order lookup (docs/API_CONTRACT.md §5). Limiter "orders" is defined in AppServiceProvider.
Route::prefix('orders')->name('api.v1.orders.')->group(function () {
    Route::post('/', [OrderController::class, 'store'])->middleware('throttle:orders')->name('store');
    Route::middleware('throttle:30,1')->group(function () {
        Route::get('/{reference}', [OrderController::class, 'show'])->where('reference', '[A-Za-z0-9\-]{3,20}')->name('show');
        Route::post('/{reference}/cancel', [OrderController::class, 'cancel'])
            ->where('reference', '[A-Za-z0-9\-]{3,20}')->name('cancel');
        Route::post('/{reference}/returns', [OrderController::class, 'requestReturn'])
            ->where('reference', '[A-Za-z0-9\-]{3,20}')->middleware('throttle:returns')->name('returns.store');
        Route::post('/{reference}/payments', [OrderController::class, 'pay'])
            ->where('reference', '[A-Za-z0-9\-]{3,20}')->middleware('throttle:10,1')->name('payments.store');
        Route::post('/{reference}/tracking/purchase-sent', [OrderController::class, 'purchaseSent'])
            ->where('reference', '[A-Za-z0-9\-]{3,20}')->name('tracking.purchase-sent');
    });
});

// Customer returns from bKash/Nagad (docs/API_CONTRACT.md §5.3). Verified with the gateway's API, never trusted as is.
Route::get('/payments/{gateway}/callback', PaymentCallbackController::class)
    ->whereIn('gateway', ['bkash', 'nagad'])->middleware('throttle:60,1')->name('api.v1.payments.callback');

// Courier status webhooks (docs/API_CONTRACT.md §9). Authenticated by the courier's Bearer token.
Route::prefix('webhooks/couriers')->name('api.v1.webhooks.couriers.')->middleware('throttle:240,1')->group(function () {
    Route::post('/steadfast', [CourierWebhookController::class, 'steadfast'])->name('steadfast');
    Route::post('/pathao', [CourierWebhookController::class, 'pathao'])->name('pathao');
    Route::post('/carrybee', [CourierWebhookController::class, 'carrybee'])->name('carrybee');
});
