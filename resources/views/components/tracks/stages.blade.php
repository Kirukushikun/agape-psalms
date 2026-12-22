{{-- The three stages of a split, drawn from the overall progress (0-100): 1 Get the audio, 2 Split, 3 Compress and save. --}}
@props(['pct' => 0])
@php
    $fills = [$pct / 5 * 100, ($pct - 5) / 72 * 100, ($pct - 77) / 23 * 100];
    $at = $pct < 5 ? 0 : ($pct < 77 ? 1 : 2);
@endphp
<div class="stages" data-stages>
    @foreach (['Get the audio', 'Split', 'Compress and save'] as $i => $name)
        <div @class(['stage', 'on' => $at === $i, 'done' => $at > $i])><div class="bar"><i style="width:{{ round(max(0, min(100, $fills[$i]))) }}%"></i></div><span>{{ $i + 1 }} · {{ $name }}</span></div>
    @endforeach
</div>
