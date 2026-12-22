<div>
    <div class="lt">
        <div>
            <div class="eyebrow"><span class="wm" role="img" aria-label="Agape Psalms" style="height:12px;opacity:.85"></span></div>
            <h1>Library</h1>
        </div>
        <div class="row">
            <a href="{{ route('settings') }}" class="ib" aria-label="Profile"><x-ui.icon name="user" /></a>
            @can('edit-songs')
                <a href="{{ route('songs.new') }}" class="ib acc" aria-label="Add a song"><x-ui.icon name="plus" /></a>
            @endcan
        </div>
    </div>

    <label class="search">
        <x-ui.icon name="search" />
        <input type="search" wire:model.live.debounce.150ms="q" placeholder="Songs, artists or lyrics" aria-label="Search songs">
    </label>

    @if ($q === '' && $next)
        <div class="hero">
            <div class="k">Next up · {{ $next->service_date->format('D j M') }}</div>
            <h2>{{ $next->name }}</h2>
            <p>{{ $next->items->count() }} {{ $next->items->count() === 1 ? 'song' : 'songs' }} · about {{ max(1, (int) round($next->items->count() * 5.5)) }} min</p>
            <div class="foot">
                <div class="stack">
                    @foreach ($next->items->take(5) as $it)<x-ui.art :title="$it->song->title" />@endforeach
                </div>
                <a href="{{ route('setlists', ['s' => $next->id]) }}" class="pill acc">Open setlist<x-ui.icon name="chr" :size="16" /></a>
            </div>
        </div>
    @endif

    <x-ui.section-header title="All songs" :meta="$q === '' ? $total : $shown.' of '.$total" />
    <div>
        @forelse ($groups as $letter => $songs)
            <section data-l="{{ $letter }}" id="letter-{{ $letter }}">
                <div class="lh"><button type="button" data-sheet="az">{{ $letter }}</button></div>
                @foreach ($songs as $s)
                    <a class="song" href="{{ route('songs.show', $s['slug']) }}" wire:key="song-{{ $s['slug'] }}">
                        <x-ui.art :title="$s['title']" />
                        <div class="m">
                            <div class="tx"><b>{{ $s['title'] }}</b><span>{{ $s['artist'] }}</span></div>
                            <button type="button" class="more" aria-label="More for {{ $s['title'] }}" wire:click.prevent.stop="openMenu('{{ $s['slug'] }}')"><x-ui.icon name="more" /></button>
                        </div>
                    </a>
                @endforeach
            </section>
        @empty
            @if ($total === 0)
                <x-ui.empty icon="music" title="No songs yet" text="Add the first one with the + button." />
            @else
                <x-ui.empty icon="search" title="No songs match “{{ $q }}”" text="Try a title, an artist or a line from the song." />
            @endif
        @endforelse
    </div>

    {{-- Pick up where you left off: filled in from this phone's last practice (nothing is shown until there is one). --}}
    <a class="mini glass" id="miniLast" href="#" hidden wire:ignore>
        <span class="art" id="miniArt" style="width:44px;height:44px;border-radius:12px;display:grid;place-items:center;background:linear-gradient(140deg,#86EFAC,#15803D);font-weight:800"></span>
        <div style="flex:1;min-width:0"><b id="miniTitle"></b><span>Practice · pick up where you left off</span></div>
        <span class="ib sm" style="background:none" aria-hidden="true"><x-ui.icon name="play" /></span>
    </a>
    <script>
        (() => {
            try {
                const last = JSON.parse(localStorage.getItem('ap.lastPractice') || 'null'), el = document.getElementById('miniLast');
                if (!last || !el) return;
                el.href = last.url; el.hidden = false;
                document.getElementById('miniTitle').textContent = last.title;
                document.getElementById('miniArt').textContent = last.title.split(/\s+/).map((w) => w[0]).join('').slice(0, 2).toUpperCase();
            } catch (e) { /* no storage: no shortcut */ }
        })();
    </script>

    {{-- ⋯ on a row: the same actions as a song's own menu --}}
    <x-ui.sheet name="rowmenu">
        @if ($open)
            <div class="row" style="gap:12px;margin-bottom:10px">
                <x-ui.art :title="$open->title" :size="44" />
                <div><h4>{{ $open->title }}</h4><div class="sub">{{ $open->artist }} · original key {{ $open->key }}</div></div>
            </div>
            @if ($picking)
                <div class="lead" wire:key="menu-pick">
                    <div class="sub" style="margin-bottom:6px">{{ $open->title }} goes at the end of:</div>
                    @forelse ($upcoming as $sl)
                        <button type="button" wire:key="pick-{{ $sl->id }}" wire:click="addToSetlist({{ $sl->id }})">
                            <span class="av" style="background:#33333B"><x-ui.icon name="list" :size="18" /></span>
                            <span class="tx"><b>{{ $sl->name }}</b><span>{{ $sl->service_date->format('D j M') }}</span></span>
                        </button>
                    @empty
                        <x-ui.empty icon="list" title="No upcoming setlists" text="Make one on the Setlists tab first." />
                    @endforelse
                </div>
            @else
                <div class="menu" wire:key="menu-actions">
                    <a href="{{ route('songs.show', $open->slug) }}" style="display:flex;align-items:center;gap:14px;padding:12px 14px;border-bottom:1px solid var(--line);color:inherit;text-decoration:none"><span class="mi" style="--c:#C9F36A"><x-ui.icon name="doc" /></span><span class="tx"><b>Open chart</b></span><x-ui.icon name="chr" class="ch" /></a>
                    @can('edit-setlists')
                        <button type="button" wire:click="pickSetlist"><span class="mi" style="--c:#7CC4FF"><x-ui.icon name="list" /></span><span class="tx"><b>Add to setlist</b></span><x-ui.icon name="chr" class="ch" /></button>
                    @endcan
                    <a href="{{ route('tracks.new', ['title' => $open->title]) }}" style="display:flex;align-items:center;gap:14px;padding:12px 14px;border-bottom:1px solid var(--line);color:inherit;text-decoration:none"><span class="mi" style="--c:#B49CFF"><x-ui.icon name="wave" /></span><span class="tx"><b>Request practice tracks</b></span><x-ui.icon name="chr" class="ch" /></a>
                    <a href="{{ route('songs.export', $open->slug) }}" style="display:flex;align-items:center;gap:14px;padding:12px 14px;border-bottom:1px solid var(--line);color:inherit;text-decoration:none"><span class="mi" style="--c:#6BF0C8"><x-ui.icon name="doc" /></span><span class="tx"><b>Export ChordPro</b></span><x-ui.icon name="chr" class="ch" /></a>
                    @can('edit-songs')
                        <button type="button" class="del" wire:click="deleteSong" wire:confirm="Delete {{ $open->title }} for everyone? This can't be undone."><span class="mi" style="--c:#FF7A7A"><x-ui.icon name="trash" /></span><span class="tx"><b>Delete song</b></span></button>
                    @endcan
                </div>
            @endif
        @endif
    </x-ui.sheet>

    <x-ui.sheet name="az" title="Jump to" sub="Dimmed letters have no songs">
        <div class="azg">
            @foreach (range('A', 'Z') as $l)
                <button type="button" @class(['no' => ! in_array($l, $letters)])
                        x-on:click="$dispatch('close-sheet'); document.getElementById('letter-{{ $l }}')?.scrollIntoView({ behavior: 'smooth' })">{{ $l }}</button>
            @endforeach
        </div>
    </x-ui.sheet>
</div>
