<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product page tabs (owner request 2026-12-21): optional per-product
 * "Shipping & Return" and "Warranty & After Sales Support" text. Empty means
 * the store-wide page chosen in Business settings is shown instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->text('shipping_return_html')->nullable()->after('care_instructions');
            $table->text('warranty_html')->nullable()->after('shipping_return_html');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['shipping_return_html', 'warranty_html']);
        });
    }
};
