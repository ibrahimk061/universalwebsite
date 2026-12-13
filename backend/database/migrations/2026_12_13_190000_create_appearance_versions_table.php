<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Appearance (docs/THEME_SYSTEM.md §2.2). One "draft" row is edited in
 * admin; Publish copies it into a new "published" row. The newest
 * published row is live; older ones are kept for rollback. A "backup" row
 * keeps the layout replaced when a theme preset is applied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appearance_versions', function (Blueprint $table) {
            $table->id();
            $table->string('status', 12); // draft|published|backup
            $table->string('theme', 40);
            $table->json('data');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appearance_versions');
    }
};
