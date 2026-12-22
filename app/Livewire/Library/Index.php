<?php

namespace App\Livewire\Library;

use App\Models\Setlist;
use App\Models\Song;
use App\Services\Setlists;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** 01 Library: every song, searched by title, artist or lyrics, grouped A to Z by title. */
#[Layout('components.layouts.app', ['title' => 'Library', 'tabs' => true, 'active' => 'library'])]
class Index extends Component
{
    #[Url(as: 'q', except: '')]
    public string $q = '';

    /** The song whose ⋯ menu is open (its slug), and whether it is choosing a setlist. */
    public ?string $menu = null;

    public bool $picking = false;

    /** Who leads the song being added to a setlist (0: nobody yet). */
    public int $pickLeader = 0;

    public function openMenu(string $slug): void
    {
        $this->menu = Song::query()->where('slug', $slug)->value('slug');
        $this->picking = false;
        if ($this->menu) {
            $this->dispatch('open-sheet', name: 'rowmenu');
        }
    }

    public function pickSetlist(): void
    {
        Gate::authorize('edit-setlists');
        $this->picking = true;
    }

    public function addToSetlist(int $setlistId, Setlists $setlists): void
    {
        Gate::authorize('edit-setlists');
        $song = Song::query()->where('slug', $this->menu)->firstOrFail();
        $setlist = Setlist::findOrFail($setlistId);
        $added = $setlists->addSong($setlist, $song, $this->pickLeader ? \App\Models\User::where('active', true)->find($this->pickLeader) : null);
        $this->reset('menu', 'picking', 'pickLeader');
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: $added ? "Added to {$setlist->name}" : "Already in {$setlist->name}");
    }

    public function deleteSong(): void
    {
        Gate::authorize('edit-songs');
        $song = Song::query()->where('slug', $this->menu)->firstOrFail();
        $song->delete();
        $this->reset('menu', 'picking');
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: "Deleted {$song->title}");
    }

    public function render()
    {
        $q = trim($this->q);
        $total = Song::query()->count();

        $query = Song::query()->select('id', 'slug', 'title', 'artist');
        if ($q !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_strtolower($q)).'%';
            // Lyrics are searched without punctuation or line breaks, so "grace how" finds "grace! How".
            $words = preg_replace('/\s+/u', ' ', trim(preg_replace('/[^\p{L}\p{N}\s]/u', '', mb_strtolower($q))));
            $plain = 'lower(lyrics)';
            foreach (['char(10)', "'!'", "','", "'.'", "';'", "':'", "'?'", "'\"'", "''''", "'’'", "'('", "')'", "'-'"] as $c) {
                $plain = "replace($plain, $c, ".($c === 'char(10)' ? "' '" : "''").')';
            }
            $query->where(function ($w) use ($like, $plain, $words) {
                $w->whereRaw('lower(title) like ?', [$like])
                    ->orWhereRaw('lower(artist) like ?', [$like])
                    ->orWhereRaw('lower(lyrics) like ?', [$like]);
                if ($words !== '') {   // a search of only symbols (like "%") is taken literally above, never as "everything"
                    $w->orWhereRaw("$plain like ?", ['%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $words).'%']);
                }
            });
        }

        $songs = $query->orderByRaw('lower(title)')->get();

        $groups = [];
        foreach ($songs as $s) {
            $groups[Str::upper(Str::substr(ltrim($s->title, " \"'("), 0, 1)) ?: '#'][] = ['title' => $s->title, 'artist' => $s->artist, 'slug' => $s->slug];
        }
        ksort($groups);

        $letters = Song::query()->pluck('title')
            ->map(fn ($n) => Str::upper(Str::substr(ltrim($n, " \"'("), 0, 1)))->unique()->values()->all();

        $open = $this->menu ? Song::query()->firstWhere('slug', $this->menu) : null;

        return view('livewire.library.index', [
            'open' => $open,
            'upcoming' => $open && Gate::allows('edit-setlists') ? Setlist::whereDate('service_date', '>=', today())->orderBy('service_date')->get(['id', 'name', 'service_date']) : collect(),
            'groups' => $groups,
            'people' => $open && $this->picking ? \App\Models\User::where('active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'total' => $total,
            'shown' => $songs->count(),
            'letters' => $letters,
            'next' => Setlist::with('items.song')->whereDate('service_date', '>=', today())->orderBy('service_date')->orderBy('id')->first(),
        ]);
    }
}
