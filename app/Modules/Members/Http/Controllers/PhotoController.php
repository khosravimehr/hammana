<?php

namespace App\Modules\Members\Http\Controllers;

use App\Modules\Members\Models\ProfilePhoto;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Authorized image endpoint; storage paths are never exposed. */
class PhotoController
{
    public function __invoke(ProfilePhoto $photo, string $variant = 'full'): StreamedResponse
    {
        // 404 (not 403) for unauthorized viewers: do not confirm the photo exists.
        abort_unless(Gate::allows('view', $photo), 404);

        $path = $variant === 'thumb' ? $photo->thumb_path : $photo->path;
        $disk = Storage::disk($photo->disk);
        abort_if($path === null || ! $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
    }
}
