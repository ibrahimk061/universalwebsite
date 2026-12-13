<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One namespace for root-level URLs: products, pages, top-level categories.
        Schema::create('slugs', function (Blueprint $table) {
            $table->string('slug', 191)->primary();
            $table->string('sluggable_type', 64);
            $table->unsignedBigInteger('sluggable_id');
            $table->timestamps();

            $table->unique(['sluggable_type', 'sluggable_id']);
        });

        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            // Paths are stored without leading/trailing slashes, e.g. "baby/clothing".
            $table->string('from_path', 191)->unique();
            $table->string('to_path', 191);
            $table->unsignedSmallInteger('status_code')->default(301);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamps();

            $table->index('to_path');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('redirects');
        Schema::dropIfExists('slugs');
    }
};
