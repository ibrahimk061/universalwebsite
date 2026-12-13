<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery zones and charges (owner decision D-5: same model as the owner's
 * FlowTech store). Amounts are paisa. Charges are only ever computed on the
 * server (ShippingCalculator).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            // Covers every district/police station not listed in another zone.
            $table->boolean('is_catch_all')->default(false);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('shipping_zone_regions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_zone_id')->constrained()->cascadeOnDelete();
            $table->string('district', 64);
            // '' = the whole district. Not NULL, so the unique index holds on MySQL.
            $table->string('police_station', 64)->default('');
            $table->timestamps();
            // One district/police station belongs to one zone only.
            $table->unique(['district', 'police_station']);
        });

        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_zone_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16); // flat_rate|free_shipping|local_pickup
            $table->string('title', 120);
            $table->string('calculation', 8)->default('order'); // order|class (flat_rate only)
            $table->unsignedInteger('cost')->default(0); // paisa, per order
            $table->unsignedInteger('no_class_cost')->default(0); // paisa, class calculation only
            $table->unsignedInteger('min_order_amount')->nullable(); // paisa, free_shipping only
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->index(['shipping_zone_id', 'is_active', 'sort_order']);
        });

        Schema::create('shipping_method_class_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_method_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipping_class_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('cost'); // paisa
            $table->timestamps();
            $table->unique(['shipping_method_id', 'shipping_class_id'], 'shipping_class_costs_method_class_unique');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('shipping_class_id')->nullable()->after('attribute_set_id')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipping_class_id');
        });
        Schema::dropIfExists('shipping_method_class_costs');
        Schema::dropIfExists('shipping_methods');
        Schema::dropIfExists('shipping_zone_regions');
        Schema::dropIfExists('shipping_zones');
        Schema::dropIfExists('shipping_classes');
    }
};
