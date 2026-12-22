<?php

namespace App\Http\Controllers;

use App\Services\Chords;
use App\Support\SampleData;

/**
 * 08 Live · operator and 09 Live · band member. Two doors (two actions) even though the chart is
 * shared, so each can get its own policy later. The scaffold has no server sync; see resources/js/live.js.
 */
class LiveController extends Controller
{
    public function operator()
    {
        return view('live.operator', $this->data());
    }

    public function follower()
    {
        return view('live.follower', $this->data());
    }

    private function data(): array
    {
        $live = SampleData::live();
        $sections = array_map(fn ($code) => [
            'code' => $code,
            'name' => $live['sections'][$code][0],
            'lines' => array_map(fn ($l) => Chords::parse($l), $live['sections'][$code][1]),
        ], $live['order']);

        return ['title' => $live['title'], 'sections' => $sections];
    }
}
