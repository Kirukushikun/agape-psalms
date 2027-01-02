<?php

namespace App\Livewire\Songs;

use App\Models\LeaderKey;
use App\Models\Setlist;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\Song;
use App\Models\SongRequest;
use App\Models\User;
use App\Models\UserSongSetting;
use App\Services\Chords;
use App\Services\Live;
use App\Services\Setlists;
use App\Services\SongBook;
use App\Support\Revisions;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * 02 Song chart + 02b Leader keys. Key and capo are personal: they are applied when the chart is
 * shown and remembered per person, and the stored chart never changes.
 */
#[Layout('components.layouts.app', ['title' => 'Song chart', 'tabs' => false])]
class Show extends Component
{
    public Song $song;

    /** The key it sounds in. */
    public string $key = 'G';

    public int $capo = 0;

    /** The leader whose key is shown, or '' for the original. */
    public string $who = '';

    public function mount(Song $song): void
    {
        $this->song = $song;
        $mine = $this->mine();
        $this->key = $mine?->key ?: $song->key;
        $this->capo = $mine?->capo ?? 0;
        $this->assignTo = (int) auth()->id();
    }

    public function keyUp(): void
    {
        $this->setKey(Chords::shiftKey($this->key, 1));
    }

    public function keyDown(): void
    {
        $this->setKey(Chords::shiftKey($this->key, -1));
    }

    /** Jump straight to a key from the key list. */
    public function jumpKey(string $key): void
    {
        if (in_array($key, Chords::keyChoices($this->song->key), true)) {
            $this->setKey($key);
        }
    }

    /**
     * Key and capo together. The page has already redrawn the chords itself (resources/js/quick-key.js),
     * so this only saves; the redraw that follows should change nothing on screen.
     */
    public function quick(string $key, int $capo): void
    {
        if ($key !== $this->key && in_array($key, Chords::keyChoices($this->song->key), true)) {
            $this->key = $key;
            $this->who = '';
        }
        $this->capo = max(0, min(7, $capo));
        $this->remember();
    }

    public function capoUp(): void
    {
        $this->capo = min(7, $this->capo + 1);
        $this->remember();
    }

    public function capoDown(): void
    {
        $this->capo = max(0, $this->capo - 1);
        $this->remember();
    }

    /** Choose a leader's key (by user id), or '' for the original. */
    public function useLeader(string $who): void
    {
        if ($who === '') {
            $this->setKey($this->song->key);

            return;
        }

        $leader = $this->song->leaderKeys()->with('user')->where('user_id', (int) $who)->firstOrFail();
        $this->key = $leader->key;
        $this->who = (string) $leader->user_id;
        $this->remember();
    }

    /** Who the key on screen is given to (a user id); starts as me. */
    public int $assignTo = 0;

    /** Keep the key I am showing as my own key for this song, and list it among the leader keys. */
    public function saveMyKey(): void
    {
        $this->assignTo = (int) auth()->id();
        $this->assignKey();
    }

    /** People the key can be given to: the leaders (and admins) on the team, and always me. Anyone but an editor or above can only give it to themselves. */
    private function assignable(): \Illuminate\Support\Collection
    {
        $me = auth()->user();
        if (! Gate::allows('edit-songs')) {
            return collect([$me]);
        }

        return User::where('active', true)->whereIn('role', [Role::Leader, Role::Admin])->orWhere('id', $me->id)
            ->orderBy('name')->get()->unique('id')->sortBy(fn ($u) => $u->id === $me->id ? 0 : 1)->values();   // me first
    }

    /** Give the key on screen to the chosen person as their key for this song. */
    public function assignKey(): void
    {
        $target = $this->assignable()->firstWhere('id', $this->assignTo ?: auth()->id());
        abort_unless($target, 403);

        $mine = $target->id === auth()->id();
        LeaderKey::updateOrCreate(
            ['song_id' => $this->song->id, 'user_id' => $target->id],
            ['key' => $this->key, 'last_used_at' => $mine ? now() : null],
        );
        if ($mine) {
            $this->who = (string) $target->id;
        }
        $this->dispatch('toast', message: $mine ? "Saved {$this->key} as your key for this song" : "{$this->key} is now {$target->name}'s key for this song");
    }

    // ---- the order the song is sung in (live mode's section buttons) --------------------------

    /** @var list<int> places in the chart, repeats allowed */
    public array $arr = [];

    public function openArrangement(): void
    {
        Gate::authorize('edit-songs');

        $this->arr = app(Live::class)->order($this->song);
        $this->dispatch('close-sheet');
        $this->dispatch('open-sheet', name: 'order');
    }

    public function arrAdd(int $place): void
    {
        Gate::authorize('edit-songs');

        if ($place >= 0 && $place < $this->song->sections()->count() && count($this->arr) < 40) {
            $this->arr[] = $place;
        }
    }

    public function arrRemove(int $at): void
    {
        Gate::authorize('edit-songs');

        if (count($this->arr) > 1 && isset($this->arr[$at])) {
            array_splice($this->arr, $at, 1);
        }
    }

    public function arrSave(): void
    {
        Gate::authorize('edit-songs');

        $count = $this->song->sections()->count();
        $order = array_values(array_filter($this->arr, fn ($i) => is_int($i) && $i >= 0 && $i < $count));
        $this->song->update(['arrangement' => $order === range(0, $count - 1) ? null : $order]);   // the chart's own order needs no arrangement
        Revisions::bump('song', $this->song->id, $this->song->title);
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'Sung order saved');
    }

    public function addToSetlist(int $setlistId, Setlists $setlists): void
    {
        Gate::authorize('edit-setlists');

        $setlist = Setlist::findOrFail($setlistId);
        $added = $setlists->addSong($setlist, $this->song);
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: $added ? "Added to {$setlist->name}" : "Already in {$setlist->name}");
    }

    /** Admin only: point this chart at a track, or take the pointer away. Nothing is created or deleted. */
    public function toggleReference(int $requestId): void
    {
        Gate::authorize('reference-tracks');

        $req = SongRequest::findOrFail($requestId);
        $linked = $req->songs()->whereKey($this->song->id)->exists();
        $req->songs()->toggle($this->song->id);
        $this->dispatch('toast', message: $linked ? "Removed {$req->title} from this chart" : "{$req->title} is now a reference for this chart");
    }

    public function delete()
    {
        Gate::authorize('edit-songs');

        $this->song->delete();
        Revisions::bump('song', $this->song->id, $this->song->title, gone: true);

        return $this->redirectRoute('library', navigate: false);
    }

    private function setKey(string $key): void
    {
        $this->key = $key;
        $this->who = '';
        $this->remember();
    }

    private function mine(): ?UserSongSetting
    {
        return UserSongSetting::where('user_id', auth()->id())->where('song_id', $this->song->id)->first();
    }

    /** Remember my key and capo for this song. The original key is stored as "no choice". */
    private function remember(): void
    {
        UserSongSetting::updateOrCreate(
            ['user_id' => auth()->id(), 'song_id' => $this->song->id],
            ['key' => $this->key === $this->song->key ? null : $this->key, 'capo' => $this->capo],
        );
    }

    /** The chart as [label, parsed lines], with chords moved to the chosen key and capo. */
    public function sections(?array $chart = null): array
    {
        $steps = Chords::steps($this->song->key, $this->key) - $this->capo;
        $flats = Chords::prefersFlats(Chords::shiftKey($this->key, -$this->capo));

        return array_map(fn ($s) => [
            $s['label'],
            array_map(fn ($l) => Chords::parse(Chords::transposeLine($l, $steps, $flats)), $s['lines']),
        ], $chart ?? app(SongBook::class)->chart($this->song));
    }

    public function render()
    {
        $leaders = $this->song->leaderKeys()->with('user')->get()->sortBy(fn ($l) => $l->user->name)->map(fn ($l) => [
            'id' => (string) $l->user_id,
            'name' => $l->user->name,
            'key' => $l->key,
            'used' => $l->last_used_at ? 'Used '.$l->last_used_at->format('j M') : 'Not used yet',
            'from' => $l->user->avatar_from ?? '#52525B',
            'to' => $l->user->avatar_to ?? '#27272A',
        ])->values()->all();

        $chart = app(SongBook::class)->chart($this->song);

        $ready = $this->song->references()->where('song_requests.status', RequestStatus::Ready)->withCount('tracks')->orderBy('title')->get();
        $pool = Gate::allows('reference-tracks')
            ? SongRequest::with('songs:id,title')->where('status', '!=', RequestStatus::Failed)->orderBy('title')->get()
            : collect();

        return view('livewire.songs.show', [
            'versions' => $ready,
            'pool' => $pool,
            'sections' => $this->sections($chart),
            'leaders' => $leaders,
            'assignable' => $this->assignable(),
            'slug' => $this->song->slug,
            'chart' => $chart,
            'codes' => collect($chart)->map(fn ($c) => app(Live::class)->code($c['type'], $c['label']))->all(),
            'upcoming' => Setlist::whereDate('service_date', '>=', today())->orderBy('service_date')->get(['id', 'name', 'service_date']),
            'shape' => Chords::shiftKey($this->key, -$this->capo),
            'whoName' => collect($leaders)->firstWhere('id', $this->who)['name'] ?? null,
        ]);
    }
}
