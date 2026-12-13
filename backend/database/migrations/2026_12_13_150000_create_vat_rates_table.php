<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VAT (owner decision D-12, 2026-12-13): prices are VAT-exclusive; VAT is
 * added on top at checkout using the product's rate, or the store default.
 * Rates are basis points (1500 = 15.00%) to avoid floating point.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vat_rates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->unsignedSmallInteger('rate_bp'); // 0..10000
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            // null = use the store default rate. Replaces the unused tax_class placeholder.
            $table->foreignId('vat_rate_id')->nullable()->after('shipping_class_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vat_rate_id');
        });
        Schema::dropIfExists('vat_rates');
    }
};
