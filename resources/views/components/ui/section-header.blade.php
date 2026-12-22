{{-- "Large" list header, e.g. All songs · 42 --}}
@props(['title', 'meta' => null])
<div {{ $attributes->class('sh') }}><h3>{{ $title }}</h3>@if ($meta)<span>{{ $meta }}</span>@endif {{ $slot }}</div>
