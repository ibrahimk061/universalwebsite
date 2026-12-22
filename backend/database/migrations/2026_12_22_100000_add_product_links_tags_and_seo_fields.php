<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product page parity with the FlowTech reference: linked products
 * (up-sells, cross-sells, related, frequently bought together), product
 * tags, and extra SEO fields (focus keyphrase, synonyms, meta keywords,
 * canonical override) on the shared seo_metadata table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('linked_product_id')->constrained('products')->cascadeOnDelete();
            $table->string('type', 16); // upsell | cross_sell | related | fbt
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'type', 'linked_product_id']);
            $table->index(['product_id', 'type', 'sort_order']);
        });

        Schema::create('product_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64);
            $table->string('slug', 80)->unique();
            $table->timestamps();
        });

        Schema::create('product_product_tag', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_tag_id')->constrained('product_tags')->cascadeOnDelete();
            $table->primary(['product_id', 'product_tag_id']);
            $table->index('product_tag_id');
        });

        Schema::table('seo_metadata', function (Blueprint $table) {
            $table->string('focus_keyphrase', 191)->nullable()->after('meta_description');
            $table->json('keyphrase_synonyms')->nullable()->after('focus_keyphrase');
            $table->json('meta_keywords')->nullable()->after('keyphrase_synonyms');
            $table->string('canonical_url', 500)->nullable()->after('robots');
        });
    }

    public function down(): void
    {
        Schema::table('seo_metadata', function (Blueprint $table) {
            $table->dropColumn(['focus_keyphrase', 'keyphrase_synonyms', 'meta_keywords', 'canonical_url']);
        });
        Schema::dropIfExists('product_product_tag');
        Schema::dropIfExists('product_tags');
        Schema::dropIfExists('product_links');
    }
};
