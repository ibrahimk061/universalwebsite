<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online payments (bKash, Nagad) and cash collections (owner, 2027-01-02):
 * the customer pays everything on delivery, the delivery charge in advance
 * (courier collects the rest), or the full amount online.
 * Additive only: existing orders read as plan "cod" with nothing paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_plan', 10)->default('cod')->after('payment_method'); // cod|advance|full
            $table->unsignedBigInteger('paid_amount')->default(0)->after('grand_total_amount'); // paisa
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20); // bkash|nagad|cash
            $table->string('purpose', 20); // advance|full|collection
            $table->unsignedBigInteger('amount'); // paisa
            $table->char('currency', 3);
            $table->string('status', 20)->default('initiated'); // initiated|pending|paid|failed|cancelled
            $table->string('gateway_payment_id', 100)->nullable();
            $table->string('gateway_trx_id', 100)->nullable();
            $table->string('payer_account', 30)->nullable(); // masked, as the gateway reports it
            $table->text('return_url')->nullable(); // encrypted: holds the guest order token
            $table->string('failure_reason', 255)->nullable();
            $table->json('gateway_response')->nullable(); // last verification answer, no secrets
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'gateway_payment_id']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['payment_plan', 'paid_amount']);
        });
    }
};
