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
 * What a splitting PC talks to (Admins, signed in). The engine that does the splitting is the Tracks
 * page for Admins, or anything else that speaks this protocol: it claims a request, fetches the audio, sends back six stems, then says it is done.
 *
 *   POST claim {id?}      -> the next waiting request (or request {id}), or 204
 *   GET  {r}/audio        -> the uploaded source audio
 *   POST {r}/heartbeat    -> {progress}  (keeps the claim alive)
 *   PUT  {r}/stems/{stem} -> raw audio body, whole, or in pieces with ?at=&total= (under 1 MB each)
 *   PUT  {r}/analysis     -> {key, bpm, offset, chords:[{s,e,c}]}  (what was heard in the stems)
 *   POST {r}/complete | fail {reason} | release
 */
class SplitterController extends Controller
{
    public function __construct(private SongRequests $requests) {}

    public function claim(Request $request): JsonResponse
    {
        $req = $this->requests->claim($request->user(), $request->integer('id') ?: null);
        if (! $req) {
            return response()->json(null, 204);
        }

        return response()->json([
            'id' => $req->id, 'title' => $req->title, 'artist' => $req->artist,
            'source' => $req->source, 'link' => $req->link,
            'audio' => $req->source_path ? route('splitter.audio', $req) : null,
            'youtube' => $req->link ? route('splitter.youtube', $req) : null,
            'stems' => array_map(fn (Stem $s) => $s->value, Stem::cases()),
            // Timed lyrics are looked up for a track with no practice lyrics yet whose song (if any) has no chart; one that has either is left alone.
            'lyrics' => $req->practice === null && blank($req->songs->first()?->lyrics) ? route('practice.save', $req) : null,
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

        // In pieces: ?at=<where this piece starts>&total=<size of the whole stem>
        if ($request->query->has('total')) {
            return $this->guard(fn () => $this->requests->storeStemPiece(
                $songRequest, $request->user(), $stem, $request->getContent(),
                (int) $request->query('at', 0), (int) $request->query('total'), $request->header('Content-Type'),
            ));
        }

        return $this->guard(fn () => $this->requests->storeStem($songRequest, $request->user(), $stem, $request->getContent(true), $request->header('Content-Type')));
    }

    public function analysis(Request $request, SongRequest $songRequest): JsonResponse
    {
        $note = '/^[A-G][#b]?m?$/';
        $data = $request->validate([
            'key' => ['nullable', 'string', 'regex:'.$note],
            'bpm' => ['nullable', 'integer', 'min:30', 'max:300'],
            'offset' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'chords' => ['present', 'array', 'max:1500'],
            'chords.*.s' => ['required', 'numeric', 'min:0', 'max:36000'],
            'chords.*.e' => ['required', 'numeric', 'min:0', 'max:36000'],
            'chords.*.c' => ['required', 'string', 'regex:'.$note],
        ]);

        return $this->guard(fn () => $this->requests->storeAnalysis(
            $songRequest, $request->user(), $data['key'] ?? null, $data['bpm'] ?? null, isset($data['offset']) ? (float) $data['offset'] : null, $data['chords'],
        ));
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
