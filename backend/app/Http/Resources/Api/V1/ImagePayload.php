<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Support\Facades\Storage;

final class ImagePayload
{
    /**
     * @return array{url: string, alt: string}|null
     */
    public static function from(?string $path, string $alt): ?array
    {
        if ($path === null || $path === '') {
            return null;
        }

        return ['url' => Storage::disk('public')->url($path), 'alt' => $alt];
    }
}
