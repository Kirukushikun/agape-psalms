{{-- Bottom sheet. Open with: $dispatch('open-sheet', { name: 'x' }) or <button data-sheet="x">. Esc, backdrop and close() dismiss. --}}
@props(['name', 'title' => null, 'sub' => null])
<div x-data="{ open: false, dy: 0, y0: null, anim: false,
        down(e) { this.y0 = e.clientY; this.anim = false; e.currentTarget.setPointerCapture(e.pointerId) },
        move(e) { if (this.y0 !== null) this.dy = Math.max(0, e.clientY - this.y0) },
        up() {
            if (this.y0 === null) return;
            const far = this.dy > 90; this.y0 = null; this.anim = true;
            if (far) { this.dy = window.innerHeight; this.open = false; setTimeout(() => { this.dy = 0; this.anim = false }, 450) } else this.dy = 0;
            if (!far) setTimeout(() => { this.anim = false }, 220);
        } }" x-show="open" x-cloak
     x-on:open-sheet.window="if ($event.detail.name === @js($name)) open = true"
     x-on:close-sheet.window="open = false" x-on:keydown.escape.window="open = false"
     x-transition:enter="ovFade" x-transition:enter-start="ovOff" x-transition:leave="ovFade" x-transition:leave-end="ovOff"
     class="ov open" style="position:fixed" role="dialog" aria-modal="true" @if($title) aria-label="{{ $title }}" @endif>
    <div style="flex:1" x-on:click="open = false"></div>
    <div class="sheet" x-show="open" x-transition:enter="shSlide" x-transition:enter-start="shDown" x-transition:leave="shSlide shOut" x-transition:leave-end="shDown"
         :style="(dy || anim) ? 'transform:translateY(' + dy + 'px);transition:' + (anim ? 'transform .2s ease-out' : 'none') : ''">
        {{-- pull this top bar down to put the sheet away --}}
        <div class="shdrag" x-on:pointerdown="down($event)" x-on:pointermove="move($event)" x-on:pointerup="up()" x-on:pointercancel="up()">
            <div class="grab"></div>
            @if ($title)
                <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px">
                    <h4>{{ $title }}</h4>@if ($sub)<span class="sub">{{ $sub }}</span>@endif
                </div>
            @endif
        </div>
        {{ $slot }}
    </div>
</div>
