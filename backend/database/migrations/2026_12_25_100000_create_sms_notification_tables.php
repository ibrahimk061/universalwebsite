<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SMS order notifications: staff-editable message per order event, and one
 * row per order + event so a message is never sent twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event', 40)->unique();
            $table->boolean('is_enabled')->default(true);
            $table->string('body', 480);
            $table->timestamps();
        });

        Schema::create('order_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->string('channel', 10)->default('sms');
            $table->string('provider', 40)->nullable();
            $table->string('status', 10); // sending | sent | failed
            $table->string('error', 300)->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'event', 'channel']);
        });

        // Defaults staff can edit in Integrations → SMS messages. Nothing is
        // sent until an SMS provider is added and switched on.
        $now = now();
        DB::table('sms_templates')->insert([
            ['event' => 'order_received', 'body' => '{store}: We received your order {order} ({total}). We will call you to confirm it. Thank you!', 'is_enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['event' => 'order_confirmed', 'body' => '{store}: Your order {order} is confirmed. We will let you know when it ships.', 'is_enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['event' => 'order_shipped', 'body' => '{store}: Your order {order} has shipped with {courier}. Tracking: {tracking}. Amount to pay: {cod}.', 'is_enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['event' => 'order_delivered', 'body' => '{store}: Your order {order} was delivered. Thank you for shopping with us!', 'is_enabled' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('order_notifications');
        Schema::dropIfExists('sms_templates');
    }
};
