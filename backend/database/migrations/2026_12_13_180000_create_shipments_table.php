<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hand-over of an order to a courier (P1-7). Courier API bookings
 * (Steadfast, Pathao, Carrybee, D-5) will fill the same row later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('courier', 40); // provider key, or "custom"
            $table->string('tracking_number', 100)->nullable();
            $table->string('status', 20)->default('shipped'); // shipped|delivered|returned
            $table->unsignedBigInteger('cod_collected_amount')->nullable(); // paisa
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['courier', 'tracking_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
