@props(['title' => 'Agape Psalms', 'tabs' => true, 'active' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0A0A0C">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>{{ $title }} · Agape Psalms</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/img/icon-192.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
    @include('partials.icons')

    <div class="app {{ $tabs ? '' : 'bare' }}">
        {{ $slot }}
    </div>

    @if ($tabs)
        <nav class="tabbar glass" aria-label="Main">
            <a href="{{ route('library') }}" @class(['on' => $active === 'library'])>
                <svg class="i"><use href="#lib"/></svg>Library
            </a>
            <a href="{{ route('setlists') }}" @class(['on' => $active === 'setlists'])>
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
