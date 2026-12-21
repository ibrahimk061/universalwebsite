<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Coupons (D-7, FlowTech model): % or fixed, minimum order, maximum
 * discount, dates, total and per-phone limits, scope all / categories /
 * products, optional free delivery. One coupon per cart/order. Money in paisa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description', 200)->nullable();
            $table->string('type', 10); // percent | fixed
            // percent: whole percent 1–100; fixed: paisa.
            $table->unsignedBigInteger('value')->default(0);
            $table->string('scope', 12)->default('all'); // all | categories | products
            $table->unsignedBigInteger('min_order_amount')->default(0);
            $table->unsignedBigInteger('max_discount_amount')->nullable();
            $table->boolean('free_shipping')->default(false);
            $table->boolean('applies_to_sale_items')->default(false);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('coupon_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->string('target_type', 10); // category | product
            $table->unsignedBigInteger('target_id');
            $table->unique(['coupon_id', 'target_type', 'target_id']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20);
            $table->unsignedBigInteger('discount_amount');
            $table->timestamps();
            $table->index(['coupon_id', 'phone']);
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->string('coupon_code', 40)->nullable()->after('token_hash');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->string('coupon_code', 40)->nullable()->after('discount_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('coupon_code'));
        Schema::table('carts', fn (Blueprint $table) => $table->dropColumn('coupon_code'));
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupon_targets');
        Schema::dropIfExists('coupons');
    }
};
