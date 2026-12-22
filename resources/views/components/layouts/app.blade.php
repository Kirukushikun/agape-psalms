@props(['title' => 'Agape Psalms', 'tabs' => true, 'active' => null, 'live' => true])
@php($liveNow = auth()->check() && $live ? \App\Models\LiveSession::active()?->load('song', 'setlist') : null)
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0A0A0C">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth<meta name="live-channel" content="1"><meta name="user-id" content="{{ auth()->id() }}">@endauth
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>{{ $title }} · Agape Psalms</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/img/icon-192.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @auth
    {{-- Chrome starts loading an in-app page the moment a finger or mouse goes down on its link, so it is ready on release.
         Only at that moment (conservative), so what opens is never stale. Not Tracks (it needs its own isolated load
         for the splitter), live mode (joining is an action), or downloads. Browsers without this ignore it. --}}
    <script type="speculationrules">
    {
        "prerender": [{
            "where": { "and": [
                { "href_matches": "/*" },
                { "not": { "or": [
                    { "href_matches": "/tracks*" }, { "href_matches": "/live*" }, { "href_matches": "/songs/*/export*" }, { "href_matches": "/backup/*" },
                    { "href_matches": "/setlists/*/offline.json*" }, { "href_matches": "/sign-in*" }, { "href_matches": "/welcome*" }
                ] } },
                { "not": { "selector_matches": "[download], [target], [data-no-prerender], [wire\\:navigate]" } }
            ] },
            "eagerness": "conservative"
        }]
    }
    </script>
    @endauth
    @livewireStyles
</head>
<body>
    @include('partials.icons')

    <div class="app {{ $tabs ? '' : 'bare' }}">
        {{ $slot }}
    </div>

    @if (auth()->check() && $live)
        <a href="{{ route('live') }}" id="livePill" class="livepill glass" @if (! $liveNow) hidden @endif><span class="dot"></span><b>{{ $liveNow ? 'Live · '.($liveNow->setlist?->name ?? $liveNow->song->title) : 'Live now' }}</b><span>Join</span></a>
    @endif

    @if (session('toast'))
        <script>((f) => document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', f) : f())(() => window.whenShown(() => window.toast(@js(session('toast')))));</script>
    @endif

    @if ($tabs)
        <nav class="tabbar glass" aria-label="Main">
            {{-- Library, Setlists, People and Settings swap in place (wire:navigate). Not from Tracks: it is served
                 cross-origin isolated for the splitter, and leaving it must be a real page load. --}}
            <a href="{{ route('library') }}" @class(['on' => $active === 'library']) @if ($active !== 'tracks') wire:navigate @endif>
                <svg class="i"><use href="#lib"/></svg>Library
            </a>
            <a href="{{ route('setlists') }}" @class(['on' => $active === 'setlists']) @if ($active !== 'tracks') wire:navigate @endif>
                <svg class="i"><use href="#list"/></svg>Setlists
            </a>
            <a href="{{ route('tracks') }}" @class(['on' => $active === 'tracks'])>
                <svg class="i"><use href="#wave"/></svg>Tracks
            </a>
        </nav>
    @endif

    @livewireScripts
</body>
</html>
