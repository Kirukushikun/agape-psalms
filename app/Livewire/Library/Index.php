<?php

namespace App\Livewire\Library;

use App\Support\SampleData;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** 01 Library. Scaffold: the 19 sample songs, searched and grouped by first letter. */
#[Layout('components.layouts.app', ['title' => 'Library', 'tabs' => true, 'active' => 'library'])]
class Index extends Component
{
    #[Url(as: 'q', except: '')]
    public string $q = '';

    public function render()
    {
        $all = SampleData::songs();
        $q = mb_strtolower(trim($this->q));

        $songs = array_filter($all, fn ($s) => $q === '' || str_contains(mb_strtolower($s['title'].' '.$s['artist']), $q));

        $groups = [];
        foreach ($songs as $s) {
            $groups[strtoupper($s['title'][0])][] = $s;
        }
        ksort($groups);

        $letters = array_unique(array_map(fn ($s) => strtoupper($s['title'][0]), $all));

        return view('livewire.library.index', [
            'groups' => $groups,
            'total' => count($all),
            'shown' => count($songs),
            'letters' => $letters,
            'setlist' => SampleData::setlist(),
        ]);
    }
}
