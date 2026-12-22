<?php

namespace App\Http\Controllers;

use App\Enums\SectionType;
use App\Enums\Stem;
use App\Models\Song;
use App\Services\SongBook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** 07 Practice. The player is client-side (resources/js/practice.js); this gives it the song, the stems and the lyrics. */
class PracticeController extends Controller
{
    public function show(Song $song, SongBook $book)
    {
        // Practice needs all six stems. Without them, send people to where they can ask for them.
        if ($song->tracks()->count() < count(Stem::cases())) {
            return redirect()->route('tracks.new', ['title' => $song->title]);
        }

        // The practice lyrics start as a copy of the chart, with no times (the player spreads them over the recording).
        $flat = $song->practice ?? [
            'marks' => array_map(fn ($m) => ['type' => $m['type'], 'at' => $m['at'], 't' => null], $book->toFlat($book->chart($song))['marks']),
            'lines' => array_map(fn ($l) => ['text' => $l, 't' => null], $book->toFlat($book->chart($song))['lines']),
        ];

        return view('songs.practice', [
            'song' => $song,
            'cfg' => [
                'title' => $song->title, 'url' => route('practice', $song, false), 'key' => $song->key, 'bpm' => $song->tempo_bpm, 'time' => $song->time_signature,
                'marks' => $flat['marks'], 'lines' => $flat['lines'],
                'stems' => array_map(fn (Stem $s) => [
                    'id' => $s->value, 'name' => $s->label(), 'icon' => $s->icon(), 'color' => $s->color(),
                    'url' => route('tracks.stem', [$song, $s->value]),
                ], Stem::cases()),
                'save' => Gate::allows('manage-tracks') ? route('practice.save', $song) : null,
                'csrf' => csrf_token(),
            ],
        ]);
    }

    public function save(Request $request, Song $song): JsonResponse
    {
        $data = $request->validate([
            'lines' => ['present', 'array', 'max:400'],
            'lines.*.text' => ['present', 'string', 'max:600'],
            'lines.*.t' => ['required', 'numeric', 'min:0', 'max:36000'],
            'marks' => ['present', 'array', 'max:60'],
            'marks.*.type' => ['required', Rule::enum(SectionType::class)],
            'marks.*.at' => ['required', 'integer', 'min:0', 'max:'.count($request->input('lines', []))],
            'marks.*.t' => ['nullable', 'numeric', 'min:0', 'max:36000'],
        ]);

        $song->update(['practice' => [
            'marks' => array_map(fn ($m) => ['type' => $m['type'], 'at' => (int) $m['at'], 't' => isset($m['t']) ? (float) $m['t'] : null], $data['marks']),
            'lines' => array_map(fn ($l) => ['text' => $l['text'], 't' => round((float) $l['t'], 1)], $data['lines']),
        ]]);

        return response()->json(['saved' => true]);
    }
}
