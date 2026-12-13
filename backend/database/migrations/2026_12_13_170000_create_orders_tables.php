<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orders (docs/ERD.md "Orders"). Amounts are paisa. Order items, the
 * address and the delivery option are snapshots: later product, price,
 * VAT or delivery changes never alter a placed order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->char('access_token_hash', 64); // guest order lookup (?t=)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name', 120);
            $table->string('customer_phone', 20)->index(); // E.164
            $table->string('customer_email', 191)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('payment_status', 20)->default('unpaid');
            $table->string('fulfilment_status', 20)->default('unfulfilled');
            $table->string('payment_method', 20);
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal_amount');
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('vat_amount');
            $table->unsignedBigInteger('shipping_amount');
            $table->unsignedBigInteger('grand_total_amount');
            $table->foreignId('shipping_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('shipping_method_title', 120);
            $table->string('shipping_zone_name', 120)->nullable();
            $table->text('customer_note')->nullable();
            $table->text('staff_note')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('placed_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamp('purchase_tracked_at')->nullable(); // browser purchase event sent (docs/TRACKING.md §3)
            $table->timestamps();
            $table->index(['status', 'placed_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name', 191);
            $table->string('variant_label', 191)->nullable();
            $table->string('sku', 64);
            $table->json('attributes')->nullable();
            $table->unsignedBigInteger('unit_price_amount');
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedSmallInteger('vat_rate_bp');
            $table->unsignedBigInteger('vat_amount');
            $table->unsignedBigInteger('line_total_amount'); // unit × qty − discount, before VAT
            $table->json('bundle_components')->nullable();
            $table->timestamps();
        });

        Schema::create('order_addresses', function (Blueprint $table) {
            $table->foreignId('order_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('recipient_name', 120);
            $table->string('phone', 20);
            $table->string('district', 64);
            $table->string('police_station', 64)->nullable();
            $table->string('address_line', 255);
            $table->string('landmark', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('field', 20); // status|payment_status|fulfilment_status
            $table->string('from', 20)->nullable();
            $table->string('to', 20);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->char('key_hash', 64)->primary(); // sha256(scope|key)
            $table->string('scope', 32);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->longText('response_body')->nullable(); // encrypted
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        // D-4: staff-managed list of phones that may not place orders.
        Schema::create('blocked_phones', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique(); // E.164
            $table->string('reason', 255)->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_phones');
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_addresses');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
