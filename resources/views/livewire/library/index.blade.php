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
    <div style="padding:0 20px 6px">
        <div class="seg" role="group" aria-label="Group by">
            <button type="button" @class(['on' => $by === 'title']) wire:click="setBy('title')">Title</button>
            <button type="button" @class(['on' => $by === 'artist']) wire:click="setBy('artist')">Artist</button>
        </div>
    </div>

    <div>
        @forelse ($groups as $letter => $songs)
            <section data-l="{{ $letter }}" id="letter-{{ $letter }}">
                <div class="lh"><button type="button" data-sheet="az">{{ $letter }}</button></div>
                @foreach ($songs as $s)
                    <a class="song" href="{{ route('songs.show', $s['slug']) }}" wire:key="song-{{ $s['slug'] }}">
                        <x-ui.art :title="$s['title']" />
                        <div class="m">
                            <div class="tx"><b>{{ $s['title'] }}</b><span>{{ $s['artist'] }}</span></div>
                            <span class="more"><x-ui.icon name="more" /></span>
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

    <x-ui.sheet name="az" title="Jump to" sub="Dimmed letters have no songs">
        <div class="azg">
            @foreach (range('A', 'Z') as $l)
                <button type="button" @class(['no' => ! in_array($l, $letters)])
                        x-on:click="$dispatch('close-sheet'); document.getElementById('letter-{{ $l }}')?.scrollIntoView({ behavior: 'smooth' })">{{ $l }}</button>
            @endforeach
        </div>
    </x-ui.sheet>
</div>
