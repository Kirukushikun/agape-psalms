{{-- Small info chip, e.g. "Key  G". --}}
@props(['label' => null])
<span {{ $attributes->class('chip') }}>@if ($label){{ $label }} @endif<b>{{ $slot }}</b></span>
