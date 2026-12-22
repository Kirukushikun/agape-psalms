{{-- Number pad. Emits `pin-key` ('0'-'9', 'x' = clear, 'b' = delete) on window. --}}
@php
    $letters = ['1' => '', '2' => 'ABC', '3' => 'DEF', '4' => 'GHI', '5' => 'JKL', '6' => 'MNO', '7' => 'PQRS', '8' => 'TUV', '9' => 'WXYZ'];
@endphp
<div {{ $attributes->class('pad') }} x-data>
    @foreach ($letters as $k => $l)
        <button type="button" x-on:click="$dispatch('pin-key', { key: '{{ $k }}' })">{{ $k }}<small>{!! $l ?: '&nbsp;' !!}</small></button>
    @endforeach
    <button type="button" class="ghost2" aria-label="Clear" x-on:click="$dispatch('pin-key', { key: 'x' })">Clear</button>
    <button type="button" x-on:click="$dispatch('pin-key', { key: '0' })">0</button>
    <button type="button" class="ghost2" aria-label="Delete" x-on:click="$dispatch('pin-key', { key: 'b' })"><x-ui.icon name="chl" /></button>
</div>
