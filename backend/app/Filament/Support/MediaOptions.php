<?php

namespace App\Filament\Support;

use App\Domain\Media\Models\Media;
use App\Domain\Media\Models\MediaFolder;

final class MediaOptions
{
    public const NO_FOLDER = 'none';

    /** @return array<int|string, string> folder id => "Products / Baby" */
    public static function folders(bool $withNone = false): array
    {
        $folders = MediaFolder::query()->orderBy('path')->pluck('path', 'id')->all();

        return $withNone ? [self::NO_FOLDER => '(No folder)'] + $folders : $folders;
    }

    /**
     * Media items as HTML labels with a thumbnail, for a Select with allowHtml().
     *
     * @return array<int, string>
     */
    public static function images(int|string|null $folder, int $limit = 200): array
    {
        return Media::query()
            ->when($folder === self::NO_FOLDER, fn ($q) => $q->whereNull('folder_id'))
            ->when(is_numeric($folder), fn ($q) => $q->where('folder_id', (int) $folder))
            ->latest('id')
            ->limit($limit)
            ->get()
            ->mapWithKeys(fn (Media $m) => [$m->id => self::label($m)])
            ->all();
    }

    public static function label(Media $media): string
    {
        return '<span style="display:flex;align-items:center;gap:.5rem">'
            .'<img src="'.e($media->url()).'" alt="" style="width:40px;height:40px;object-fit:cover;border-radius:4px">'
            .'<span>'.e($media->original_name).'</span></span>';
    }
}
