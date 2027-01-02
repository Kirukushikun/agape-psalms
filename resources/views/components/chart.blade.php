{{-- A chart: sections of lines, each line a list of [chord, text] segments (see App\Services\Chords::parse). --}}
@props(['sections'])
@foreach ($sections as [$name, $lines])
    <div class="sec">
        <div class="sec-h">{{ $name }}</div>
        @foreach ($lines as $segments)
            <div class="ln">@foreach (\App\Services\Chords::words($segments) as $word)<span class="wd">@foreach ($word as [$chord, $text])<span class="sg"><span class="ch">{!! $chord !== '' ? e($chord) : '&nbsp;' !!}</span><span>{!! $text !== '' ? e($text) : '&nbsp;' !!}</span></span>@endforeach</span>@endforeach</div>
        @endforeach
    </div>
@endforeach
