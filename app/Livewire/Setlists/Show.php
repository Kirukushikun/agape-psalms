<?php

namespace App\Livewire\Setlists;

use App\Models\LeaderKey;
use App\Models\Setlist;
use App\Models\SetlistSong;
use App\Models\User;
use App\Models\UserSongSetting;
use App\Services\Chords;
use App\Services\Setlists;
use App\Services\TransitionResolver as Resolver;
use App\Support\Revisions;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * 04b Setlist song. A song opened from a setlist looks like the normal chart; swipe moves between
 * songs. Under the last section sits the transition into the next song.
 *
 * A transition belongs to the song it leaves and stores a recipe (From chord, section name, style),
 * never the chords. They are worked out again from whichever song is next each time the page draws,
 * so reordering the setlist or changing a key keeps them right. A transition on the last song has
 * nothing to lead into and stays dormant until another song follows it.
 */
#[Layout('components.layouts.app', ['title' => 'Setlist song', 'tabs' => false])]
class Show extends Component
{
    public Setlist $setlist;

    /** 0-based position of the song on screen. */
    public int $i = 0;

    public int $count = 0;

    /** The transition being edited in the sheet, or null. */
    public ?array $draft = null;

    public function mount(Setlist $setlist, int $position): void
    {
        $count = $setlist->items()->count();   // render() loads the songs themselves
        abort_if($position < 1 || $position > $count, 404);

        $this->setlist = $setlist;
        $this->count = $count;
        $this->i = $position - 1;
    }

    public function go(int $n): void
    {
        if ($n >= 0 && $n < $this->count) {
            $this->i = $n;
            $this->draft = null;
        }
    }

    /** @return list<array> the setlist's songs, fresh each time so another person's reorder shows up */
    private function songs(): array
    {
        $songs = app(Setlists::class)->songs($this->setlist);
        $this->count = count($songs);
        $this->i = min($this->i, max(0, $this->count - 1));

        return $songs;
    }

    private function item(int $index): SetlistSong
    {
        return SetlistSong::findOrFail($this->songs()[$index]['id']);
    }

    // ---- key, capo, leader -------------------------------------------------------------

    public function keyUp(): void
    {
        $this->shift(1);
    }

    public function keyDown(): void
    {
        $this->shift(-1);
    }

    /** Jump straight to a key from the key list. */
    public function jumpKey(string $key): void
    {
        $item = $this->item($this->i);
        if (! in_array($key, Chords::keyChoices($item->song->key), true)) {
            return;
        }
        $this->applyKey($key);
    }

    private function shift(int $by): void
    {
        $this->applyKey(Chords::shiftKey($this->item($this->i)->key(), $by));
    }

    /**
     * Key and capo together for one song of the setlist. The page has already redrawn the chords itself
     * (resources/js/quick-key.js), so this only saves. It names the song, so a save that lands after a
     * swipe still goes to the song it was made on.
     */
    public function quick(int $item, string $key, int $capo): void
    {
        $it = $this->setlist->items()->with('song')->whereKey($item)->first();
        if (! $it) {
            return;
        }
        if ($key !== $it->key() && in_array($key, Chords::keyChoices($it->song->key), true)) {
            $this->applyKey($key, $it);
        }
        $s = UserSongSetting::firstOrNew(['user_id' => auth()->id(), 'song_id' => $it->song_id]);
        $capo = max(0, min(7, $capo));
        if (UserSongSetting::capoFor(auth()->user(), $s) !== $capo) {
            $s->capo = UserSongSetting::storeCapo(auth()->user(), $capo);
            $s->save();
        }
    }

    private function applyKey(string $key, ?SetlistSong $item = null): void
    {
        if (! Gate::allows('edit-setlists')) {
            $this->dispatch('toast', message: 'Only an editor can change the key for the whole setlist.');

            return;
        }
        $item ??= $this->item($this->i);
        app(Setlists::class)->setKey($item, $key);
        $item->update(['leader_user_id' => null]);   // a hand-picked key is no longer a leader's key
        Revisions::bump('setlist', $this->setlist->id, $this->setlist->name);   // after both writes, so a phone that refreshes at once sees both
    }

    public function capoUp(): void
    {
        $this->capo(1);
    }

    public function capoDown(): void
    {
        $this->capo(-1);
    }

    /** Capo is personal, like on the song chart. */
    private function capo(int $by): void
    {
        $song = $this->item($this->i)->song;
        $s = UserSongSetting::firstOrNew(['user_id' => auth()->id(), 'song_id' => $song->id]);
        $s->capo = UserSongSetting::storeCapo(auth()->user(), UserSongSetting::capoFor(auth()->user(), $s) + $by);
        $s->save();
    }

    public function useLeader(int $userId): void
    {
        Gate::authorize('edit-setlists');

        $leader = $userId === 0 ? null : User::findOrFail($userId);
        app(Setlists::class)->setLeader($this->item($this->i), $leader);
        $this->dispatch('close-sheet');
    }

    public function removeFromSetlist()
    {
        Gate::authorize('edit-setlists');

        app(Setlists::class)->removeSong($this->item($this->i));

        return $this->redirectRoute('setlists', ['s' => $this->setlist->id]);
    }

    // ---- transitions -------------------------------------------------------------------

    public function openTransition(): void
    {
        $songs = $this->songs();
        abort_if($this->i >= $this->count - 1, 404);

        $t = app(Setlists::class)->recipe($this->item($this->i));
        $this->draft = [
            'from' => $t['from'] ?? null,
            'into' => $t['into'] ?? $songs[$this->i + 1]['sections'][0][0] ?? '',
            'style' => $t['style'] ?? 'dom',
            'custom' => $t['custom'] ?? '',
            'forTitle' => $t['forTitle'] ?? null,
            'forKey' => $t['forKey'] ?? null,
            'pick' => false,
        ];
        $this->dispatch('open-sheet', name: 'trn');
    }

    public function togglePick(): void
    {
        $this->draft['pick'] = ! ($this->draft['pick'] ?? false);
    }

    public function pickFrom(string $chord): void
    {
        $a = $this->songs()[$this->i];
        // choosing the song's own last chord means "last chord" again, so it follows edits to the chart
        $this->draft['from'] = $chord === Resolver::lastChord($a) ? null : $chord;
        $this->draft['pick'] = false;
    }

    public function setInto(string $section): void
    {
        $names = array_column($this->songs()[$this->i + 1]['sections'], 0);
        if (in_array($section, $names, true)) {
            $this->draft['into'] = $section;
        }
    }

    public function setStyle(string $style): void
    {
        $valid = array_merge(array_column(Resolver::STYLES, 0), ['custom']);
        if (! in_array($style, $valid, true)) {
            return;
        }

        // moving to "Your own": start from what the last style suggested, so it can be edited
        if ($style === 'custom' && $this->draft['style'] !== 'custom' && trim($this->draft['custom']) === '') {
            $songs = $this->songs();
            $this->draft['custom'] = implode(' - ', Resolver::resolve($songs[$this->i], $songs[$this->i + 1], $this->draft)['chords']);
        }
        $this->draft['style'] = $style;
    }

    /** @return bool whether it was saved (false keeps the sheet open) */
    public function saveTransition(): bool
    {
        Gate::authorize('edit-setlists');

        if ($this->draft === null) {
            return false;
        }
        $songs = $this->songs();
        if (! isset($songs[$this->i + 1])) {
            return false;
        }

        $resolved = Resolver::resolve($songs[$this->i], $songs[$this->i + 1], $this->draft);
        $ok = app(Setlists::class)->saveTransition($this->item($this->i), $songs[$this->i + 1], ['into' => $resolved['into']] + $this->draft);
        if (! $ok) {
            return false;
        }

        $this->draft = null;
        $this->dispatch('close-sheet');

        return true;
    }

    public function removeTransition(): void
    {
        Gate::authorize('edit-setlists');

        app(Setlists::class)->removeTransition($this->item($this->i));
        $this->draft = null;
        $this->dispatch('close-sheet');
    }

    public function render()
    {
        $songs = $this->songs();
        $song = $songs[$this->i];
        $next = $songs[$this->i + 1] ?? null;
        $prev = $songs[$this->i - 1] ?? null;
        $item = SetlistSong::find($song['id']);
        $saved = $next ? app(Setlists::class)->recipe($item) : null;

        $capos = UserSongSetting::where('user_id', auth()->id())
            ->whereIn('song_id', array_filter([$song['song_id'], $prev['song_id'] ?? null, $next['song_id'] ?? null]))
            ->pluck('capo', 'song_id');
        $start = (int) auth()->user()->default_capo;   // songs without a capo of their own
        $capos = collect([$song, $prev, $next])->filter()->mapWithKeys(fn ($s) => [$s['song_id'] => (int) ($capos[$s['song_id']] ?? $start)]);
        $capo = $capos[$song['song_id']];
        $chart = function (array $s) use ($capos) {
            $capo = $capos[$s['song_id']];
            $flats = Chords::prefersFlats(Chords::shiftKey($s['key'], -$capo));

            return array_map(fn ($x) => [
                $x[0], array_map(fn ($l) => Chords::parse($capo ? Chords::transposeLine($l, -$capo, $flats) : $l), $x[1]),
            ], $s['sections']);
        };

        return view('livewire.setlists.show', [
            'song' => $song,
            'next' => $next,
            'prev' => $prev,
            'capo' => $capo,
            'capos' => $capos,
            'sections' => $chart($song),
            // the songs either side, drawn off screen so a swipe lands on them at once
            'ghosts' => array_filter(['l' => $prev ? $prev + ['chart' => $chart($prev)] : null, 'r' => $next ? $next + ['chart' => $chart($next)] : null]),
            'transition' => $saved ? Resolver::resolve($song, $next, $saved) + ['saved' => $saved] : null,
            'draftView' => $this->draft && $next ? Resolver::resolve($song, $next, $this->draft) : null,
            'styles' => Resolver::STYLES,
            'diatonic' => Resolver::diatonic($song['key']),
            'last' => Resolver::lastChord($song),
            'leaders' => LeaderKey::with('user')->where('song_id', $song['song_id'])->get()->sortBy(fn ($l) => $l->user->name)->values(),
            'leaderId' => $item?->leader_user_id,
            'versions' => \App\Models\Song::find($song['song_id'])?->references()->where('song_requests.status', \App\Enums\RequestStatus::Ready)->orderBy('title')->get() ?? collect(),
            'watch' => array_merge(['setlist:'.$this->setlist->id], array_map(fn ($s) => 'song:'.$s['song_id'], $songs)),
        ]);
    }
}
