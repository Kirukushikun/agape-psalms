@props(['src', 'alt' => '', 'lazy' => true, 'caption' => null])
{{-- A phone frame for the home page: status bar (time, signal, wifi, battery) over a screenshot shown whole. --}}
<figure {{ $attributes->merge(['class' => 'wl-phone']) }}>
    <div class="wl-scr">
        <div class="wl-sb" aria-hidden="true">
            <span class="t">9:41</span>
            <span class="sbi">
                <svg viewBox="0 0 18 12" class="sig"><rect x="0" y="8" width="3" height="4" rx="1"/><rect x="5" y="5.5" width="3" height="6.5" rx="1"/><rect x="10" y="3" width="3" height="9" rx="1"/><rect x="15" y="0" width="3" height="12" rx="1"/></svg>
                <svg viewBox="0 0 16 12" class="wifi"><path d="M8 2.2c2.5 0 4.8 1 6.5 2.6l1.3-1.4A11 11 0 0 0 8 .2 11 11 0 0 0 .2 3.4l1.3 1.4A9.2 9.2 0 0 1 8 2.2Zm0 3.7c1.5 0 2.9.6 3.9 1.5l1.3-1.4A7.4 7.4 0 0 0 8 3.9 7.4 7.4 0 0 0 2.8 6l1.3 1.4c1-.9 2.4-1.5 3.9-1.5Zm0 3.6c.6 0 1.1.2 1.5.6L8 11.8 6.5 10.1c.4-.4.9-.6 1.5-.6Z"/></svg>
                <svg viewBox="0 0 27 12" class="bat"><rect x=".5" y=".5" width="23" height="11" rx="3.2" fill="none" stroke="currentColor" opacity=".4"/><rect x="2" y="2" width="16" height="8" rx="2"/><path d="M25 4v4c.8-.3 1.4-1.1 1.4-2S25.8 4.3 25 4Z" opacity=".45"/></svg>
            </span>
        </div>
        <img src="{{ $src }}" alt="{{ $alt }}" width="390" height="844" @if ($lazy) loading="lazy" @endif>
    </div>
    @if ($caption)<figcaption>{{ $caption }}</figcaption>@endif
</figure>
