<div>
    <div class="lt">
        <div><div class="eyebrow">Split on the church PC</div><h1>Tracks</h1></div>
        <button type="button" class="pill acc" data-sheet="new-split"><x-ui.icon name="plus" :size="18" />New split</button>
    </div>

    <div class="job">
        <div class="top">
            <div class="ring"><svg viewBox="0 0 68 68"><circle cx="34" cy="34" r="29" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="6"/><circle cx="34" cy="34" r="29" fill="none" stroke="#C9F36A" stroke-width="6" stroke-linecap="round" stroke-dasharray="182.2" stroke-dashoffset="69.2"/></svg><b>62%</b></div>
            <div style="flex:1;min-width:0"><div class="k">Splitting now</div><h2>Be Thou My Vision</h2><p>About 2 min left · you can close the app</p></div>
        </div>
        <div class="stems">
            @foreach ($stems as $n => [$name, $icon, $color])
                <span @class(['d' => $n < 3, 'w' => $n === 3]) style="--c:{{ $color }}"><x-ui.icon :name="$icon" />{{ $name }}</span>
            @endforeach
        </div>
    </div>

    @if ($failed)
        <x-ui.section-header title="Needs attention" />
        @foreach ($failed as $i => $f)
            <div class="alert" wire:key="failed-{{ $f['title'] }}">
                <div class="hd">
                    <x-ui.art :title="$f['title']" :size="44" />
                    <div class="tx"><b>{{ $f['title'] }}</b><span>{{ $f['note'] }}</span></div>
                    <span class="tag red"><span class="dot"></span>Failed</span>
                </div>
                <p>{{ $f['reason'] }}</p>
                <div class="acts">
                    <button type="button" class="btn acc" data-toast="Uploading isn't built yet (scaffold)"><x-ui.icon name="upload" />Upload file</button>
                    <button type="button" class="btn" wire:click="retry({{ $i }})"><x-ui.icon name="retry" />Try again</button>
                </div>
            </div>
        @endforeach
    @endif

    <x-ui.section-header title="In line" :meta="count($waiting)" />
    @forelse ($waiting as $w)
        <div class="q" wire:key="wait-{{ $w['title'] }}">
            <x-ui.art :title="$w['title']" />
            <div class="m" @style(['border:0' => $loop->last])>
                <div class="tx"><b>{{ $w['title'] }}</b><span>{{ $w['note'] }}</span></div>
                <span class="tag"><x-ui.icon name="clock" :size="13" />Waiting</span>
            </div>
        </div>
    @empty
        <x-ui.empty icon="clock" title="Nothing waiting" text="Songs you request will line up here." />
    @endforelse

    <x-ui.section-header title="Ready" :meta="count($ready)" />
    @foreach ($ready as $r)
        <div class="q" wire:key="ready-{{ $r['title'] }}">
            <x-ui.art :title="$r['title']" />
            <div class="m" @style(['border:0' => $loop->last])>
                <div class="tx"><b>{{ $r['title'] }}</b><span>{{ $r['note'] }}</span></div>
                <a href="{{ route('practice', \Illuminate\Support\Str::slug($r['title'])) }}" class="pill" style="height:32px;color:var(--acc)">Practice</a>
            </div>
        </div>
    @endforeach

    {{-- 06 New split: a sheet, not a page --}}
    <x-ui.sheet name="new-split">
        <div class="req">
            <div class="nav">
                <button type="button" class="txtbtn" x-on:click="$dispatch('close-sheet')">Cancel</button>
                <div class="tt"><b>New split</b></div>
                <span style="width:52px"></span>
            </div>

            <div class="lbl">Song</div>
            <div @class(['field', 'bad' => $errors->has('title')])>
                <input wire:model="title" placeholder="Doxology" aria-label="Song title" autocomplete="off">
                @if (trim($title) !== '' && ! $errors->has('title'))<x-ui.icon name="check" style="color:var(--acc);margin-right:8px" />@endif
            </div>
            @error('title')<div class="errmsg">{{ $message }}</div>@enderror

            <div class="lbl">Artist <em>· optional</em></div>
            <div class="field"><input wire:model="artist" placeholder="Thomas Ken" aria-label="Artist" autocomplete="off"></div>

            <div class="lbl">Audio</div>
            <div class="seg" role="tablist">
                <button type="button" role="tab" @class(['on' => $source === 'upload']) wire:click="setSource('upload')">Upload file</button>
                <button type="button" role="tab" @class(['on' => $source === 'link']) wire:click="setSource('link')">YouTube link</button>
            </div>
            @if ($source === 'upload')
                <button type="button" class="drop" style="width:100%" data-toast="Choosing a file isn't built yet (scaffold)">
                    <div class="ic"><x-ui.icon name="upload" /></div>
                    <b>Choose an audio file</b>
                    <span>MP3, WAV or M4A from your phone</span>
                </button>
            @else
                <div @class(['field', 'bad' => $errors->has('link')]) style="margin-top:12px"><input wire:model="link" type="url" placeholder="https://youtube.com/watch?v=…" aria-label="YouTube link" autocomplete="off"></div>
                @error('link')<div class="errmsg">{{ $message }}</div>@enderror
                <p style="margin:8px 0 0;font-size:12.5px;color:var(--t3);line-height:1.45">YouTube sometimes blocks downloads. Uploading a file always works.</p>
            @endif

            <div class="get">
                <b>You'll get 6 stems</b>
                <div class="chs">
                    @foreach ($stems as [$name, $icon, $color])<span style="--c:{{ $color }}"><x-ui.icon :name="$icon" />{{ $name }}</span>@endforeach
                </div>
            </div>

            <div class="foot">
                <p>The church PC does the splitting. You can close the app.</p>
                <button type="button" class="big" wire:click="addToQueue">Add to queue</button>
            </div>
        </div>
    </x-ui.sheet>

    @if ($new)
        <div x-data x-init="$nextTick(() => $dispatch('open-sheet', { name: 'new-split' }))"></div>
    @endif
</div>
