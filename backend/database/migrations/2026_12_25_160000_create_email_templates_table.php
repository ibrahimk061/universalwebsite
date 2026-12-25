<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Order emails: staff-editable subject and text per order event. Sends are
 * recorded in order_notifications (channel "email"), so each goes out once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event', 40)->unique();
            $table->boolean('is_enabled')->default(true);
            $table->string('subject', 191);
            $table->text('body');
            $table->timestamps();
        });

        // Defaults staff can edit in Integrations → Email messages. Nothing is
        // sent until an email provider is added and switched on.
        $now = now();
        $rows = [
            ['order_received', 'We received your order {order}', "Hi {name},\n\nThank you for your order. We will call you soon to confirm it.\n\nYour order details are below."],
            ['order_confirmed', 'Your order {order} is confirmed', "Hi {name},\n\nYour order is confirmed. We will let you know when it ships."],
            ['order_shipped', 'Your order {order} has shipped', "Hi {name},\n\nYour order has shipped with {courier}. Tracking number: {tracking}.\nAmount to pay on delivery: {cod}."],
            ['order_delivered', 'Your order {order} was delivered', "Hi {name},\n\nYour order was delivered. Thank you for shopping with {store}!"],
            ['staff_new_order', 'New order {order} ({total})', 'A new order was placed on {store}. Open it in the admin to confirm it.'],
        ];
        DB::table('email_templates')->insert(array_map(fn (array $r) => [
            'event' => $r[0], 'subject' => $r[1], 'body' => $r[2], 'is_enabled' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $rows));
    }

    public function down(): void
    {
        Schema::dropIfExists('email_templates');
    }
};
