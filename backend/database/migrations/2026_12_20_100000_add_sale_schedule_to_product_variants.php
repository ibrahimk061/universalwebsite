<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scheduled sales (owner decision 2026-12-20): the sale price applies only
 * between these times (UTC); either may be empty (no start = already on,
 * no end = until staff remove it). Existing sale prices keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->timestamp('sale_starts_at')->nullable()->after('sale_price');
            $table->timestamp('sale_ends_at')->nullable()->after('sale_starts_at');
            $table->index('sale_ends_at');
            $table->index('sale_starts_at');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropIndex(['sale_ends_at']);
            $table->dropIndex(['sale_starts_at']);
            $table->dropColumn(['sale_starts_at', 'sale_ends_at']);
        });
    }
};
