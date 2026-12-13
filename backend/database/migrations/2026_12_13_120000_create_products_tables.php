<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16); // simple|variable|bundle
            $table->string('name', 191);
            $table->string('slug', 120)->unique(); // also claimed in `slugs` (root URL)
            $table->string('product_code', 64)->unique();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('primary_category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->foreignId('attribute_set_id')->nullable()->constrained('attribute_sets')->nullOnDelete();
            $table->string('short_description', 500)->nullable();
            $table->text('intro_html')->nullable();
            $table->mediumText('description_html')->nullable();
            $table->mediumText('bottom_content_html')->nullable();
            $table->json('key_features')->nullable();
            $table->text('care_instructions')->nullable();
            $table->string('age_guidance', 191)->nullable();
            $table->string('status', 16)->default('draft'); // draft|active|archived
            $table->boolean('is_featured')->default(false);
            $table->string('tax_class', 32)->nullable(); // PENDING D-12
            $table->unsignedInteger('weight_grams')->nullable();
            $table->unsignedInteger('length_mm')->nullable();
            $table->unsignedInteger('width_mm')->nullable();
            $table->unsignedInteger('height_mm')->nullable();
            // Paisa. Denormalised from active variants' current price for listing and sort.
            $table->unsignedBigInteger('min_price')->nullable();
            $table->unsignedBigInteger('max_price')->nullable();
            $table->timestamps();

            $table->index(['status', 'is_featured']);
            $table->index(['status', 'min_price']);
        });

        Schema::create('category_product', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'product_id']);
            $table->index('product_id');
        });

        Schema::create('product_attributes', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained()->restrictOnDelete();
            $table->boolean('is_variation')->default(false);
            $table->integer('sort_order')->default(0);
            $table->primary(['product_id', 'attribute_id']);
        });

        // Values of descriptive attributes, e.g. Material: Cotton.
        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attribute_value_id')->constrained()->restrictOnDelete();
            $table->primary(['product_id', 'attribute_value_id']);
            $table->index('attribute_value_id');
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 64)->unique();
            $table->string('barcode', 64)->nullable();
            $table->unsignedBigInteger('regular_price'); // paisa
            $table->unsignedBigInteger('sale_price')->nullable(); // paisa, < regular_price
            $table->unsignedBigInteger('cost_price')->nullable(); // paisa, admin only
            $table->string('stock_status', 16)->default('in_stock'); // manual (D-1/D-2)
            $table->unsignedInteger('weight_grams')->nullable();
            $table->boolean('is_active')->default(true);
            $table->char('combination_hash', 64);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'combination_hash']);
            $table->index(['product_id', 'is_active']);
        });

        Schema::create('variant_attribute_values', function (Blueprint $table) {
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('attribute_value_id')->constrained()->restrictOnDelete();
            $table->primary(['variant_id', 'attribute_value_id']);
            $table->index('attribute_value_id');
        });

        Schema::create('bundle_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bundle_product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('component_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['bundle_product_id', 'component_variant_id']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE product_variants ADD CONSTRAINT chk_variant_sale_below_regular CHECK (sale_price IS NULL OR sale_price < regular_price)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bundle_items');
        Schema::dropIfExists('variant_attribute_values');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_attribute_values');
        Schema::dropIfExists('product_attributes');
        Schema::dropIfExists('category_product');
        Schema::dropIfExists('products');
    }
};
