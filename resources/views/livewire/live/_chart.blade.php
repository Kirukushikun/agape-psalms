@foreach ($v['sections'] as $i => $s)
    <div class="lsec" data-i="{{ $i }}" data-name="{{ $s['name'] }}" wire:key="sec-{{ $i }}">
        <div class="sec-h">{{ $s['name'] }}</div>
        @foreach ($s['lines'] as $segments)
            <div class="ln">@foreach (\App\Services\Chords::words($segments) as $word)<span class="wd">@foreach ($word as [$chord, $text])<span class="sg"><span class="ch">{!! $chord !== '' ? e($chord) : '&nbsp;' !!}</span><span>{!! $text !== '' ? e($text) : '&nbsp;' !!}</span></span>@endforeach</span>@endforeach</div>
        @endforeach
    </div>
@endforeach
