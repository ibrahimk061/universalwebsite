<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Server-side tracking (P1-11b, docs/TRACKING.md §3): browser ids kept only
 * for shoppers who accepted cookies, and guards so each server event is sent once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->json('tracking_ids')->nullable()->after('purchase_tracked_at');
            $table->timestamp('capi_purchase_sent_at')->nullable()->after('tracking_ids');
            $table->timestamp('refund_tracked_at')->nullable()->after('capi_purchase_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['tracking_ids', 'capi_purchase_sent_at', 'refund_tracked_at']);
        });
    }
};
