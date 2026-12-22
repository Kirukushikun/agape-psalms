<?php

namespace App\Http\Controllers;

use App\Enums\Stem;
use App\Models\SongRequest;
use App\Services\SongRequests;
use App\Services\YouTubeAudio;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * What a splitting PC talks to (Editors and Admins, signed in). The engine that does the splitting is
 * outside this app: it claims a request, fetches the audio, sends back six stems, then says it is done.
 *
 *   POST claim            -> the next waiting request, or 204
 *   GET  {r}/audio        -> the uploaded source audio
 *   POST {r}/heartbeat    -> {progress}  (keeps the claim alive)
 *   PUT  {r}/stems/{stem} -> raw audio body
 *   POST {r}/complete | fail {reason} | release
 */
class SplitterController extends Controller
{
    public function __construct(private SongRequests $requests) {}

    /** The splitting page. Isolated, so the browser allows several processor cores for the model. */
    public function page()
    {
        return response()->view('tracks.splitter')->withHeaders([
            'Cross-Origin-Opener-Policy' => 'same-origin', 'Cross-Origin-Embedder-Policy' => 'credentialless',
        ]);
    }

    public function claim(Request $request): JsonResponse
    {
        $req = $this->requests->claim($request->user());
        if (! $req) {
            return response()->json(null, 204);
        }

        return response()->json([
            'id' => $req->id, 'title' => $req->song->title, 'artist' => $req->song->artist,
            'source' => $req->source, 'link' => $req->link,
            'audio' => $req->source_path ? route('splitter.audio', $req) : null,
            'youtube' => $req->link ? route('splitter.youtube', $req) : null,
            'stems' => array_map(fn (Stem $s) => $s->value, Stem::cases()),
        ]);
    }

    public function audio(Request $request, SongRequest $songRequest): BinaryFileResponse
    {
        abort_unless($songRequest->claimed_by === $request->user()->id && $songRequest->source_path, 404);

        return response()->file(Storage::disk(SongRequests::DISK)->path($songRequest->source_path));
    }

    /** A requested YouTube link's audio, fetched by yt-dlp and streamed to the claiming PC, then deleted. */
    public function youtube(Request $request, SongRequest $songRequest, YouTubeAudio $youtube)
    {
        abort_unless($songRequest->claimed_by === $request->user()->id && $songRequest->link, 404);
        try {
            $got = $youtube->fetch($songRequest->link);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->stream(function () use ($got) {
            ignore_user_abort(true);   // stopping the split drops the connection; still delete the file
            try {
                readfile($got['path']);
            } finally {
                File::deleteDirectory($got['dir']);
            }
        }, 200, [
            'Content-Type' => str_ends_with($got['path'], '.webm') ? 'audio/webm' : 'audio/mp4',
            'Content-Length' => (string) filesize($got['path']),
            'X-Title' => rawurlencode($got['title']), 'X-Artist' => rawurlencode($got['artist']),
            'Cache-Control' => 'no-store',
        ]);
    }

    public function heartbeat(Request $request, SongRequest $songRequest): JsonResponse
    {
        return $this->guard(fn () => $this->requests->heartbeat($songRequest, $request->user(), (int) $request->input('progress', 0)));
    }

    public function stem(Request $request, SongRequest $songRequest, string $stem): JsonResponse
    {
        $stem = Stem::tryFrom($stem) ?? abort(404);

        return $this->guard(fn () => $this->requests->storeStem($songRequest, $request->user(), $stem, $request->getContent(true), $request->header('Content-Type')));
    }

    public function complete(Request $request, SongRequest $songRequest): JsonResponse
    {
        return $this->guard(fn () => $this->requests->complete($songRequest, $request->user()));
    }

    public function fail(Request $request, SongRequest $songRequest): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:240']]);

        return $this->guard(fn () => $this->requests->fail($songRequest, $request->user(), $data['reason']));
    }

    public function release(Request $request, SongRequest $songRequest): JsonResponse
    {
        return $this->guard(fn () => $this->requests->release($songRequest, $request->user()));
    }

    private function guard(callable $do): JsonResponse
    {
        try {
            $do();
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }
}
