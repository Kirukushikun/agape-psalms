<div x-data="setlistSwipe" data-base="/setlists/{{ $setlist->id }}"
     data-watch="{{ \App\Support\Revisions::attr($watch) }}" data-watch-home="{{ route('setlists') }}"
     x-on:pointerdown="down($event)" x-on:pointermove="move($event)" x-on:pointerup="up()" x-on:pointercancel="up()"
     style="touch-action:pan-y">

    <div class="chrome glass slchrome">
        <div class="nav">
            <a href="{{ route('setlists', ['s' => $setlist->id]) }}" wire:navigate class="ib sm" aria-label="Back to setlist"><x-ui.icon name="chl" /></a>
            <div class="tt"></div>
            @can('lead-live')
                <form method="post" action="{{ route('live.start') }}" style="display:contents">@csrf<input type="hidden" name="song" value="{{ $song['slug'] }}"><input type="hidden" name="setlist" value="{{ $setlist->id }}"><button type="submit" class="golive"><span class="dot"></span>Go live</button></form>
            @endcan
            <button type="button" class="ib sm" aria-label="Text size" data-toast="Text size is on the song chart (scaffold)"><x-ui.icon name="text" /></button>
            <button type="button" class="ib sm" aria-label="Auto-scroll" data-toast="Auto-scroll is on the song chart (scaffold)"><x-ui.icon name="scroll" /></button>
            @can('edit-songs')
                <a href="{{ route('songs.edit', $song['slug']) }}" class="ib sm" aria-label="Edit"><x-ui.icon name="edit" /></a>
            @endcan
            <button type="button" class="ib sm" aria-label="More" data-sheet="slmenu"><x-ui.icon name="more" /></button>
        </div>
        <x-ui.progress-line :count="$count" :current="$i" />
    </div>

    <div class="sltrack" x-ref="track" style="padding-bottom:170px">
        <div class="ctitle"><h1>{{ $song['title'] }}</h1><p>{{ $song['artist'] }}@if ($song['leader'])<span class="lk"> · {{ $song['leader'] }}'s key</span>@endif</p></div>

        <x-chart :sections="$sections" />

        @if ($next)
            @if ($transition)
                <div class="sec trsec">
                    <div class="sec-h">Transition<button type="button" class="pen" data-tropen aria-label="Edit transition" x-on:click="if (!dragged) $wire.openTransition()"><x-ui.icon name="edit" /></button></div>
                    <div class="trline">@foreach ($transition['chords'] as $c)<span>{{ $c }}</span>@if (! $loop->last)<i>-</i>@endif @endforeach</div>
                    <div class="trto">into <b>{{ $next['title'] }}</b> · {{ $transition['into'] }}</div>
                    @if ($transition['lost'])<div class="trwarn">{{ $next['title'] }} has no {{ $transition['saved']['into'] }}, so this lands on {{ $transition['into'] }}.</div>@endif
                    @if ($transition['stale'])<div class="trwarn">Written for {{ $transition['saved']['forTitle'] }} in {{ $transition['saved']['forKey'] }}. Check it still fits.</div>@endif
                </div>
            @else
                <button type="button" class="sec addtr" data-tropen x-on:click="if (!dragged) $wire.openTransition()">
                    <div class="sec-h"><x-ui.icon name="plus" />Add transition</div>
                </button>
            @endif
        @endif
    </div>

    <div class="peek l" x-ref="peekL"><x-ui.icon name="chl" /><span>{{ $prev['title'] ?? '' }}</span></div>
    <div class="peek r" x-ref="peekR"><x-ui.icon name="chr" /><span>{{ $next['title'] ?? '' }}</span></div>

    @if ($next)
        <button type="button" class="upnext glass" x-on:click="go($wire.i + 1, -1)">Next · <b>{{ $next['title'] }}</b><x-ui.icon name="chr" /></button>
    @else
        <button type="button" class="upnext glass">Last song in the setlist</button>
    @endif

    <div class="dock glass">
        <div class="stp">
            <button type="button" aria-label="Key down" wire:click="keyDown"><x-ui.icon name="minus" /></button>
            <div class="v"><small>Key</small><b id="slKey">{{ $song['key'] }}</b></div>
            <button type="button" aria-label="Key up" wire:click="keyUp"><x-ui.icon name="plus" /></button>
        </div>
        <div class="stp">
            <button type="button" aria-label="Capo down" wire:click="capoDown"><x-ui.icon name="minus" /></button>
            <div class="v"><small>Capo</small><b>{{ $capo }}</b></div>
            <button type="button" aria-label="Capo up" wire:click="capoUp"><x-ui.icon name="plus" /></button>
        </div>
        <a href="{{ route('practice', $song['slug']) }}" class="pp"><x-ui.icon name="wave" />Practice</a>
    </div>

    {{-- the transition sheet --}}
    <x-ui.sheet name="trn">
        @if ($draftView && $next)
            @php($r = $draftView)
            <div class="row" style="justify-content:space-between;align-items:flex-start">
                <div><h4>Transition</h4><div class="sub">{{ $song['title'] }} → {{ $next['title'] }} · key {{ $next['key'] }}</div></div>
                <button type="button" class="ib sm" aria-label="Close" x-on:click="$dispatch('close-sheet')"><x-ui.icon name="close" /></button>
            </div>

            <div class="tft">
                <button type="button" @class(['on' => $draft['pick']]) wire:click="togglePick"><small>From</small><b>{{ $r['from'] }}</b><span>{{ $draft['from'] ? 'Picked' : 'Last chord' }}</span></button>
                <x-ui.icon name="chr" class="ar" />
                <div class="tinto"><small>Into</small><b>{{ $r['to'] }}</b><span>First chord of {{ $r['into'] }}</span></div>
            </div>

            @if ($draft['pick'])
                <div class="tpick">
                    @foreach ($diatonic as $c)
                        <button type="button" @class(['on' => $c === $r['from']]) wire:click="pickFrom('{{ $c }}')">{{ $c }}@if ($c === $last) <em>last</em>@endif</button>
                    @endforeach
                </div>
            @endif

            <div class="tlab">Start {{ $next['title'] }} at</div>
            <div class="tsecs">
                @foreach ($next['sections'] as $k => [$name, $lines])
                    <button type="button" @class(['on' => $name === $r['into']]) wire:click="setInto('{{ $name }}')">{{ $name }} <em>{{ \App\Services\TransitionResolver::firstChord($next, $k) }}</em></button>
                @endforeach
            </div>

            <div class="tlab">Chords</div>
            <div class="tsug">
                @foreach ($styles as [$id, $label, $hint])
                    <button type="button" @class(['on' => $draft['style'] === $id]) wire:click="setStyle('{{ $id }}')">
                        <span class="rd"></span>
                        <span class="tx"><b>{{ $label }}</b><span>{{ $hint }}</span></span>
                        <span class="tcp">{!! implode('<i>-</i>', array_map('e', \App\Services\TransitionResolver::suggest($r['from'], $r['to'], $id, $next['key']))) !!}</span>
                    </button>
                @endforeach
                <button type="button" @class(['on' => $draft['style'] === 'custom']) wire:click="setStyle('custom')">
                    <span class="rd"></span>
                    <span class="tx"><b>Your own</b>
                        @if ($draft['style'] === 'custom')
                            <input wire:model="draft.custom" placeholder="e.g. D - Bm - A/C# - G" spellcheck="false" autocomplete="off" x-on:click.stop x-on:keydown.enter.prevent="$wire.saveTransition()">
                        @else
                            <span>Type the chords you play. These stay fixed if the next song changes.</span>
                        @endif
                    </span>
                </button>
            </div>

            @if ($r['stale'])
                <div class="trwarn" style="margin-top:10px">Your chords were written for {{ $draft['forTitle'] }} in {{ $draft['forKey'] }}. The next song is now {{ $next['title'] }} in {{ $next['key'] }}.</div>
            @endif

            <div class="row" style="margin-top:14px;gap:8px">
                @if ($transition)
                    <button type="button" class="btn" style="flex:0 0 auto;width:auto;margin-top:0;padding:0 16px;color:var(--red)" aria-label="Remove transition" wire:click="removeTransition"><x-ui.icon name="trash" /></button>
                @endif
                <button type="button" class="btn acc" style="margin-top:0" wire:click="saveTransition"><x-ui.icon name="check" />Save transition</button>
            </div>
        @endif
    </x-ui.sheet>

    {{-- ⋯ menu: who is leading, remove --}}
    <x-ui.sheet name="slmenu" title="{{ $song['title'] }}" sub="Played in {{ $song['key'] }}{{ $song['key'] !== $song['original'] ? ' · written in '.$song['original'] : '' }}">
        <div class="tlab" style="margin-top:6px">Who is leading?</div>
        <div class="lead">
            <button type="button" @class(['on' => ! $leaderId]) @can('edit-setlists') wire:click="useLeader(0)" @else data-toast="Only an editor can choose the leader" @endcan>
                <span class="av" style="background:#33333B"><x-ui.icon name="music" :size="18" /></span>
                <span class="tx"><b>Original key</b><span>As written</span></span><span class="kp">{{ $song['original'] }}</span>
            </button>
            @foreach ($leaders as $l)
                <button type="button" wire:key="sl-leader-{{ $l->user_id }}" @class(['on' => $leaderId === $l->user_id]) @can('edit-setlists') wire:click="useLeader({{ $l->user_id }})" @else data-toast="Only an editor can choose the leader" @endcan>
                    <span class="av" style="background:{{ $l->user->gradient() }}">{{ strtoupper(substr($l->user->name, 0, 2)) }}</span>
                    <span class="tx"><b>{{ $l->user->name }}</b><span>{{ $l->last_used_at ? 'Used '.$l->last_used_at->format('j M') : 'Not used yet' }}</span></span><span class="kp">{{ $l->key }}</span>
                </button>
            @endforeach
        </div>
        @can('edit-setlists')
            <button type="button" class="btn" style="color:var(--red);margin-top:14px" wire:click="removeFromSetlist" data-confirm="Take {{ $song['title'] }} out of this setlist?"><x-ui.icon name="trash" />Remove from setlist</button>
        @endcan
    </x-ui.sheet>
</div>
