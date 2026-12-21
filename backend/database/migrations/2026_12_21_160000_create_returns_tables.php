<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Returns and refunds (D-9): 7 days after delivery, customer asks with a
 * reason and photos, staff approve or reject; products can be marked not
 * returnable; COD refunds are paid by bKash / Nagad / bank and recorded
 * by staff with a reference. Money in paisa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_returnable')->default(true)->after('is_featured');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('delivered_at')->nullable()->after('confirmed_at');
        });
        // Orders already delivered: take the time from their status history.
        DB::table('orders')->where('status', 'delivered')->orderBy('id')->each(function ($order) {
            $at = DB::table('order_status_histories')->where('order_id', $order->id)
                ->where('field', 'status')->where('to', 'delivered')->max('created_at');
            DB::table('orders')->where('id', $order->id)->update(['delivered_at' => $at]);
        });

        Schema::create('return_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('requested'); // requested | approved | rejected | refunded
            $table->string('reason', 20);
            $table->text('details')->nullable();
            $table->unsignedBigInteger('items_amount'); // what the customer paid for the returned items (after discount, with VAT)
            $table->boolean('delivery_refundable')->default(false); // wrong or damaged item
            $table->text('staff_note')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('refund_amount')->nullable();
            $table->string('refund_method', 10)->nullable(); // bkash | nagad | bank | cash
            $table->string('refund_reference', 100)->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('return_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('amount'); // paid for this quantity
            $table->unique(['return_request_id', 'order_item_id']);
        });

        Schema::create('return_request_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_request_id')->constrained()->cascadeOnDelete();
            $table->string('path'); // private disk, never public
            $table->string('mime', 30);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_request_photos');
        Schema::dropIfExists('return_request_items');
        Schema::dropIfExists('return_requests');
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('delivered_at'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('is_returnable'));
    }
};
