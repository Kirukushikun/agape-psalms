<?php

namespace App\Http\Controllers;

use App\Support\SampleData;

/** 03 Chart editor. The editing itself is client-side (resources/js/chord-editor.js). */
class SongEditorController extends Controller
{
    public function __invoke(string $song)
    {
        $data = SampleData::song($song);
        abort_if($data === null, 404);

        // Sample chart as flat ChordPro lines plus a section marker at the start of each verse.
        $lines = [];
        $marks = [];
        foreach (SampleData::chart() as $section) {
            $marks[] = ['type' => 'verse', 'at' => count($lines)];
            array_push($lines, ...$section[1]);
        }

        return view('songs.edit', ['song' => $data, 'slug' => $song, 'lines' => $lines, 'marks' => $marks]);
    }
}
