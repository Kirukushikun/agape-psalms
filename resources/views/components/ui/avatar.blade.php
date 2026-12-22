{{-- Initials in a coloured circle. --}}
@props(['name', 'color' => '#4B6CB7', 'size' => 44])
<span {{ $attributes->class('bav') }} style="background:{{ $color }};width:{{ $size }}px;height:{{ $size }}px;font-size:{{ round($size * .32) }}px">{{ str_contains(trim($name), ' ') ? collect(explode(' ', trim($name)))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') : mb_strtoupper(mb_substr($name, 0, 2)) }}</span>
