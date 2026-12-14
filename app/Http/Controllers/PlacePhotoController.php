<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Models\Place;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The photo of a place. It lives on a private disk, so this is the only door to it, and the door asks who is looking.
 * Whoever may not see it is told that it does not exist, not that it is forbidden, so nothing is given away.
 */
class PlacePhotoController extends Controller
{
    public function __invoke(Request $request, Place $place): StreamedResponse
    {
        abort_unless($place->photo_path && Gate::forUser($request->user())->allows('viewPhoto', $place), 404);

        $disk = Storage::disk(config('places.photos.disk'));

        abort_unless($disk->exists($place->photo_path), 404);

        return $disk->response($place->photo_path, null, [
            // What was kept is always WebP, and the browser is told so and not left to guess from the bytes.
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            // The address changes with the photo, so everybody's browser may keep the one of an approved place. The others
            // are only for the person who is looking, and are not kept.
            'Cache-Control' => $place->status === PlaceStatus::Approved ? 'public, max-age=3600' : 'private, no-store',
        ]);
    }
}
