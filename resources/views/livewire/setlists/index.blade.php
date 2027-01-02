@php
    $dateBox = fn ($d) => ['dow' => strtoupper($d->format('D')), 'day' => $d->format('j'), 'mon' => strtoupper($d->format('M'))];
@endphp
<div data-watch="{{ \App\Support\Revisions::attr(['setlist:*']) }}" data-watch-home="{{ route('setlists') }}">
    <div class="lt">
        <div><div class="eyebrow"><span class="wm" role="img" aria-label="Agape Psalms" style="height:12px;opacity:.85"></span></div><h1>Setlists</h1></div>
        <div class="row">
            <a href="{{ route('settings') }}" wire:navigate class="ib" aria-label="Profile"><x-ui.icon name="user" /></a>
            @can('edit-setlists')
                <button type="button" class="ib acc" aria-label="New setlist" wire:click="startNew"><x-ui.icon name="plus" /></button>
            @endcan
        </div>
    </div>

    <div style="padding:0 20px 16px">
        <div class="seg" role="tablist">
            <button type="button" role="tab" @class(['on' => $tab === 'upcoming']) wire:click="show('upcoming')">Upcoming</button>
            <button type="button" role="tab" @class(['on' => $tab === 'past']) wire:click="show('past')">Past</button>
        </div>
    </div>

    @if (! $current)
        @if ($tab === 'past')
            <x-ui.empty icon="clock" title="No past setlists yet" text="Services you have already played will show up here." />
        @else
            <x-ui.empty icon="list" title="No upcoming setlists" text="{{ auth()->user()->can('edit-setlists') ? 'Make one with the + button.' : 'An editor will add the next one.' }}" />
        @endif
    @else
        @php($d = $dateBox($current->service_date))
        <div class="card" wire:key="open-{{ $current->id }}">
            <div class="top">
                <div class="date"><small>{{ $d['dow'] }}</small><b>{{ $d['day'] }}</b><span>{{ $d['mon'] }}</span></div>
                <div style="flex:1"><h2>{{ $current->name }}</h2><p>{{ $items->count() }} {{ $items->count() === 1 ? 'song' : 'songs' }}@if ($current->leader) · Worship leader <b style="color:var(--acc);font-weight:600">{{ $current->leader->name }}</b>@endif</p></div>
                @can('edit-setlists')
                    <button type="button" class="ib sm" style="background:none;color:var(--t3)" aria-label="Edit setlist" wire:click="startEdit({{ $current->id }})"><x-ui.icon name="more" /></button>
                @endcan
            </div>
            <div class="opt" wire:ignore x-data="{
                    id: {{ $current->id }}, on: false, busy: false,
                    init() { this.on = !!window.apOffline?.isSaved(this.id); requestAnimationFrame(() => this.$el.querySelector('.sw')?.classList.add('ready')) },
                    async flip() {
                        if (this.busy) return;
                        if (!window.apOffline?.supported()) { window.toast('This browser can\'t keep setlists offline.'); return }
                        this.busy = true;
                        try {
                            if (this.on) { await window.apOffline.remove(this.id); this.on = false; window.toast('Removed from this phone') }
                            else {
                                window.toast('Saving…');
                                const r = await window.apOffline.save(this.id);
                                this.on = true;
                                window.toast(r.failed ? `Saved ${r.saved} pages, ${r.failed} could not be saved` : 'Saved on this phone')
                            }
                        } catch (e) { window.toast(navigator.onLine ? 'Could not save this setlist. Try again.' : 'Connect to save this setlist.') }
                        this.busy = false;
                    },
                }">
                <x-ui.icon name="cloud" style="color:var(--acc)" />
                <div class="tx"><b>Keep on this phone</b><span x-text="on ? 'Charts open without signal' : 'Save the charts to use without signal'">Save the charts to use without signal</span></div>
                <button type="button" class="sw off" :class="{ off: !on }" x-on:click="flip()" role="switch" aria-checked="false" :aria-checked="on ? 'true' : 'false'" aria-label="Keep on this phone"></button>
            </div>

            @if ($items->isEmpty())
                <x-ui.empty icon="music" title="No songs yet" text="Add the first song to this setlist." />
            @endif
            <div @can('edit-setlists') wire:sort="sortSong" @endcan>
                @foreach ($items as $i => $it)
                    <div class="ss" wire:key="ss-{{ $it->id }}" wire:sort:item="{{ $it->id }}">
                        <x-ui.art :title="$it->song->title" />
                        <a class="tx" href="{{ route('setlists.show', [$current->id, $i + 1]) }}"><b>{{ $it->song->title }}</b><span>{{ $it->song->artist }}</span></a>
                        @can('edit-setlists')
                            <button type="button" class="rm" aria-label="Remove {{ $it->song->title }}" wire:click="removeSong({{ $it->id }})" data-confirm="Remove {{ $it->song->title }} from {{ $current->name }}?"><x-ui.icon name="close" /></button>
                            <span class="grip" wire:sort:handle aria-label="Drag to reorder"><x-ui.icon name="grip" :size="18" /></span>
                        @endcan
                    </div>
                @endforeach
            </div>
            @can('edit-setlists')
                <button type="button" class="addrow" data-sheet="addsong"><x-ui.icon name="plus" />Add a song</button>
            @endcan
        </div>

        @if ($others->isNotEmpty())
            <x-ui.section-header :title="$tab === 'past' ? 'Earlier' : 'Later'" />
            @foreach ($others as $o)
                @php($od = $dateBox($o->service_date))
                <div class="card" @style(['margin-top:12px' => ! $loop->first]) wire:key="later-{{ $o->id }}"><button type="button" class="mini-card" style="width:100%;text-align:left;background:none;border:0;color:inherit;font:inherit;cursor:pointer" wire:click="expand({{ $o->id }})">
                    <div class="date"><small>{{ $od['dow'] }}</small><b>{{ $od['day'] }}</b><span>{{ $od['mon'] }}</span></div>
                    <div style="flex:1"><b style="font-size:17px;font-weight:600">{{ $o->name }}</b><div style="font-size:14px;color:var(--t2);margin-top:2px">{{ $o->items_count }} {{ $o->items_count === 1 ? 'song' : 'songs' }}@if ($o->leader) · Worship leader <b style="color:var(--acc);font-weight:600">{{ $o->leader->name }}</b>@endif</div></div>
                    <x-ui.icon name="chr" style="color:var(--t3)" />
                </button></div>
            @endforeach
        @endif
    @endif

    @can('edit-setlists')
        <x-ui.sheet name="setlist" :title="$editing ? 'Edit setlist' : 'New setlist'" sub="Shared with the whole team">
            <div class="lbl">Name</div>
            <div @class(['field', 'bad' => $errors->has('name')])><input wire:model="name" placeholder="e.g. Sunday service" aria-label="Name" autocomplete="off"></div>
            @error('name')<div class="errmsg">{{ $message }}</div>@enderror
            <div class="lbl">Service date</div>
            <div @class(['field', 'bad' => $errors->has('date')])><input type="date" wire:model="date" aria-label="Service date" style="color-scheme:dark"></div>
            @error('date')<div class="errmsg">{{ $message }}</div>@enderror
            <div class="lbl">Worship leader <em>· optional</em></div>
            <div class="field"><select wire:model="leaderId" aria-label="Worship leader" style="width:100%;background:none;border:0;color:inherit;font:inherit;color-scheme:dark"><option value="0">Not chosen yet</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
            <div class="row" style="margin-top:18px;gap:8px">
                @if ($editing)
                    <button type="button" class="btn" style="flex:0 0 auto;width:auto;margin-top:0;padding:0 16px;color:var(--red)" aria-label="Delete setlist" wire:click="deleteSetlist" data-confirm="Delete this setlist? The songs stay in the library."><x-ui.icon name="trash" /></button>
                @endif
                <button type="button" class="btn acc" style="margin-top:0" wire:click="saveSetlist">{{ $editing ? 'Save' : 'Create setlist' }}</button>
            </div>
        </x-ui.sheet>

        {{-- Add songs: a full-height panel that fits the space above the keyboard. The search stays at the top, the
             Add button sits just above the keyboard, and only the list in between scrolls. --}}
        <div class="pkov" x-data="{
                open: false, sel: [], names: {}, vh: 0, top: 0,
                fit() { const v = window.visualViewport; this.vh = v ? v.height : window.innerHeight; this.top = v ? v.offsetTop : 0 },
                show() { this.open = true; this.fit(); document.documentElement.classList.add('pk-lock'); this.$nextTick(() => this.$refs.q.focus()) },
                close() { this.open = false; this.sel = []; this.names = {}; document.documentElement.classList.remove('pk-lock'); if ($wire.addQ) $wire.set('addQ', '') },
                toggle(id, title) { if (this.sel.includes(id)) this.sel = this.sel.filter((x) => x !== id); else { this.sel = [...this.sel, id]; this.names[id] = title } },
                enterPick() { const b = this.$refs.list.querySelectorAll('button[data-id]'); if (b.length === 1) this.toggle(+b[0].dataset.id, b[0].dataset.title) },
             }"
             x-init="const v = window.visualViewport; if (v) { v.addEventListener('resize', () => open && fit()); v.addEventListener('scroll', () => open && fit()) }
                     Livewire.hook('commit', ({ component, succeed }) => { if (component.id === $wire.$id) succeed(() => requestAnimationFrame(() => { if ($refs.list) $refs.list.scrollTop = 0 })) })"
             x-show="open" x-cloak x-transition.opacity.duration.150ms
             x-on:open-sheet.window="if ($event.detail.name === 'addsong') show()"
             x-on:close-sheet.window="open && close()" x-on:keydown.escape.window="open && close()"
             :style="vh ? 'height:' + vh + 'px;transform:translateY(' + top + 'px)' : ''"
             role="dialog" aria-modal="true" aria-label="Add songs">
            <div class="pkin">
                <div class="pkhd">
                    <div><h4>Add songs</h4><span class="sub">Tick as many as you like, then add them together</span></div>
                    <button type="button" class="txtbtn" x-on:click="close()">Cancel</button>
                </div>
                <label class="search"><x-ui.icon name="search" /><input type="search" x-ref="q" wire:model.live.debounce.150ms="addQ" placeholder="Search the library" aria-label="Search the library" enterkeyhint="done" autocomplete="off" x-on:keydown.enter.prevent="enterPick()"></label>
                <div class="pkchips" x-show="sel.length" x-cloak>
                    <template x-for="id in sel" :key="id">
                        <button type="button" x-on:mousedown.prevent x-on:click="toggle(id)" :aria-label="'Untick ' + names[id]"><span x-text="names[id]"></span><x-ui.icon name="close" :size="13" /></button>
                    </template>
                </div>
                <div class="pick" x-ref="list">
                    @forelse ($candidates as $letter => $group)
                        <div class="pk-lh" wire:key="cl-{{ $letter }}">{{ $letter }}</div>
                        @foreach ($group as $c)
                            {{-- mousedown.prevent: tapping a song keeps the keyboard up, so you can search again right away --}}
                            <button type="button" wire:key="cand-{{ $c->id }}" data-id="{{ $c->id }}" data-title="{{ $c->title }}" :class="{ on: sel.includes({{ $c->id }}) }"
                                    x-on:mousedown.prevent x-on:click="toggle({{ $c->id }}, @js($c->title))" :aria-pressed="sel.includes({{ $c->id }}) ? 'true' : 'false'">
                                <x-ui.art :title="$c->title" />
                                <span class="m"><span class="tx"><b>{{ $c->title }}</b><span>{{ $c->artist }}</span></span>
                                <span class="tick" aria-hidden="true"><x-ui.icon name="check" :size="15" /></span></span>
                            </button>
                        @endforeach
                    @empty
                        <x-ui.empty icon="search" title="Nothing to add" text="Every match is already in this setlist." />
                    @endforelse
                </div>
                <div class="pkft">
                    <button type="button" class="btn acc" style="margin:0;width:100%" :disabled="!sel.length" x-on:mousedown.prevent
                        x-on:click="$wire.addSongs({{ $current?->id ?? 0 }}, sel).then(() => close())"
                        x-text="sel.length ? 'Add ' + sel.length + (sel.length === 1 ? ' song' : ' songs') : 'Pick songs to add'">Pick songs to add</button>
                </div>
            </div>
        </div>
    @endcan
</div>
