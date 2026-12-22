<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seo_metadata', function (Blueprint $table) {
            // Editor-only flag: "cornerstone" pages get a stricter text-length check (FlowTech SEO suite).
            $table->boolean('cornerstone')->default(false)->after('canonical_url');
        });
    }

    public function down(): void
    {
        Schema::table('seo_metadata', function (Blueprint $table) {
            $table->dropColumn('cornerstone');
        });
    }
};
