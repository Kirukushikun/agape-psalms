{{-- The section rail: every section of a chart down the right side; tap one to jump to it, the one being read is lit.
     Expects the chart inside a .chart element on the page. --}}
@props(['sections'])
@if (count($sections) > 1)
    @php
        $railCode = function (string $name): string {
            if (preg_match('/^Verse\s*(\d*)/i', $name, $m)) return 'V'.$m[1];
            return match (strtolower($name)) { 'chorus' => 'C', 'pre-chorus' => 'PC', 'bridge' => 'B', 'intro' => 'In', 'outro' => 'Out', 'tag' => 'T', 'solo' => 'So', default => mb_substr($name, 0, 2) };
        };
        $railColor = fn (string $name) => match (true) {
            str_starts_with(strtolower($name), 'verse') => '#C9F36A', strtolower($name) === 'chorus' => '#7CC4FF', strtolower($name) === 'pre-chorus' => '#FFC46B',
            strtolower($name) === 'bridge' => '#B49CFF', strtolower($name) === 'solo' => '#FF9CC8', strtolower($name) === 'tag' => '#6BF0C8', default => '#A0A0AB',
        };
    @endphp
    <nav class="srail" aria-label="Jump to a section" x-data="{
            at: 0, hold: 0,
            fit() { const d = document.querySelector('.kdock:not(.open)'); if (!d) return; const t = d.getBoundingClientRect().top; $el.style.bottom = (innerHeight - t + 8) + 'px'; $el.style.maxHeight = Math.max(100, t - 8 - 72) + 'px' },
            track() {
                if (!document.contains($el) || Date.now() < this.hold) return;
                const secs = document.querySelectorAll('.chart .sec:not(.slghost *)'), end = innerHeight + scrollY >= document.documentElement.scrollHeight - 8;
                let a = 0;
                secs.forEach((s, i) => { const t = s.getBoundingClientRect().top; if (t <= innerHeight * 0.35 || (end && t < innerHeight * 0.85)) a = i });
                this.at = a;
            },
            jump(i) { const s = document.querySelectorAll('.chart .sec:not(.slghost *)')[i]; if (!s) return; this.at = i; this.hold = Date.now() + 900; window.scrollTo({ top: s.getBoundingClientRect().top + scrollY - 76, behavior: 'smooth' }) },
         }" x-init="fit(); track()" x-on:scroll.window.passive="track()" x-on:resize.window="fit(); track()">
        @foreach ($sections as $i => [$name])
            <button type="button" wire:key="rail-{{ $i }}" style="--c:{{ $railColor($name) }}" :class="{ on: at === {{ $i }} }" x-on:click="jump({{ $i }})" aria-label="{{ $name }}">{{ $railCode($name) }}</button>
        @endforeach
    </nav>
@endif
