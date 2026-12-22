@props(['name', 'size' => null])
<svg {{ $attributes->class('i') }} @if($size) style="width:{{ $size }}px;height:{{ $size }}px" @endif aria-hidden="true"><use href="#{{ $name }}"/></svg>
