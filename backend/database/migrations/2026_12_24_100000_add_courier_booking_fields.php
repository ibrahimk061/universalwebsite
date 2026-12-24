<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Courier API booking (D-5, FlowTech model): consignment id and the
 * courier's own status on the shipment, and every status update the
 * courier sends (webhook or refresh) as an event row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('consignment_id', 64)->nullable()->after('tracking_number');
            $table->string('courier_status', 40)->nullable()->after('status');
            $table->timestamp('courier_status_at')->nullable()->after('courier_status');
            $table->unsignedBigInteger('courier_charge_amount')->nullable()->after('cod_collected_amount'); // paisa, as reported by the courier
            $table->index(['courier', 'consignment_id']);
        });

        Schema::create('courier_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('courier', 40);
            $table->string('source', 10); // webhook | refresh | booking
            $table->string('consignment_id', 64)->nullable();
            $table->string('invoice', 40)->nullable();
            $table->string('notification_type', 40)->nullable();
            $table->string('status', 40)->nullable();
            $table->string('message', 500)->nullable();
            $table->unsignedBigInteger('cod_amount')->nullable(); // paisa
            $table->unsignedBigInteger('delivery_charge')->nullable(); // paisa
            $table->string('fingerprint', 64)->unique(); // replay / duplicate guard
            $table->timestamp('event_at')->nullable();
            $table->timestamps();
            $table->index(['courier', 'consignment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_events');
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['courier', 'consignment_id']);
            $table->dropColumn(['consignment_id', 'courier_status', 'courier_status_at', 'courier_charge_amount']);
        });
    }
};
