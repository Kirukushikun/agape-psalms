<x-layouts.app :title="$title" :tabs="$tabs ?? true" :active="$active ?? null">
    <div class="stub">
        <div class="eyebrow"><span class="wm" role="img" aria-label="Agape Psalms" style="height:12px;opacity:.85"></span></div>
        <h1>{{ $title }}</h1>
        <p>{{ $note }}</p>
        <span class="step">Mockup {{ $screen }} · scaffold {{ $step }}</span>
    </div>
</x-layouts.app>
