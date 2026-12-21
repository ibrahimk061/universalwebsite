<?php

namespace App\Domain\Media\Services;

use App\Domain\Media\Exceptions\MediaRuleViolation;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Models\MediaFolder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Media library: folders and uploaded images. Files live on the public disk
 * under media/YYYY/MM/; folders are logical and can be renamed or reorganised
 * without breaking image URLs.
 */
final class MediaService
{
    public const DISK = 'public';

    public const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    public const MAX_KB = 4096;

    public function createFolder(string $name, ?int $parentId): MediaFolder
    {
        $name = trim(strip_tags($name));
        if ($name === '' || mb_strlen($name) > 120 || str_contains($name, '/')) {
            throw new MediaRuleViolation('Folder names need 1–120 characters and no "/".');
        }

        return DB::transaction(function () use ($name, $parentId) {
            $parent = $parentId === null ? null : MediaFolder::query()->findOrFail($parentId);
            if ($parent !== null && $parent->depth() >= MediaFolder::MAX_DEPTH) {
                throw new MediaRuleViolation('Folders can be at most '.MediaFolder::MAX_DEPTH.' levels deep.');
            }
            if (MediaFolder::query()->where('parent_id', $parentId)->where('name', $name)->exists()) {
                throw new MediaRuleViolation("A folder called \"{$name}\" already exists here.");
            }

            $folder = new MediaFolder(['name' => $name, 'parent_id' => $parentId]);
            $folder->path = $parent === null ? $name : $parent->path.' / '.$name;
            $folder->save();

            return $folder;
        });
    }

    public function renameFolder(MediaFolder $folder, string $name): MediaFolder
    {
        $name = trim(strip_tags($name));
        if ($name === '' || mb_strlen($name) > 120 || str_contains($name, '/')) {
            throw new MediaRuleViolation('Folder names need 1–120 characters and no "/".');
        }

        return DB::transaction(function () use ($folder, $name) {
            if (MediaFolder::query()->where('parent_id', $folder->parent_id)->where('name', $name)->whereKeyNot($folder->id)->exists()) {
                throw new MediaRuleViolation("A folder called \"{$name}\" already exists here.");
            }
            $folder->name = $name;
            $this->rebuildPath($folder);

            return $folder;
        });
    }

    public function deleteFolder(MediaFolder $folder): void
    {
        if ($folder->children()->exists() || $folder->media()->exists()) {
            throw new MediaRuleViolation('Only empty folders can be deleted. Move or delete what is inside first.');
        }
        $folder->delete();
    }

    /**
     * Register a file that Filament already stored on the media disk.
     */
    public function registerUpload(string $storedPath, string $originalName, ?int $folderId, ?string $altText, ?User $uploader): Media
    {
        $disk = Storage::disk(self::DISK);
        if (! $disk->exists($storedPath)) {
            throw new MediaRuleViolation('The uploaded file was not found.');
        }

        $mime = (string) $disk->mimeType($storedPath);
        if (! in_array($mime, self::ALLOWED_MIME, true)) {
            $disk->delete($storedPath);
            throw new MediaRuleViolation('Only JPG, PNG and WebP images are allowed.');
        }

        $size = @getimagesizefromstring((string) $disk->get($storedPath));
        if ($size === false) {
            $disk->delete($storedPath);
            throw new MediaRuleViolation('The file is not a readable image.');
        }

        $alt = $altText === null ? '' : trim(strip_tags($altText));
        $media = new Media(['folder_id' => $folderId, 'alt_text' => $alt === '' ? null : $alt]);
        $media->disk = self::DISK;
        $media->path = $storedPath;
        $media->original_name = mb_substr(basename($originalName), 0, 191);
        $media->mime_type = $mime;
        $media->size_bytes = (int) $disk->size($storedPath);
        $media->width = $size[0];
        $media->height = $size[1];
        $media->uploaded_by = $uploader?->id;
        $media->save();

        return $media;
    }

    public function delete(Media $media): void
    {
        if (DB::table('product_images')->where('media_id', $media->id)->exists()) {
            throw new MediaRuleViolation('This image is used by a product. Remove it from the product first.');
        }
        if (DB::table('categories')->where('image_path', $media->path)->exists()) {
            throw new MediaRuleViolation('This image is used by a category. Choose another category image first.');
        }
        if (DB::table('brands')->where('logo_path', $media->path)->exists()) {
            throw new MediaRuleViolation('This image is used as a brand logo. Choose another logo first.');
        }

        DB::transaction(function () use ($media) {
            $media->delete();
            DB::afterCommit(fn () => Storage::disk($media->disk)->delete($media->path));
        });
    }

    private function rebuildPath(MediaFolder $folder): void
    {
        $parent = $folder->parent;
        $folder->path = $parent === null ? $folder->name : $parent->path.' / '.$folder->name;
        $folder->save();
        foreach ($folder->children()->get() as $child) {
            $this->rebuildPath($child);
        }
    }
}
