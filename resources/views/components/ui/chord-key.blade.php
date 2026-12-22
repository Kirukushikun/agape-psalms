{{-- A palette button: the chord, with its role in the key underneath (I, IV, V...). --}}
@props(['chord', 'role' => null, 'on' => false])
<button type="button" {{ $attributes->class(['cb', 'on' => $on]) }} data-chord="{{ $chord }}">{{ $chord }}@if ($role)<small>{{ $role }}</small>@endif</button>
