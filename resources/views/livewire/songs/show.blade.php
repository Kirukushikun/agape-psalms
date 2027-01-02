<div x-data="{
        scrolling: false, raf: null,
        // wire:navigate swaps the page out: stop autoscroll so it doesn't carry on scrolling the next page
        destroy() { this.scrolling = false; cancelAnimationFrame(this.raf) },
        toggleScroll() {
            this.scrolling = !this.scrolling;
            // while scrolling, the line at reading height (a third down the screen) gets the lime marker
            const mark = () => {
                const y = innerHeight / 3, lines = [...document.querySelectorAll('.ln')];
                const now = lines.find((l) => { const r = l.getBoundingClientRect(); return r.top <= y && r.bottom >= y; });
                lines.forEach((l) => l.classList.toggle('now', l === now));
            };
            const step = () => { if (!this.scrolling) { document.querySelectorAll('.ln.now').forEach((l) => l.classList.remove('now')); return; } window.scrollBy(0, 0.6); mark(); this.raf = requestAnimationFrame(step) };
            if (this.scrolling) this.raf = requestAnimationFrame(step); else { cancelAnimationFrame(this.raf); document.querySelectorAll('.ln.now').forEach((l) => l.classList.remove('now')); }
        }
     }"
     x-on:wheel.window="scrolling = false" x-on:touchstart.window.passive="scrolling = false"
     data-watch="{{ \App\Support\Revisions::attr(['song:'.$song->id]) }}" data-watch-home="{{ route('library') }}">

    <div class="chrome glass">
        <div class="nav">
            <a href="{{ route('library') }}" wire:navigate class="ib sm" aria-label="Back"><x-ui.icon name="chl" /></a>
            <div class="tt"></div>
            @can('lead-live')
                <form method="post" action="{{ route('live.start') }}" style="display:contents">@csrf<input type="hidden" name="song" value="{{ $slug }}"><button type="submit" class="golive"><span class="dot"></span><span class="gl-go">Go live</span><span class="gl-join">Join live</span></button></form>
            @else
                <a href="{{ route('live') }}" class="golive joinonly"><span class="dot"></span>Join live</a>
            @endcan
            <button type="button" class="ib sm" :class="{ on: scrolling }" aria-label="Auto-scroll" x-on:click="toggleScroll()"><x-ui.icon name="scroll" /></button>
            @can('edit-songs')
                <a href="{{ route('songs.edit', $slug) }}" class="ib sm" aria-label="Edit"><x-ui.icon name="edit" /></a>
            @endcan
            <button type="button" class="ib sm" aria-label="More" data-sheet="menu"><x-ui.icon name="more" /></button>
        </div>
    </div>

    <div class="ctitle"><h1>{{ $song->title }}</h1><p>{{ $song->artist }}@if ($whoName)<span class="lk"> · {{ $whoName }}'s key</span>@endif</p></div>

    <div @class(['chart', 'has-rail' => count($sections) > 1])>
        <x-chart :sections="$sections" />
    </div>

    <x-chart-rail :sections="$sections" />

    {{-- Key, capo and practice: a small stack on the right; tap Key or Capo to open the full controls.
         Open, tapping the key itself shows every key to jump to. --}}
    <div class="dock kdock glass" :class="{ open: dock }" x-data="quickKey" x-on:click.outside="dock = false" x-on:keydown.escape.window="dock = false"
         data-key="{{ $key }}" data-capo="{{ $capo }}" data-original="{{ $song->key }}">
        <div class="stp">
            <button type="button" class="pm" x-on:click="keyBy(-1)" aria-label="Key down"><x-ui.icon name="minus" /></button>
            <button type="button" class="v" x-on:click="dock ? $dispatch('open-sheet', { name: 'keyjump' }) : dock = true" :aria-label="dock ? 'Choose a key' : 'Key {{ $key }}. Tap for key and capo'"><small>Key</small><b class="kv">{{ $key }}</b><i class="kdd" aria-hidden="true"></i></button>
            <button type="button" class="pm" x-on:click="keyBy(1)" aria-label="Key up"><x-ui.icon name="plus" /></button>
        </div>
        <div class="stp">
            <button type="button" class="pm" x-on:click="capoBy(-1)" aria-label="Capo down"><x-ui.icon name="minus" /></button>
            <button type="button" class="v" x-on:click="dock = true" aria-label="Capo {{ $capo }}. Tap for key and capo"><small>Capo</small><b class="cv">{{ $capo }}</b></button>
            <button type="button" class="pm" x-on:click="capoBy(1)" aria-label="Capo up"><x-ui.icon name="plus" /></button>
        </div>
        @if ($versions->isNotEmpty())
            <button type="button" class="pp" data-sheet="versions" aria-label="Practice"><x-ui.icon name="wave" /><span>Practice</span></button>
        @else
            <button type="button" class="pp" aria-disabled="true" aria-label="Practice" style="opacity:.4" x-on:click="window.toast('No practice tracks yet. Use ⋯ then Request practice tracks.')"><x-ui.icon name="wave" /><span>Practice</span></button>
        @endif
    </div>

    {{-- every key, to jump straight to one --}}
    <x-ui.sheet name="keyjump" title="Key" sub="Written in {{ $song->key }}">
        <div class="kgrid">
            @foreach (\App\Services\Chords::keyChoices($song->key) as $k)
                <button type="button" wire:key="key-{{ $k }}" data-k="{{ $k }}" @class(['on' => $k === $key]) x-on:click="$dispatch('qk-pick', '{{ $k }}'); setTimeout(() => $dispatch('close-sheet'), 180)">
                    {{ $k }}@if ($k === $song->key)<small>Original</small>@endif
                </button>
            @endforeach
        </div>
    </x-ui.sheet>

    {{-- ⋯ menu --}}
    <x-ui.sheet name="menu">
        <div class="row" style="gap:12px;margin-bottom:10px">
            <x-ui.art :title="$song->title" :size="44" />
            <div><h4>{{ $song->title }}</h4><div class="sub">{{ $song->artist }} · original key {{ $song->key }}</div></div>
        </div>
        <div class="menu">
            <button type="button" x-on:click="$dispatch('close-sheet'); $dispatch('open-sheet', { name: 'keys' })">
                <span class="mi" style="--c:#C9F36A"><x-ui.icon name="user" /></span>
                <span class="tx"><b>Leader keys</b><span>{{ $leaders ? collect($leaders)->map(fn ($l) => $l['name'].' '.$l['key'])->implode(' · ') : 'No leader keys yet' }}</span></span><x-ui.icon name="chr" class="ch" />
            </button>
            @can('edit-setlists')
                <button type="button" x-on:click="$dispatch('close-sheet'); $dispatch('open-sheet', { name: 'addset' })"><span class="mi" style="--c:#7CC4FF"><x-ui.icon name="list" /></span><span class="tx"><b>Add to setlist</b></span><x-ui.icon name="chr" class="ch" /></button>
            @endcan
            <a href="{{ route('tracks.new', ['title' => $song->title]) }}" style="display:flex;align-items:center;gap:14px;padding:12px 14px;border-bottom:1px solid var(--line);color:inherit;text-decoration:none"><span class="mi" style="--c:#B49CFF"><x-ui.icon name="wave" /></span><span class="tx"><b>Request practice tracks</b><span>The church PC splits it into stems</span></span><x-ui.icon name="chr" class="ch" /></a>
            @can('reference-tracks')
                <button type="button" x-on:click="$dispatch('close-sheet'); $dispatch('open-sheet', { name: 'refs' })"><span class="mi" style="--c:#B49CFF"><x-ui.icon name="link" /></span><span class="tx"><b>Give reference</b><span>{{ $versions->count() ? $versions->count().' practice '.str('track')->plural($versions->count()).' linked' : 'Point this chart at its practice tracks' }}</span></span><x-ui.icon name="chr" class="ch" /></button>
            @endcan
            @can('edit-songs')
                <button type="button" wire:click="openArrangement"><span class="mi" style="--c:#FF7A7A"><x-ui.icon name="list" /></span><span class="tx"><b>Sung order</b><span>The section buttons in live mode</span></span><x-ui.icon name="chr" class="ch" /></button>
            @endcan
            <a href="https://www.ultimate-guitar.com/search.php?search_type=title&value={{ urlencode($song->title) }}" target="_blank" rel="noopener noreferrer" style="display:flex;align-items:center;gap:14px;padding:12px 14px;border-bottom:1px solid var(--line);color:inherit;text-decoration:none">
                <span class="mi" style="--c:#FFC46B"><x-ui.icon name="search" /></span><span class="tx"><b>Search on Ultimate Guitar</b><span>Opens in a new tab</span></span><x-ui.icon name="link" class="ch" />
            </a>
            <a href="{{ route('songs.export', $slug) }}" style="display:flex;align-items:center;gap:14px;padding:12px 14px;border-bottom:1px solid var(--line);color:inherit;text-decoration:none"><span class="mi" style="--c:#6BF0C8"><x-ui.icon name="doc" /></span><span class="tx"><b>Export ChordPro</b><span>Downloads a .pro file</span></span><x-ui.icon name="chr" class="ch" /></a>
            @can('edit-songs')
                <button type="button" class="del" wire:click="delete" data-confirm="Delete {{ $song->title }} for everyone? This can't be undone."><span class="mi" style="--c:#FF7A7A"><x-ui.icon name="trash" /></span><span class="tx"><b>Delete song</b></span></button>
            @endcan
        </div>
    </x-ui.sheet>

    {{-- 02b Leader keys --}}
    <x-ui.sheet name="keys">
        <div class="row" style="justify-content:space-between;align-items:flex-start">
            <div><h4>Leader keys</h4><div class="sub">Each song leader's key for {{ $song->title }}</div></div>
            <button type="button" class="ib sm" aria-label="Close" x-on:click="$dispatch('close-sheet')"><x-ui.icon name="close" /></button>
        </div>
        <div class="lead">
            <button type="button" @class(['on' => $who === '']) wire:click="useLeader('')" x-on:click="setTimeout(() => $dispatch('close-sheet'), 260)">
                <span class="av" style="background:#33333B"><x-ui.icon name="music" :size="18" /></span>
                <span class="tx"><b>Original</b><span>As written</span></span><span class="kp">{{ $song->key }}</span>
            </button>
            @foreach ($leaders as $l)
                <div class="lrow" wire:key="leader-{{ $l['id'] }}">
                    <button type="button" @class(['on' => $who === $l['id']]) wire:click="useLeader('{{ $l['id'] }}')" x-on:click="setTimeout(() => $dispatch('close-sheet'), 260)">
                        <span class="av" style="background:linear-gradient(140deg,{{ $l['from'] }},{{ $l['to'] }})">{{ strtoupper(substr($l['name'], 0, 2)) }}</span>
                        <span class="tx"><b>{{ $l['name'] }}</b><span>{{ $l['used'] }}</span></span><span class="kp">{{ $l['key'] }}</span>
                    </button>
                    @can('edit-songs')
                        <button type="button" class="rm" aria-label="Remove {{ $l['name'] }}'s key" wire:click="removeLeaderKey({{ $l['id'] }})"
                                data-confirm="Take {{ $l['name'] }}'s key ({{ $l['key'] }}) off this song?" data-confirm-ok="Remove"><x-ui.icon name="close" /></button>
                    @endcan
                </div>
            @endforeach
        </div>
        @if ($leaders === [])
            <p class="note">No leader keys yet.@can('edit-songs') Set one below.@endcan</p>
        @endif
        @can('edit-songs')
            <div class="lbl" style="margin-top:16px">Set a leader's key</div>
            <div class="row" style="gap:8px;margin-top:6px;align-items:stretch">
                <div class="field" style="flex:1;min-width:0;margin:0">
                    <select wire:model="assignTo" aria-label="Who leads it" style="width:100%;background:none;border:0;color:inherit;font:inherit;color-scheme:dark">
                        <option value="0">Who leads it?</option>
                        @foreach ($assignable as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}{{ $p->id === auth()->id() ? ' (you)' : '' }} · {{ $p->role->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" style="flex:0 0 84px;margin:0">
                    <select wire:model="assignAs" aria-label="In which key" style="width:100%;background:none;border:0;color:inherit;font:inherit;font-weight:700;color-scheme:dark">
                        @foreach ($keyChoices as $k)
                            <option value="{{ $k }}">{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <button type="button" class="btn acc" style="margin-top:10px" wire:click="assignKey"><x-ui.icon name="check" />Save leader key</button>
        @endcan
        <p class="note">Everyone sees these keys. Tap one to show the song in that key; setlists use it when you pick who's leading.</p>
    </x-ui.sheet>

    {{-- Practice: which version --}}
    @if ($versions->isNotEmpty())
    <x-ui.sheet name="versions" title="Practice" sub="Pick the version to practise with">
        <div class="lead">
            @foreach ($versions as $v)
                <a href="{{ route('practice', $v) }}" wire:key="ver-{{ $v->id }}" style="display:flex;align-items:center;gap:14px;padding:12px 14px;border-bottom:1px solid var(--line);color:inherit;text-decoration:none">
                    <span class="av" style="background:#33333B"><x-ui.icon name="wave" :size="18" /></span>
                    <span class="tx"><b>{{ $v->title }}</b><span>{{ $v->artist ?: 'Practice track' }} @if ($v->detected_key) · {{ $v->detected_key }}@endif @if ($v->tempo_bpm) · {{ $v->tempo_bpm }} BPM @endif</span></span>
                    <x-ui.icon name="chr" class="ch" />
                </a>
            @endforeach
        </div>
    </x-ui.sheet>
    @endif

    @can('reference-tracks')
        <x-ui.sheet name="refs" title="Give reference" sub="Tap a track to link it to {{ $song->title }}, tap again to unlink">
            <div class="lead">
                @forelse ($pool as $t)
                    <button type="button" wire:key="ref-{{ $t->id }}" wire:click="toggleReference({{ $t->id }})">
                        <span class="av" style="background:{{ $t->songs->contains('id', $song->id) ? 'var(--acc)' : '#33333B' }};color:{{ $t->songs->contains('id', $song->id) ? 'var(--accInk)' : 'inherit' }}"><x-ui.icon name="{{ $t->songs->contains('id', $song->id) ? 'check' : 'wave' }}" :size="18" /></span>
                        <span class="tx"><b>{{ $t->title }}</b><span>{{ $t->status->value === 'ready' ? 'Ready' : 'Not ready yet' }} @if ($t->songs->where('id', '!=', $song->id)->isNotEmpty()) · also on {{ $t->songs->where('id', '!=', $song->id)->pluck('title')->implode(', ') }}@endif</span></span>
                    </button>
                @empty
                    <x-ui.empty icon="wave" title="No tracks yet" text="Request practice tracks first, then link them here." />
                @endforelse
            </div>
        </x-ui.sheet>
    @endcan

    @can('edit-setlists')
        <x-ui.sheet name="addset" title="Add to setlist" sub="{{ $song->title }} goes at the end">
            <div class="lead">
                @forelse ($upcoming as $sl)
                    <button type="button" wire:key="addset-{{ $sl->id }}" wire:click="addToSetlist({{ $sl->id }})">
                        <span class="av" style="background:#33333B"><x-ui.icon name="list" :size="18" /></span>
                        <span class="tx"><b>{{ $sl->name }}</b><span>{{ $sl->service_date->format('D j M') }}</span></span>
                    </button>
                @empty
                    <x-ui.empty icon="list" title="No upcoming setlists" text="Make one on the Setlists tab first." />
                @endforelse
            </div>
        </x-ui.sheet>
    @endcan

    @can('edit-songs')
        <x-ui.sheet name="order" title="Sung order" sub="The buttons the operator taps in live mode. A chorus can repeat.">
            <div class="tlab" style="margin-top:8px">In this order</div>
            <div class="row" style="flex-wrap:wrap;gap:8px;margin-bottom:14px">
                @foreach ($arr as $at => $place)
                    <button type="button" wire:key="arr-{{ $at }}-{{ $place }}" class="pill" wire:click="arrRemove({{ $at }})" aria-label="Remove {{ $chart[$place]['label'] ?? '' }}">{{ $codes[$place] ?? '?' }} <x-ui.icon name="close" :size="14" /></button>
                @endforeach
            </div>
            <div class="tlab">Tap to add</div>
            <div class="row" style="flex-wrap:wrap;gap:8px">
                @foreach ($chart as $place => $c)
                    <button type="button" class="pill acc" wire:key="add-{{ $place }}" wire:click="arrAdd({{ $place }})" aria-label="Add {{ $c['label'] }}">+ {{ $c['label'] }}</button>
                @endforeach
            </div>
            <div class="row" style="margin-top:18px;gap:8px">
                <button type="button" class="btn" style="margin-top:0;flex:1" wire:click="$set('arr', {{ json_encode(array_keys($chart)) }})">Chart order</button>
                <button type="button" class="btn acc" style="margin-top:0;flex:1" wire:click="arrSave">Save</button>
            </div>
        </x-ui.sheet>
    @endcan
</div>
