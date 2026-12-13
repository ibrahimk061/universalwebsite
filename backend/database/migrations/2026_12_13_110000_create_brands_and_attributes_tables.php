<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique(); // used in ?brand= filters, not a root URL
            $table->string('logo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('attributes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->string('display_type', 16)->default('select'); // select|swatch|text|number
            $table->boolean('is_variation')->default(false);
            $table->boolean('is_filterable')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attribute_id')->constrained()->cascadeOnDelete();
            $table->string('label', 120);
            $table->string('slug', 120);
            $table->string('swatch_hex', 7)->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['attribute_id', 'slug']);
        });

        Schema::create('attribute_sets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->timestamps();
        });

        Schema::create('attribute_set_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attribute_set_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained()->cascadeOnDelete();
            $table->boolean('show_on_card')->default(false);
            $table->boolean('show_in_specs')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['attribute_set_id', 'attribute_id']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('attribute_set_id')->nullable()->after('image_alt')
                ->constrained('attribute_sets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attribute_set_id');
        });
        Schema::dropIfExists('attribute_set_items');
        Schema::dropIfExists('attribute_sets');
        Schema::dropIfExists('attribute_values');
        Schema::dropIfExists('attributes');
        Schema::dropIfExists('brands');
    }
};
