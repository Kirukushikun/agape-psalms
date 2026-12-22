{{-- PIN progress dots. state: '' | ok | bad --}}
@props(['length' => 4, 'filled' => 0, 'state' => ''])
<div {{ $attributes->class(['dots', $state]) }} aria-hidden="true">@for ($i = 0; $i < $length; $i++)<i @class(['f' => $i < $filled])></i>@endfor</div>
