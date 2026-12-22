{{-- Bottom sheet. Open with: $dispatch('open-sheet', { name: 'x' }) or <button data-sheet="x">. Esc, backdrop and close() dismiss. --}}
@props(['name', 'title' => null, 'sub' => null])
<div x-data="{ open: false }" x-show="open" x-cloak
     x-on:open-sheet.window="if ($event.detail.name === @js($name)) open = true"
     x-on:close-sheet.window="open = false" x-on:keydown.escape.window="open = false"
     x-transition:enter="ovFade" x-transition:enter-start="ovOff" x-transition:leave="ovFade" x-transition:leave-end="ovOff"
     class="ov open" style="position:fixed" role="dialog" aria-modal="true" @if($title) aria-label="{{ $title }}" @endif>
    <div style="flex:1" x-on:click="open = false"></div>
    <div class="sheet" x-show="open" x-transition:enter="shSlide" x-transition:enter-start="shDown" x-transition:leave="shSlide shOut" x-transition:leave-end="shDown">
        <div class="grab"></div>
        @if ($title)
            <div style="display:flex;justify-content:space-between;align-items:baseline">
                <h4>{{ $title }}</h4>@if ($sub)<span class="sub">{{ $sub }}</span>@endif
            </div>
        @endif
        {{ $slot }}
    </div>
</div>
