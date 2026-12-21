<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Returns\Models\ReturnRequest;
use App\Domain\Returns\Models\ReturnRequestPhoto;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Customer return photos live on the private disk; staff with orders.view can see them here. */
class ReturnPhotoController extends Controller
{
    public function __invoke(ReturnRequestPhoto $photo): StreamedResponse
    {
        $return = ReturnRequest::query()->findOrFail($photo->return_request_id);
        Gate::authorize('view', $return);
        $mime = in_array($photo->mime, ['image/jpeg', 'image/png', 'image/webp'], true) ? $photo->mime : 'application/octet-stream';

        return Storage::disk(ReturnRequestPhoto::DISK)->response($photo->path, null, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
