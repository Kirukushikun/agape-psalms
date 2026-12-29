<x-layouts.app title="Practice" :tabs="false">
    <div id="pracRoot">
        <div class="pbg"></div>
        <div class="ploading" id="pLoad" role="status"><b>Loading tracks</b><span id="pLoadN">0 of 6</span></div>
        <div class="pr">
            <div class="nav">
                <a href="{{ route('tracks') }}" class="ib sm" style="background:rgba(255,255,255,.08)" aria-label="Back to Tracks"><x-ui.icon name="chl" /></a>
                <div class="tt"><b>{{ $track->title }}</b><span>Practice</span></div>
                @if ($songs->count() > 1)
                    {{-- the track is given to several charts: ask which, in case one of them is a wrong reference --}}
                    <button type="button" class="pill" style="height:36px;background:rgba(255,255,255,.08)" data-sheet="charts"><x-ui.icon name="doc" :size="17" />Chart</button>
                @elseif ($song)
                    <a href="{{ route('songs.show', $song) }}" class="pill" style="height:36px;background:rgba(255,255,255,.08)"><x-ui.icon name="doc" :size="17" />Chart</a>
                @else
                    <span style="width:60px"></span>
                @endif
            </div>

            <div class="ks">
                <div class="stp">
                    <button type="button" id="kDown" aria-label="Key down"><x-ui.icon name="minus" /></button>
                    <div class="v"><small>Key</small><b id="pKey">{{ $cfg['key'] }}</b></div>
                    <button type="button" id="kUp" aria-label="Key up"><x-ui.icon name="plus" /></button>
                </div>
                <div class="stp">
                    <button type="button" data-spd="-5" aria-label="Slower"><x-ui.icon name="minus" /></button>
                    <div class="v"><small>Speed</small><b id="pSpd">100%</b></div>
                    <button type="button" data-spd="5" aria-label="Faster"><x-ui.icon name="plus" /></button>
                </div>
            </div>

            <div class="lyr" id="lyr">
                @if ($cfg['save'])<button type="button" class="lyedit" id="lyEdit" aria-label="Edit practice lyrics"><x-ui.icon name="edit" /></button>@endif
                <div class="lyrs" id="lyrs"></div>
            </div>

            <div class="mix">
                <div class="hd"><b>Stems</b><button type="button" id="pReset" style="font-size:14px;color:var(--acc);font-weight:600">Reset</button></div>
                <div id="mixer"></div>
            </div>
        </div>

        <div class="pbar glass">
            <div class="seek" id="seek" aria-label="Song sections"></div>
            <div class="times"><span>0:00</span><span></span><span>0:00</span></div>
            <div class="tp">
                <button type="button" class="t" id="pLoopBtn" aria-label="Loop"><x-ui.icon name="loop" /></button>
                <button type="button" class="t" id="pPrev" aria-label="Back 15 seconds"><x-ui.icon name="back15" /></button>
                <button type="button" class="play" id="pPlay" aria-label="Play"><x-ui.icon name="play" /></button>
                <button type="button" class="t" id="pNext" aria-label="Forward 15 seconds"><x-ui.icon name="fwd15" /></button>
                <button type="button" class="t" id="pCount" aria-label="Count-in" aria-pressed="false"><x-ui.icon name="clock" /></button>
            </div>
        </div>

        @if ($songs->count() > 1)
            <x-ui.sheet name="charts" title="Chart" sub="This track is given to {{ $songs->count() }} charts">
                <div class="lead">
                    @foreach ($songs as $c)
                        <a href="{{ route('songs.show', $c) }}" style="display:flex;align-items:center;gap:14px;padding:12px 14px;border-bottom:1px solid var(--line);color:inherit;text-decoration:none">
                            <span class="av" style="background:#33333B"><x-ui.icon name="doc" :size="18" /></span>
                            <span class="tx"><b>{{ $c->title }}</b><span>{{ $c->artist }} · key {{ $c->key }}</span></span>
                            <x-ui.icon name="chr" class="ch" />
                        </a>
                    @endforeach
                </div>
            </x-ui.sheet>
        @endif

        <div class="pedit" id="pEdit">
            <div class="scroll edScroll"><div class="edl edList"></div><div class="edl lxList" hidden></div>
                <div class="pasteBox" id="pPaste" hidden>
                    <p>Paste a whole song to replace the practice lyrics. Chords can sit over the words or inside them, and headings like <b>Verse 1</b> or <b>[Chorus]</b> start a section.</p>
                    <pre>A       B
Lyrics sample

[A]Lyrics [B]sample</pre>
                    <textarea id="pPasteText" rows="12" spellcheck="false" placeholder="Paste here"></textarea>
                    <p class="warn">Every line's time is cleared. You set the times by hand afterwards in Timing.</p>
                    <button type="button" class="btn acc" id="pPasteGo" data-confirm="Replace all practice lyrics, chords and sections? The line times will be cleared." data-confirm-ok="Replace">Replace the lyrics</button>
                </div></div>
            <div class="lxBanner" role="status"></div>
            <div class="pseg"><div class="seg" id="pEdMode"><button type="button" class="on" data-mode="chords">Chords</button><button type="button" data-mode="timing">Timing</button><button type="button" data-mode="lyrics">Lyrics</button><button type="button" data-mode="paste">Paste</button></div></div>
            <div class="pep glass">
                <button type="button" class="pp2" id="pepPlay" aria-label="Play"><x-ui.icon name="play" /></button>
                <span class="tm" id="pepT">0:00.0</span>
                <input class="rng" id="pepSeek" type="range" min="0" max="600" step="0.1" value="0" style="--c:#fff" aria-label="Position">
                <span class="tm" id="pepD">0:00</span>
            </div>
            <div class="chrome glass">
                <div class="nav">
                    <button type="button" class="txtbtn" id="pEdCancel">Cancel</button>
                    <div class="tt"><b>Practice lyrics</b><span>Follows this recording, not the chart</span></div>
                    <button type="button" class="pill acc" style="height:34px" id="pEdDone">Done</button>
                </div>
            </div>
            <div class="edSheetSlot"></div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => window.initPractice(@json($cfg)));
    </script>
</x-layouts.app>
