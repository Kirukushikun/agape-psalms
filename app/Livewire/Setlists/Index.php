<?php

namespace App\Livewire\Setlists;

use App\Support\SampleSetlist;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** 04 Setlists. Scaffold: reordering works (kept in the session), everything else is a stub. */
#[Layout('components.layouts.app', ['title' => 'Setlists', 'tabs' => true, 'active' => 'setlists'])]
class Index extends Component
{
    /** upcoming | past */
    public string $tab = 'upcoming';

    public bool $offline = true;

    public function show(string $tab): void
    {
        $this->tab = $tab === 'past' ? 'past' : 'upcoming';
    }

    public function toggleOffline(): void
    {
        $this->offline = ! $this->offline;
    }

    /** wire:sort handler: the dragged song's title and its new position. */
    public function sortSong(string $title, int $position): void
    {
        SampleSetlist::move($title, $position);
    }

    public function render()
    {
        return view('livewire.setlists.index', ['songs' => SampleSetlist::songs()]);
    }
}
