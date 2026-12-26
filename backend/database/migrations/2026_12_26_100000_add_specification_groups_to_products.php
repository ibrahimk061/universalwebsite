<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product specifications in sections (FlowTech style): [{ title, rows: [{ name, value }] }].
 * Written by staff; shown in the product page's Specifications tab.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('specification_groups')->nullable()->after('key_features');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('specification_groups');
        });
    }
};
