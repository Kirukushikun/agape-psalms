<?php

namespace App\Http\Controllers;

use App\Enums\SectionType;
use App\Enums\Stem;
use App\Models\SongRequest;
use App\Services\SongBook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** 07 Practice. The player is client-side (resources/js/practice.js); this gives it the song, the stems and the lyrics. */
class PracticeController extends Controller
{
    public function show(SongRequest $songRequest, SongBook $book)
    {
        // Practice needs all six stems. Without them, send people to the queue.
        if ($songRequest->tracks()->count() < count(Stem::cases())) {
            return redirect()->route('tracks');
        }

        // The practice lyrics are the track's own. They start as a copy of the song's chart if a song is linked
        // (no times: the player spreads them over the recording), otherwise empty.
        $songs = $songRequest->songs;
        $song = $songs->first();
        $chart = $song ? $book->toFlat($book->chart($song)) : ['marks' => [], 'lines' => []];
        $flat = $songRequest->practice ?? [
            'marks' => array_map(fn ($m) => ['type' => $m['type'], 'at' => $m['at'], 't' => null], $chart['marks']),
            'lines' => array_map(fn ($l) => ['text' => $l, 't' => null], $chart['lines']),
        ];

        return view('songs.practice', [
            'song' => $song, 'songs' => $songs, 'track' => $songRequest,
            'cfg' => [
                'title' => $songRequest->title, 'url' => route('practice', $songRequest, false), 'key' => $songRequest->detected_key ?? $song?->key ?? 'G', 'bpm' => $songRequest->tempo_bpm ?? $song?->tempo_bpm, 'time' => $song?->time_signature,
                'beatOffset' => $songRequest->beat_offset ?? 0, 'chords' => $songRequest->chords ?? [],
                'marks' => $flat['marks'], 'lines' => $flat['lines'], 'saved' => $songRequest->practice !== null,
                'stems' => array_map(fn (Stem $s) => [
                    'id' => $s->value, 'name' => $s->label(), 'icon' => $s->icon(), 'color' => $s->color(),
                    'url' => route('tracks.stem', [$songRequest, $s->value]),
                ], Stem::cases()),
                'save' => Gate::allows('manage-tracks') ? route('practice.save', $songRequest) : null,
                'csrf' => csrf_token(),
            ],
        ]);
    }

    public function save(Request $request, SongRequest $songRequest): JsonResponse
    {
        $data = $request->validate([
            'lines' => ['present', 'array', 'max:400'],
            'lines.*.text' => ['present', 'string', 'max:600'],
            'lines.*.t' => ['present', 'nullable', 'numeric', 'min:0', 'max:36000'],
            'marks' => ['present', 'array', 'max:60'],
            'marks.*.type' => ['required', Rule::enum(SectionType::class)],
            'marks.*.at' => ['required', 'integer', 'min:0', 'max:'.count($request->input('lines', []))],
            'marks.*.t' => ['nullable', 'numeric', 'min:0', 'max:36000'],
        ]);

        $songRequest->update(['practice' => [
            'marks' => array_map(fn ($m) => ['type' => $m['type'], 'at' => (int) $m['at'], 't' => isset($m['t']) ? (float) $m['t'] : null], $data['marks']),
            'lines' => array_map(fn ($l) => ['text' => $l['text'], 't' => isset($l['t']) ? round((float) $l['t'], 1) : null], $data['lines']),
        ]]);

        return response()->json(['saved' => true]);
    }
}
