<x-layouts.app title="Live · band member" :tabs="false">
    <div class="livepg">
        <div class="chrome glass live-nav">
            <div class="nav">
                <a href="{{ route('songs.show', 'amazing-grace') }}" class="ib sm" aria-label="Back"><x-ui.icon name="chl" /></a>
                <div class="tt"><b>{{ $title }}</b><span>Sunday service · song 2 of 4</span></div>
                <span class="live" id="fwLive"><span class="dot"></span>LIVE</span>
            </div>
        </div>

        @include('live._chart')

        <div class="dock glass fdock" id="fwDock">
            <span class="av fon">AN</span>
            <div class="fx fon"><b id="fwState">Following Ana</b><span id="fwWhere">Now on Chorus</span></div>
            <div class="stp foff">
                <button type="button" aria-label="Key down" data-toast="Key changes in live mode come later (scaffold)"><x-ui.icon name="minus" /></button>
                <div class="v"><small>Key</small><b>G</b></div>
                <button type="button" aria-label="Key up" data-toast="Key changes in live mode come later (scaffold)"><x-ui.icon name="plus" /></button>
            </div>
            <div class="stp foff">
                <button type="button" aria-label="Capo down" data-toast="Capo changes in live mode come later (scaffold)"><x-ui.icon name="minus" /></button>
                <div class="v"><small>Capo</small><b>0</b></div>
                <button type="button" aria-label="Capo up" data-toast="Capo changes in live mode come later (scaffold)"><x-ui.icon name="plus" /></button>
            </div>
            <button type="button" class="leave" id="fwLeave">Leave</button>
        </div>
    </div>
    <script>document.addEventListener('DOMContentLoaded', () => window.initLive({ role: 'follower' }));</script>
</x-layouts.app>
