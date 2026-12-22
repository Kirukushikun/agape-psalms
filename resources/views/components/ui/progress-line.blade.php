{{-- One dash per song; the current one is lime. --}}
@props(['count', 'current' => 0])
<div {{ $attributes->class('slbar') }} aria-hidden="true">@for ($i = 0; $i < $count; $i++)<i @class(['on' => $i === $current])></i>@endfor</div>
