<div>
    <div class="lt">
        <div><div class="eyebrow">Shared with the team</div><h1>Setlists</h1></div>
        <x-ui.icon-button icon="plus" label="New setlist" variant="acc" data-toast="New setlists aren't saved yet (scaffold)" />
    </div>

    <div style="padding:0 20px 16px">
        <div class="seg" role="tablist">
            <button type="button" role="tab" @class(['on' => $tab === 'upcoming']) wire:click="show('upcoming')">Upcoming</button>
            <button type="button" role="tab" @class(['on' => $tab === 'past']) wire:click="show('past')">Past</button>
        </div>
    </div>

    @if ($tab === 'past')
        <x-ui.empty icon="clock" title="No past setlists yet" text="Services you have already played will show up here." />
    @else
        <div class="card">
            <div class="top">
                <div class="date"><small>SUN</small><b>27</b><span>DEC</span></div>
                <div style="flex:1"><h2>Sunday service</h2><p>{{ count($songs) }} songs · about 22 min</p></div>
                <button type="button" class="ib sm" style="background:none;color:var(--t3)" aria-label="More" data-toast="Setlist options aren't built yet (scaffold)"><x-ui.icon name="more" /></button>
            </div>
            <div class="opt">
                <x-ui.icon name="cloud" style="color:var(--acc)" />
                <div class="tx"><b>Keep on this phone</b><span>Charts open without signal</span></div>
                <button type="button" @class(['sw', 'off' => ! $offline]) wire:click="toggleOffline" role="switch" aria-checked="{{ $offline ? 'true' : 'false' }}" aria-label="Keep on this phone"></button>
            </div>

            <div wire:sort="sortSong">
                @foreach ($songs as $i => [$title, $key, $artist])
                    <div class="ss" wire:key="ss-{{ $title }}" wire:sort:item="{{ $title }}">
                        <span class="n">{{ $i + 1 }}</span>
                        <x-ui.art :title="$title" />
                        <a class="tx" href="{{ route('setlists.show', [1, $i + 1]) }}"><b>{{ $title }}</b><span>{{ $artist }}</span></a>
                        <span class="key">{{ $key }}</span>
                        <span class="grip" wire:sort:handle aria-label="Drag to reorder"><x-ui.icon name="grip" :size="18" /></span>
                    </div>
                @endforeach
            </div>
            <button type="button" class="addrow" data-toast="Adding songs isn't saved yet (scaffold)"><x-ui.icon name="plus" />Add a song</button>
        </div>

        <x-ui.section-header title="Later" />
        <a class="card mini-card" href="{{ route('setlists.show', [2, 1]) }}">
            <div class="date"><small>WED</small><b>31</b><span>DEC</span></div>
            <div style="flex:1"><b style="font-size:17px;font-weight:600">New Year prayer night</b><div style="font-size:14px;color:var(--t2);margin-top:2px">4 songs · about 18 min</div></div>
            <x-ui.icon name="chr" style="color:var(--t3)" />
        </a>
        <a class="card mini-card" style="margin-top:12px" href="{{ route('setlists.show', [3, 1]) }}">
            <div class="date"><small>SUN</small><b>3</b><span>JAN</span></div>
            <div style="flex:1"><b style="font-size:17px;font-weight:600">First Sunday</b><div style="font-size:14px;color:var(--t2);margin-top:2px">Draft · 2 songs</div></div>
            <x-ui.icon name="chr" style="color:var(--t3)" />
        </a>
    @endif
</div>
