{{-- Generated song artwork: a stable gradient and initials per title. --}}
@props(['title', 'size' => null])
@php($a = \App\Support\SampleData::art($title))
<div {{ $attributes->class('art') }} style="background:{{ $a['bg'] }}@if($size);width:{{ $size }}px;height:{{ $size }}px @endif">{{ $a['ini'] }}</div>
