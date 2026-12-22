<?php

namespace App\Http\Controllers;

use App\Enums\Stem;
use App\Models\SongRequest;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Streams one stem to a signed-in person. Stems are private files; there is no public URL for them. */
class StemController extends Controller
{
    public function show(SongRequest $songRequest, string $stem): BinaryFileResponse
    {
        $stem = Stem::tryFrom($stem) ?? abort(404);
        // Only a finished set is reachable: stems arrive one by one while a song is being split.
        abort_unless($songRequest->tracks()->count() === count(Stem::cases()), 404);
        $track = $songRequest->tracks()->where('stem', $stem->value)->firstOrFail();
        $disk = Storage::disk('local');
        abort_unless($disk->exists($track->path), 404);

        // BinaryFileResponse answers Range requests, so a phone can seek without downloading the whole file.
        return response()->file($disk->path($track->path), [
            'Content-Type' => $track->mime ?: 'audio/mpeg',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
