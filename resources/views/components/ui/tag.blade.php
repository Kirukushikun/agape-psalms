{{-- Status tag. variant: default | acc | red | amber --}}
@props(['variant' => 'default', 'dot' => false])
<span {{ $attributes->class(['tag', $variant !== 'default' ? $variant : '']) }}>@if ($dot)<i class="dot"></i>@endif{{ $slot }}</span>
