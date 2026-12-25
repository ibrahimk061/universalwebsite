<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Blog articles at /blog/{slug}/. Text is written by the store, never generated.
     * A published post with a future published_at stays hidden until that time.
     */
    public function up(): void
    {
        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->string('title', 191);
            $table->string('slug', 120)->unique();
            $table->string('excerpt', 500)->nullable();
            $table->longText('body_html')->nullable();
            $table->string('image_path')->nullable();
            $table->string('image_alt', 191)->nullable();
            $table->string('author_name', 120)->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_posts');
    }
};
