<?php

namespace App\Providers;

use App\Domain\Appearance\Models\AppearanceVersion;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeSet;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\Page;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\Models\IntegrationLog;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Models\MediaFolder;
use App\Domain\Orders\Models\BlockedPhone;
use App\Domain\Orders\Models\Order;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Returns\Models\ReturnRequest;
use App\Domain\Reviews\Models\ProductReview;
use App\Domain\Shipping\Models\ShippingClass;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\Shipping\Models\ShippingZone;
use App\Domain\Tax\Models\VatRate;
use App\Policies\ActivityPolicy;
use App\Policies\AppearancePolicy;
use App\Policies\BlogPostPolicy;
use App\Policies\CatalogReferencePolicy;
use App\Policies\CategoryPolicy;
use App\Policies\CouponPolicy;
use App\Policies\IntegrationPolicy;
use App\Policies\MediaPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PagePolicy;
use App\Policies\ProductPolicy;
use App\Policies\ReviewPolicy;
use App\Policies\SettingsPolicy;
use App\Policies\ShippingPolicy;
use App\Support\Phone\BangladeshPhone;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Page::class, PagePolicy::class);
        Gate::policy(BlogPost::class, BlogPostPolicy::class);
        Gate::policy(ProductReview::class, ReviewPolicy::class);
        Gate::policy(Coupon::class, CouponPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Media::class, MediaPolicy::class);
        Gate::policy(MediaFolder::class, MediaPolicy::class);
        Gate::policy(ProductVariant::class, ProductPolicy::class);
        Gate::policy(VatRate::class, SettingsPolicy::class);
        Gate::policy(BlockedPhone::class, OrderPolicy::class);
        Gate::policy(AppearanceVersion::class, AppearancePolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(ReturnRequest::class, OrderPolicy::class);
        Gate::policy(Integration::class, IntegrationPolicy::class);
        Gate::policy(IntegrationLog::class, IntegrationPolicy::class);
        foreach ([ShippingZone::class, ShippingMethod::class, ShippingClass::class] as $model) {
            Gate::policy($model, ShippingPolicy::class);
        }
        foreach ([Brand::class, Attribute::class, AttributeSet::class] as $model) {
            Gate::policy($model, CatalogReferencePolicy::class);
        }

        // Short, stable type names in polymorphic columns (slugs, faqs, seo_metadata).
        Relation::morphMap(['category' => Category::class, 'page' => Page::class, 'blog_post' => BlogPost::class, 'product' => Product::class, 'product_variant' => ProductVariant::class, 'product_review' => ProductReview::class]);

        // Staff (and later customer) passwords. In production, also reject
        // passwords found in known data breaches.
        Password::defaults(function () {
            $rule = Password::min(12)->letters()->numbers();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        $this->configureAuthRateLimits();

        // Customer reset links open the storefront, which calls POST /auth/password/reset.
        ResetPassword::createUrlUsing(fn ($user, string $token) => config('store.storefront_url')
            .'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()]));
    }

    /**
     * Login, register and password reset: 5/min per identifier (phone or
     * email) and 20/min per IP. The IP limit is looser than the identifier
     * limit because many mobile users in Bangladesh share carrier IPs.
     */
    private function configureAuthRateLimits(): void
    {
        RateLimiter::for('auth', function (Request $request) {
            $identifier = $request->input('login') ?? $request->input('phone') ?? $request->input('email');
            $identifier = is_string($identifier) ? $identifier : '';
            $identifier = BangladeshPhone::normalize($identifier) ?? mb_strtolower(trim($identifier));

            return [
                Limit::perMinute(20)->by('auth-ip:'.$request->ip()),
                Limit::perMinute(5)->by('auth-id:'.$request->path().'|'.sha1($identifier)),
            ];
        });

        // Checkout: 10/min per IP and 20/hour per phone number (COD abuse, D-4).
        RateLimiter::for('orders', function (Request $request) {
            $phone = $request->input('customer.phone');
            $phone = BangladeshPhone::normalize(is_string($phone) ? $phone : null) ?? '';

            return [
                Limit::perMinute(10)->by('orders-ip:'.$request->ip()),
                Limit::perHour(20)->by('orders-phone:'.sha1($phone)),
            ];
        });

        // Review submissions: 10/min and 30/day per customer (spam).
        RateLimiter::for('returns', fn (Request $request) => [
            Limit::perHour(10)->by('returns-ip:'.$request->ip()),
        ]);
        // Coupon guessing: per IP, and per cart token.
        RateLimiter::for('coupons', fn (Request $request) => [
            Limit::perMinute(10)->by('coupons-ip:'.$request->ip()),
            Limit::perHour(40)->by('coupons-cart:'.sha1((string) $request->header('X-Cart-Token').'|'.$request->bearerToken())),
        ]);
        RateLimiter::for('reviews', fn (Request $request) => [
            Limit::perMinute(10)->by('reviews-min:'.$request->user()?->getAuthIdentifier()),
            Limit::perDay(30)->by('reviews-day:'.$request->user()?->getAuthIdentifier()),
        ]);
    }
}
