<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 120);
            $table->unsignedTinyInteger('depth'); // 1..3 (owner decision: max 3 levels)
            $table->string('path', 191)->unique(); // e.g. baby/clothing/rompers
            $table->text('intro_html')->nullable();
            $table->mediumText('bottom_content_html')->nullable();
            $table->boolean('show_price_table')->default(false);
            $table->string('image_path')->nullable();
            $table->string('image_alt', 191)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['parent_id', 'slug']);
            $table->index(['parent_id', 'is_active', 'sort_order']);
        });

        Schema::create('seo_metadata', function (Blueprint $table) {
            $table->id();
            $table->morphs('seoable');
            $table->string('meta_title', 191)->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->string('robots', 64)->nullable(); // null = default for the page type
            $table->string('og_title', 191)->nullable();
            $table->string('og_description', 320)->nullable();
            $table->string('og_image_path')->nullable();
            $table->timestamps();

            $table->unique(['seoable_type', 'seoable_id']);
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->morphs('faqable');
            $table->string('question', 255);
            $table->text('answer_html');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['faqable_type', 'faqable_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('seo_metadata');
        Schema::dropIfExists('categories');
    }
};
