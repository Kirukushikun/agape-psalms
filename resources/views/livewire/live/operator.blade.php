<div class="livepg"
     x-data
     x-init="window.__liveSong = {{ $session->song_id }}; window.__liveOperator = {{ $session->operator_user_id }};
             initLive({ role: 'operator', wire: $wire, index: {{ $session->current_section }}, session: {{ $session->id }},
                        stateUrl: @js(route('live.state')), liveUrl: @js(route('live')), home: @js(route('library')) })">
    <div class="chrome glass live-nav">
        <div class="nav">
            <a href="{{ route('songs.show', $v['slug']) }}" class="ib sm" aria-label="Back to the chart"><x-ui.icon name="chl" /></a>
            <div class="tt"><b>{{ $v['title'] }}</b><span><span id="liveHere">0 here</span> · {{ $v['setlist'] ?? 'One song' }}@if ($v['total']) · song {{ $v['position'] + 1 }} of {{ $v['total'] }}@endif</span></div>
            @if ($v['total'] > 1)
                <button type="button" class="ib sm" aria-label="Previous song" x-on:click="$wire.song({{ ($v['position'] ?? 0) - 1 }})"><x-ui.icon name="chl" /></button>
                <button type="button" class="ib sm" aria-label="Next song" x-on:click="$wire.song({{ ($v['position'] ?? 0) + 1 }})"><x-ui.icon name="chr" /></button>
            @endif
            <span class="live"><span class="dot"></span>LIVE</span>
            <button type="button" class="txtbtn" style="color:var(--red);font-size:15px;font-weight:600;margin-left:4px" data-sheet="liveend">End</button>
        </div>
    </div>

    @include('livewire.live._chart')

    <div class="dock glass sdock" id="opDock">
        @foreach ($v['sections'] as $i => $s)
            <button type="button" class="sc" data-i="{{ $i }}" aria-label="{{ $s['name'] }}" wire:key="sc-{{ $i }}">{{ $s['code'] }}</button>
        @endforeach
    </div>

    <x-ui.sheet name="liveend" title="Live" sub="{{ $v['title'] }}">
        <button type="button" class="btn" style="margin-top:8px" data-sheet="livehand" x-on:click="$dispatch('close-sheet')"><x-ui.icon name="user" />Hand over to someone</button>
        <button type="button" class="btn" style="margin-top:10px;color:var(--red)" wire:click="end"><x-ui.icon name="close" />End live mode for everyone</button>
    </x-ui.sheet>

    <x-ui.sheet name="livehand" title="Hand over" sub="They become the operator. Your buttons stop working.">
        <div class="lead" style="max-height:50vh;overflow:auto">
            @foreach ($people as $p)
                <button type="button" wire:key="hand-{{ $p->id }}" wire:click="handOver({{ $p->id }})" wire:confirm="Hand live mode over to {{ $p->name }}?">
                    <span class="av" style="background:{{ $p->gradient() }}">{{ strtoupper(substr($p->name, 0, 2)) }}</span>
                    <span class="tx"><b>{{ $p->name }}</b><span>{{ $p->instrument }}</span></span>
                </button>
            @endforeach
        </div>
    </x-ui.sheet>
</div>
