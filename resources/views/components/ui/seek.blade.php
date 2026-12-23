{{-- Seek line cut into sections, widths by length, coloured by type.
     $sections = [[type, label, seconds], ...]; $position in seconds. Static here; dragging comes in Step 9. --}}
@props(['sections', 'position' => 0])
@php
    $colors = ['verse' => 'var(--sec-verse)', 'chorus' => 'var(--sec-chorus)', 'bridge' => 'var(--sec-bridge)', 'solo' => '#FF9CC8', 'intro' => 'var(--sec-intro)', 'outro' => 'var(--sec-intro)'];
    $total = max(collect($sections)->sum(2), 1);
    $start = 0;
@endphp
<div {{ $attributes->class('seek') }}>
    @foreach ($sections as [$type, $label, $secs])
        @php
            $p = max(0, min(1, ($position - $start) / $secs)) * 100;
            $now = $position >= $start && $position < $start + $secs;
            $start += $secs;
        @endphp
        <div class="sgm {{ $now ? 'on' : '' }}" style="flex:{{ $secs }};--c:{{ $colors[$type] ?? $colors['intro'] }};--p:{{ $p }}%"><i></i><span>{{ $label }}</span></div>
    @endforeach
    <span class="knob" style="left:{{ $position / $total * 100 }}%"></span>
</div>
