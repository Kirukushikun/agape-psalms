{{-- Empty state. --}}
@props(['icon' => 'music', 'title', 'text' => null])
<div {{ $attributes->class('empty') }}>
    <span class="ib"><x-ui.icon :name="$icon" /></span>
    <b>{{ $title }}</b>
    @if ($text)<p>{{ $text }}</p>@endif
    {{ $slot }}
</div>
