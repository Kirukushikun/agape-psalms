<?php

namespace App\Http\Controllers;

use App\Enums\SectionType;
use App\Models\Song;
use App\Services\SongBook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** 03 Chart editor. The editing itself is client-side (resources/js/chord-editor.js); this loads and saves the chart. */
class SongEditorController extends Controller
{
    public function edit(Song $song, SongBook $book)
    {
        abort_unless($song->listed, 404);
        $flat = $book->toFlat($book->chart($song));

        return view('songs.edit', ['song' => $song, 'slug' => $song->slug, 'lines' => $flat['lines'], 'marks' => $flat['marks']]);
    }

    public function update(Request $request, Song $song, SongBook $book): JsonResponse
    {
        abort_unless($song->listed, 404);
        $data = $request->validate([
            'lines' => ['present', 'array', 'max:400'],
            'lines.*' => ['string', 'max:600'],
            'marks' => ['present', 'array', 'max:60'],
            'marks.*.type' => ['required', Rule::enum(SectionType::class)],
            'marks.*.at' => ['required', 'integer', 'min:0', 'max:'.count($request->input('lines', []))],
        ]);

        $book->replaceChart($song, $book->fromFlat($data['lines'], $data['marks']));

        return response()->json(['saved' => true]);
    }

    public function export(Song $song, SongBook $book)
    {
        abort_unless($song->listed, 404);
        return response()->streamDownload(
            fn () => print ($book->export($song)),
            $song->slug.'.pro',
            ['Content-Type' => 'text/plain; charset=UTF-8'],
        );
    }
}
