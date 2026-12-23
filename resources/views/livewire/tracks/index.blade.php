<div>
    <div class="lt">
        <div><div class="eyebrow"><span class="wm" role="img" aria-label="Agape Psalms" style="height:12px;opacity:.85"></span></div><h1>Tracks</h1></div>
        <div class="row">
            <a href="{{ route('settings') }}" wire:navigate class="ib" aria-label="Profile"><x-ui.icon name="user" /></a>
            <button type="button" class="pill acc" data-sheet="new-split"><x-ui.icon name="plus" :size="18" />New split</button>
        </div>
    </div>

    @if ($canSplit)<div id="spSlot" wire:ignore></div>@endif

    @foreach ($splitting as $job)
        @php $pct = $job->progress; @endphp
        <div class="job" wire:key="job-{{ $job->id }}" wire:poll.10s>
            <div class="top">
                <div class="ring"><svg viewBox="0 0 68 68"><circle cx="34" cy="34" r="29" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="6"/><circle cx="34" cy="34" r="29" fill="none" stroke="#C9F36A" stroke-width="6" stroke-linecap="round" stroke-dasharray="182.2" stroke-dashoffset="{{ round(182.2 * (1 - $pct / 100), 1) }}"/></svg><b>{{ $pct }}%</b></div>
                <div style="flex:1;min-width:0"><div class="k">Splitting now</div><h2>{{ $job->title }}</h2><p>On {{ $job->claimer?->name ?? 'the church PC' }} · you can close the app</p></div>
            </div>
            <x-tracks.stages :pct="$pct" />
            <div class="stems">
                @foreach ($stems as $n => $st)
                    <span @class(['d' => $job->tracks->contains('stem', $st)]) style="--c:{{ $st->color() }}"><x-ui.icon :name="$st->icon()" />{{ $st->label() }}</span>
                @endforeach
            </div>
        </div>
    @endforeach

    @if ($failed->isNotEmpty())
        <x-ui.section-header title="Needs attention" />
        @foreach ($failed as $f)
            <div class="alert" wire:key="failed-{{ $f->id }}">
                <div class="hd">
                    <x-ui.art :title="$f->title" :size="44" />
                    <div class="tx"><b>{{ $f->title }}</b><span>Requested {{ $f->created_at->diffForHumans() }}</span></div>
                    <span class="tag red"><span class="dot"></span>Failed</span>
                </div>
                <p>{{ $f->failed_reason }}</p>
                @if ($canManage || $f->requested_by === auth()->id())
                    <div class="acts">
                        <label class="btn acc" style="cursor:pointer"><x-ui.icon name="upload" />Upload file
                            <input type="file" accept="audio/*" hidden wire:model="replacement" wire:click="chooseFor({{ $f->id }})" x-on:livewire-upload-finish="$wire.replaceAudio()">
                        </label>
                        <button type="button" class="btn" wire:click="retry({{ $f->id }})"><x-ui.icon name="retry" />Try again</button>
                        <button type="button" class="btn" wire:click="remove({{ $f->id }})" wire:confirm="Delete {{ $f->title }}? This can't be undone."><x-ui.icon name="trash" />Delete</button>
                    </div>
                @endif
            </div>
        @endforeach
        @error('replacement')<div class="errmsg">{{ $message }}</div>@enderror
    @endif

    <x-ui.section-header title="In line" :meta="count($waiting)" />
    @forelse ($waiting as $w)
        <div class="q" wire:key="wait-{{ $w->id }}">
            <x-ui.art :title="$w->title" />
            <div class="m" @style(['border:0' => $loop->last])>
                <div class="tx"><b>{{ $w->title }}</b><span>{{ $loop->first ? 'Next' : 'Waiting' }} · by {{ $w->requester?->name ?? 'someone' }}</span></div>
                {{-- One song at a time: only the first in line can be started; the rest wait their turn. --}}
                @if ($canSplit && $loop->first)
                    <button type="button" class="pill acc" style="height:32px" data-sp-run data-id="{{ $w->id }}">Split now</button>
                @else
                    <span class="tag"><x-ui.icon name="clock" :size="13" />Waiting</span>
                @endif
                @if ($canManage || $w->requested_by === auth()->id())<button type="button" class="ib sm" aria-label="Delete" wire:click="remove({{ $w->id }})" wire:confirm="Delete {{ $w->title }} and its tracks? This can't be undone."><x-ui.icon name="trash" :size="17" /></button>@endif
            </div>
        </div>
    @empty
        <x-ui.empty icon="clock" title="Nothing waiting" text="Songs you request will line up here." />
    @endforelse

    <x-ui.section-header title="Ready" :meta="count($ready)" />
    @foreach ($ready as $r)
        <div class="q" wire:key="ready-{{ $r['request']->id }}" style="position:relative">
            <x-ui.art :title="$r['request']->title" />
            <div class="m" @style(['border:0' => $loop->last])>
                <div class="tx"><b>{{ $r['request']->title }}</b><span>{{ $r['count'] }} stems · {{ \Illuminate\Support\Number::fileSize($r['size'], 0) }}@if ($r['request']->detected_key) · {{ $r['request']->detected_key }}@endif @if ($r['request']->tempo_bpm) · {{ $r['request']->tempo_bpm }} BPM @endif</span></div>
                @if ($canManage || $r['request']->requested_by === auth()->id())<button type="button" class="ib sm" style="position:relative;z-index:2" aria-label="Delete" wire:click="remove({{ $r['request']->id }})" wire:confirm="Delete {{ $r['request']->title }} and its tracks? This can't be undone."><x-ui.icon name="trash" :size="17" /></button>@endif
            </div>
            <a href="{{ route('practice', $r['request']) }}" style="position:absolute;inset:0;z-index:1" aria-label="Practice {{ $r['request']->title }}"></a>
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
                <label class="drop" style="width:100%;cursor:pointer">
                    <div class="ic"><x-ui.icon name="upload" /></div>
                    <b>{{ $audio ? $audio->getClientOriginalName() : 'Choose an audio file' }}</b>
                    <span>MP3, WAV or M4A from your phone</span>
                    <input type="file" accept="audio/*" hidden wire:model="audio">
                </label>
                @error('audio')<div class="errmsg">{{ $message }}</div>@enderror
            @else
                <div @class(['field', 'bad' => $errors->has('link')]) style="margin-top:12px"><input wire:model="link" type="url" placeholder="https://youtube.com/watch?v=…" aria-label="YouTube link" autocomplete="off"></div>
                @error('link')<div class="errmsg">{{ $message }}</div>@enderror
                <p style="margin:8px 0 0;font-size:12.5px;color:var(--t3);line-height:1.45">YouTube sometimes blocks downloads. Uploading a file always works.</p>
            @endif

            @if ($canSplit)
                <div class="get" wire:ignore>
                    <b>Splits on this computer</b>
                    <p data-sp-warn hidden style="margin:8px 0 0;color:var(--red);font-size:12.5px;line-height:1.45">This page isn't on HTTPS, so the browser limits the splitter to one processor core. Open it from the https address.</p>
                    <dl class="spinfo">
                        <div><dt>Engine</dt><dd data-sp-engine>Processor</dd></div>
                        <div><dt>Model</dt><dd>HT-Demucs, 6 stems</dd></div>
                        <div><dt>Model file</dt><dd data-sp-model>285 MB</dd></div>
                        <div><dt>Songs</dt><dd>Up to 10 minutes</dd></div>
                        <div><dt>Saved as</dt><dd>Ogg Opus, 160 kbps</dd></div>
                    </dl>
                </div>
            @endif

            <div class="get">
                <b>You'll get 6 stems</b>
                <div class="chs">
                    @foreach ($stems as $st)<span style="--c:{{ $st->color() }}"><x-ui.icon :name="$st->icon()" />{{ $st->label() }}</span>@endforeach
                </div>
            </div>

            <div class="foot">
                <p>{{ $canSplit ? 'This computer splits it now. Keep this page open until it is done.' : 'The church PC does the splitting. You can close the app.' }}</p>
                <button type="button" class="big" wire:click="addToQueue" wire:loading.attr="disabled" wire:target="addToQueue,audio">Add to queue</button>
            </div>
        </div>
    </x-ui.sheet>

    @if ($canSplit)
        <template id="spLocalTpl">
            <div class="job" data-local>
                <div class="top">
                    <div class="ring"><svg viewBox="0 0 68 68"><circle cx="34" cy="34" r="29" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="6"/><circle data-ring cx="34" cy="34" r="29" fill="none" stroke="#C9F36A" stroke-width="6" stroke-linecap="round" stroke-dasharray="182.2" stroke-dashoffset="182.2"/></svg><b data-pct>0%</b></div>
                    <div style="flex:1;min-width:0"><div class="k">Splitting now</div><h2 data-title></h2><p data-text></p></div>
                </div>
                <x-tracks.stages :pct="0" />
                <div class="stems">
                    @foreach ($stems as $st)
                        <span data-stem="{{ $st->value }}" style="--c:{{ $st->color() }}"><x-ui.icon :name="$st->icon()" />{{ $st->label() }}</span>
                    @endforeach
                </div>
                <button type="button" class="btn" data-stop style="margin-top:14px;width:100%">Stop</button>
            </div>
        </template>
        @script
        <script>window.initSplitter($wire)</script>
        @endscript
    @endif

    @if ($new)
        <div x-data x-init="$nextTick(() => $dispatch('open-sheet', { name: 'new-split' }))"></div>
    @endif
</div>
