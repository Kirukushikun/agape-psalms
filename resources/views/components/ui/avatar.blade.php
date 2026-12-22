{{-- Initials in a coloured circle. --}}
@props(['name', 'color' => '#4B6CB7', 'size' => 44])
<span {{ $attributes->class('bav') }} style="background:{{ $color }};width:{{ $size }}px;height:{{ $size }}px;font-size:{{ round($size * .32) }}px">{{ collect(explode(' ', $name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') }}</span>
