@php($sec = $v['sections'][$session->current_section]['name'] ?? '')
<div class="livepg"
     x-data
     x-init="window.__liveSong = {{ $session->song_id }}; window.__liveOperator = {{ $session->operator_user_id }};
             initLive({ role: 'follower', wire: $wire, index: {{ $session->current_section }}, session: {{ $session->id }},
                        stateUrl: @js(route('live.state')), liveUrl: @js(route('live')), home: @js(route('library')) })">
    <div class="chrome glass live-nav">
        <div class="nav">
            <a href="{{ route('songs.show', $v['slug']) }}" class="ib sm" aria-label="Back to the chart"><x-ui.icon name="chl" /></a>
            <div class="tt"><b>{{ $v['title'] }}</b><span>{{ $v['setlist'] ?? 'One song' }}@if ($v['total']) · song {{ $v['position'] + 1 }} of {{ $v['total'] }}@endif</span></div>
            <span @class(['live', 'idle' => ! $following])><span class="dot"></span>LIVE</span>
            @can('manage-people')
                <button type="button" class="txtbtn" style="color:var(--red);font-size:15px;font-weight:600;margin-left:4px"
                        wire:click="endForEveryone" data-confirm="End live mode for everyone? {{ $operator->name }} started it." data-confirm-ok="End live">End</button>
            @endcan
        </div>
    </div>

    @include('livewire.live._chart')

    <div @class(['dock', 'glass', 'fdock', 'off' => ! $following])>
        <span class="av fon" style="background:{{ $operator->gradient() }}">{{ strtoupper(substr($operator->name, 0, 2)) }}</span>
        <div class="fx fon"><b>Following {{ $operator->name }}</b><span id="fwWhere">Now on {{ $sec }}</span></div>
        @if (! $following)
            <div class="fx" style="flex:0 1 auto"><span id="fwWhere" style="color:var(--t3)">Band is on {{ $sec }}</span></div>
            <div class="stp">
                <button type="button" aria-label="Key down" x-on:click="liveAct('keyDown')"><x-ui.icon name="minus" /></button>
                <div class="v"><small>Key</small><b>{{ $v['key'] }}</b></div>
                <button type="button" aria-label="Key up" x-on:click="liveAct('keyUp')"><x-ui.icon name="plus" /></button>
            </div>
            <div class="stp">
                <button type="button" aria-label="Capo down" x-on:click="liveAct('capoDown')"><x-ui.icon name="minus" /></button>
                <div class="v"><small>Capo</small><b>{{ $v['capo'] }}</b></div>
                <button type="button" aria-label="Capo up" x-on:click="liveAct('capoUp')"><x-ui.icon name="plus" /></button>
            </div>
        @endif
        <button type="button" class="leave" x-on:click="liveAct('{{ $following ? 'leave' : 'rejoin' }}')">{{ $following ? 'Leave' : 'Rejoin' }}</button>
    </div>
</div>
