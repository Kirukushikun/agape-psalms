{{-- Chord palette for a key: two rows, scrolls on the third. --}}
@props(['key' => 'G'])
@php
    $notes = ['C','C#','D','Eb','E','F','F#','G','Ab','A','Bb','B'];
    $i = array_search($key, $notes, true) ?: 0;
    $at = fn ($n) => $notes[($i + $n) % 12];
    $degrees = [[0,'', 'I'],[2,'m','ii'],[4,'m','iii'],[5,'','IV'],[7,'','V'],[9,'m','vi'],[7,'7','V7'],[2,'sus','sus'],[5,'/'.$at(0),'IV/I'],[0,'maj7','Imaj7']];
@endphp
<div {{ $attributes->class('pal') }} style="display:grid;grid-template-columns:repeat(5,1fr);gap:8px;max-height:132px;overflow-y:auto">
    @foreach ($degrees as [$n, $q, $role])
        <x-ui.chord-key :chord="$at($n).$q" :role="$role" />
    @endforeach
</div>
