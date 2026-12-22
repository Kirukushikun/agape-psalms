<?php

namespace App\Livewire\Library;

use App\Models\Setlist;
use App\Models\Song;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** 01 Library: every song, searched by title, artist or lyrics, grouped A to Z by title or artist. */
#[Layout('components.layouts.app', ['title' => 'Library', 'tabs' => true, 'active' => 'library'])]
class Index extends Component
{
    #[Url(as: 'q', except: '')]
    public string $q = '';

    #[Url(as: 'by', except: 'title')]
    public string $by = 'title';

    public function setBy(string $by): void
    {
        $this->by = $by === 'artist' ? 'artist' : 'title';
    }

    public function render()
    {
        $q = trim($this->q);
        $total = Song::count();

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

        $by = $this->by === 'artist' ? 'artist' : 'title';
        $songs = $query->orderByRaw("lower({$by})")->orderByRaw('lower(title)')->get();

        $groups = [];
        foreach ($songs as $s) {
            $name = $s->{$by} !== '' ? $s->{$by} : $s->title;
            $groups[Str::upper(Str::substr(ltrim($name, " \"'("), 0, 1)) ?: '#'][] = ['title' => $s->title, 'artist' => $s->artist, 'slug' => $s->slug];
        }
        ksort($groups);

        $letters = Song::pluck($by === 'artist' ? 'artist' : 'title')
            ->map(fn ($n) => Str::upper(Str::substr(ltrim($n, " \"'("), 0, 1)))->unique()->values()->all();

        return view('livewire.library.index', [
            'groups' => $groups,
            'total' => $total,
            'shown' => $songs->count(),
            'letters' => $letters,
            'next' => Setlist::with('items.song')->whereDate('service_date', '>=', today())->orderBy('service_date')->orderBy('id')->first(),
        ]);
    }
}
