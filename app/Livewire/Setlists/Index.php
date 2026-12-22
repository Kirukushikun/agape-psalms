<?php

namespace App\Livewire\Setlists;

use App\Models\Setlist;
use App\Models\SetlistSong;
use App\Models\Song;
use App\Models\User;
use App\Services\Setlists;
use App\Support\Revisions;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** 04 Setlists: upcoming and past services. One is open at a time (its songs can be dragged into order). */
#[Layout('components.layouts.app', ['title' => 'Setlists', 'tabs' => true, 'active' => 'setlists'])]
class Index extends Component
{
    /** upcoming | past */
    public string $tab = 'upcoming';

    /** The setlist shown open. Defaults to the next one. */
    #[Url(as: 's', except: null)]
    public ?int $open = null;

    // the New / Edit sheet
    public ?int $editing = null;

    public string $name = '';

    public string $date = '';

    public string $addQ = '';

    /** The worship leader of the setlist being made or edited (0: not chosen). */
    public int $leaderId = 0;

    public function show(string $tab): void
    {
        $this->tab = $tab === 'past' ? 'past' : 'upcoming';
    }

    public function expand(int $id): void
    {
        $this->open = Setlist::findOrFail($id)->id;
    }

    /** wire:sort handler: the dragged item's id and its new position. */
    public function sortSong(int $id, int $position, Setlists $setlists): void
    {
        Gate::authorize('edit-setlists');

        $item = SetlistSong::findOrFail($id);
        $setlists->move($item->setlist, $item->id, $position);
    }

    public function removeSong(int $id, Setlists $setlists): void
    {
        Gate::authorize('edit-setlists');

        $setlists->removeSong(SetlistSong::findOrFail($id));
    }

    public function startNew(): void
    {
        Gate::authorize('edit-setlists');

        $this->reset('editing', 'name', 'leaderId');
        $this->resetErrorBag();
        $this->date = now()->next('Sunday')->toDateString();
        $this->dispatch('open-sheet', name: 'setlist');
    }

    public function startEdit(int $id): void
    {
        Gate::authorize('edit-setlists');

        $s = Setlist::findOrFail($id);
        $this->resetErrorBag();
        $this->editing = $s->id;
        $this->name = $s->name;
        $this->date = $s->service_date->toDateString();
        $this->leaderId = $s->leader_user_id ?? 0;
        $this->dispatch('open-sheet', name: 'setlist');
    }

    public function saveSetlist(): void
    {
        Gate::authorize('edit-setlists');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:60'],
            'date' => ['required', 'date_format:Y-m-d'],
        ], ['name.required' => 'Give the setlist a name.', 'date.required' => 'Pick the service date.', 'date.date_format' => 'Pick the service date.']);

        $leader = $this->leaderId ? User::where('active', true)->find($this->leaderId)?->id : null;
        $setlist = $this->editing
            ? tap(Setlist::findOrFail($this->editing))->update(['name' => trim($data['name']), 'service_date' => $data['date'], 'leader_user_id' => $leader])
            : Setlist::create(['name' => trim($data['name']), 'service_date' => $data['date'], 'created_by' => auth()->id(), 'leader_user_id' => $leader]);

        Revisions::bump('setlist', $setlist->id, $setlist->name);
        $this->open = $setlist->id;
        $this->tab = $setlist->service_date->isBefore(today()) ? 'past' : 'upcoming';
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: $this->editing ? 'Setlist saved' : 'Setlist created');
        $this->editing = null;
    }

    public function deleteSetlist(): void
    {
        Gate::authorize('edit-setlists');

        $setlist = Setlist::findOrFail($this->editing);
        $setlist->delete();
        Revisions::bump('setlist', $setlist->id, $setlist->name, gone: true);
        $this->open = null;
        $this->editing = null;
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'Setlist deleted');
    }

    /** The multi-select sheet: several songs at once, in the order they were ticked. @param list<int> $songIds */
    public function addSongs(int $setlistId, array $songIds, Setlists $setlists): void
    {
        Gate::authorize('edit-setlists');

        $setlist = Setlist::findOrFail($setlistId);
        $added = 0;
        foreach (array_unique(array_map('intval', $songIds)) as $id) {
            if ($song = Song::query()->find($id)) {
                $added += $setlists->addSong($setlist, $song) ? 1 : 0;
            }
        }
        $this->reset('addQ');
        $this->dispatch('toast', message: $added === 1 ? 'Added 1 song' : "Added {$added} songs");
    }

    public function addSong(int $setlistId, int $songId, Setlists $setlists): void
    {
        Gate::authorize('edit-setlists');

        $song = Song::query()->findOrFail($songId);
        $added = $setlists->addSong(Setlist::findOrFail($setlistId), $song);
        $this->dispatch('toast', message: $added ? "Added {$song->title}" : "{$song->title} is already in this setlist");
    }

    public function render()
    {
        $upcoming = Setlist::with('leader')->withCount('items')->whereDate('service_date', '>=', today())->orderBy('service_date')->orderBy('id')->get();
        $past = Setlist::with('leader')->withCount('items')->whereDate('service_date', '<', today())->orderByDesc('service_date')->get();

        $pool = $this->tab === 'past' ? $past : $upcoming;
        $current = $pool->firstWhere('id', $this->open) ?? ($this->open ? null : $pool->first());
        if ($this->open && ! $current) {
            // an open setlist from the other tab
            $current = $pool->first();
        }

        $items = $current ? $current->items()->with('song')->get() : collect();
        $inList = $items->pluck('song_id')->all();
        $q = mb_strtolower(trim($this->addQ));

        return view('livewire.setlists.index', [
            'pool' => $pool,
            'current' => $current,
            'items' => $items,
            'people' => User::where('active', true)->orderBy('name')->get(['id', 'name']),
            'others' => $pool->where('id', '!=', $current?->id),
            'candidates' => $current
                ? Song::query()->orderByRaw('lower(title)')->when($q !== '', fn ($w) => $w->where(fn ($m) => $m->whereRaw('lower(title) like ?', ['%'.$q.'%'])->orWhereRaw('lower(artist) like ?', ['%'.$q.'%'])))
                    ->get(['id', 'title', 'artist'])->reject(fn ($s) => in_array($s->id, $inList, true))
                    ->groupBy(fn ($s) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(ltrim($s->title, " \"'("), 0, 1)) ?: '#')->sortKeys()
                : collect(),
        ]);
    }
}
