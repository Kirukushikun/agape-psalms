<?php

namespace App\Http\Controllers;

use App\Support\SampleData;

/** 07 Practice. Everything interactive is client-side (resources/js/practice.js); playback is simulated. */
class PracticeController extends Controller
{
    public function __invoke(string $song)
    {
        $data = SampleData::song($song);
        abort_if($data === null, 404);

        return view('songs.practice', ['song' => $data, 'slug' => $song, 'practice' => SampleData::practice()]);
    }
}
