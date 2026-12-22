<x-layouts.app title="Live" :tabs="false" :live="false">
    <div class="lt" style="padding-top:calc(14px + env(safe-area-inset-top))">
        <div class="row" style="gap:10px">
            <a href="{{ route('library') }}" class="ib sm" aria-label="Back"><x-ui.icon name="chl" /></a>
            <div><div class="eyebrow">Live</div><h1>Nobody is live</h1></div>
        </div>
    </div>
    <x-ui.empty icon="wave" title="Nothing is live right now" text="When someone starts live mode from a song, this page and a LIVE pill will take you to it." />
    <p style="text-align:center"><a href="{{ route('live') }}" class="pill">Check again</a></p>
</x-layouts.app>
