<x-layouts.app title="Live · operator" :tabs="false">
    <div class="livepg">
        <div class="chrome glass live-nav">
            <div class="nav">
                <a href="{{ route('songs.show', 'amazing-grace') }}" class="ib sm" aria-label="Back"><x-ui.icon name="chl" /></a>
                <div class="tt"><b>{{ $title }}</b><span>5 following · Sunday service</span></div>
                <span class="live"><span class="dot"></span>LIVE</span>
                <a href="{{ route('songs.show', 'amazing-grace') }}" class="txtbtn" style="color:var(--red);font-size:15px;font-weight:600;margin-left:4px;text-decoration:none">End</a>
            </div>
        </div>

        @include('live._chart')

        <div class="dock glass sdock" id="opDock">
            @foreach ($sections as $i => $s)
                <button type="button" class="sc" data-i="{{ $i }}" aria-label="{{ $s['name'] }}">{{ $s['code'] }}</button>
            @endforeach
        </div>
    </div>
    <script>document.addEventListener('DOMContentLoaded', () => window.initLive({ role: 'operator' }));</script>
</x-layouts.app>
