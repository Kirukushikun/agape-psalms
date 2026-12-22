<?php

namespace App\Livewire\Songs;

use App\Models\LeaderKey;
use App\Models\Setlist;
use App\Models\Song;
use App\Models\UserSongSetting;
use App\Services\Chords;
use App\Services\Setlists;
use App\Services\SongBook;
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
    }

    public function keyUp(): void
    {
        $this->setKey(Chords::shiftKey($this->key, 1));
    }

    public function keyDown(): void
    {
        $this->setKey(Chords::shiftKey($this->key, -1));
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

    /** Keep the key I am showing as my own key for this song, and list it among the leader keys. */
    public function saveMyKey(): void
    {
        LeaderKey::updateOrCreate(
            ['song_id' => $this->song->id, 'user_id' => auth()->id()],
            ['key' => $this->key, 'last_used_at' => now()],
        );
        $this->who = (string) auth()->id();
        $this->dispatch('toast', message: "Saved {$this->key} as your key for this song");
    }

    public function addToSetlist(int $setlistId, Setlists $setlists): void
    {
        Gate::authorize('edit-setlists');

        $setlist = Setlist::findOrFail($setlistId);
        $added = $setlists->addSong($setlist, $this->song);
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: $added ? "Added to {$setlist->name}" : "Already in {$setlist->name}");
    }

    public function delete()
    {
        Gate::authorize('edit-songs');

        $this->song->delete();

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
    public function sections(): array
    {
        $steps = Chords::steps($this->song->key, $this->key) - $this->capo;
        $flats = Chords::prefersFlats(Chords::shiftKey($this->key, -$this->capo));

        return array_map(fn ($s) => [
            $s['label'],
            array_map(fn ($l) => Chords::parse(Chords::transposeLine($l, $steps, $flats)), $s['lines']),
        ], app(SongBook::class)->chart($this->song));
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

        return view('livewire.songs.show', [
            'sections' => $this->sections(),
            'leaders' => $leaders,
            'slug' => $this->song->slug,
            'upcoming' => Setlist::whereDate('service_date', '>=', today())->orderBy('service_date')->get(['id', 'name', 'service_date']),
            'shape' => Chords::shiftKey($this->key, -$this->capo),
            'whoName' => collect($leaders)->firstWhere('id', $this->who)['name'] ?? null,
        ]);
    }
}
