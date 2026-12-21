<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Category images and brand logos used to be uploaded straight into the
 * form. They are now picked from the media library, so register the files
 * already on disk as media items (files are not moved, copied or deleted).
 */
return new class extends Migration
{
    public function up(): void
    {
        $disk = Storage::disk('public');
        $paths = DB::table('categories')->whereNotNull('image_path')->pluck('image_path')
            ->merge(DB::table('brands')->whereNotNull('logo_path')->pluck('logo_path'))
            ->filter(fn ($p) => is_string($p) && $p !== '')
            ->unique();

        foreach ($paths as $path) {
            if (DB::table('media')->where('path', $path)->exists() || ! $disk->exists($path)) {
                continue;
            }
            $mime = (string) $disk->mimeType($path);
            $size = @getimagesizefromstring((string) $disk->get($path));
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $size === false) {
                continue;
            }
            DB::table('media')->insert([
                'disk' => 'public',
                'path' => $path,
                'original_name' => mb_substr(basename($path), 0, 191),
                'mime_type' => $mime,
                'size_bytes' => (int) $disk->size($path),
                'width' => $size[0],
                'height' => $size[1],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Imported rows are ordinary media items now; keep them.
    }
};
