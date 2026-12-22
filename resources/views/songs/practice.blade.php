<x-layouts.app title="Practice" :tabs="false">
    <div id="pracRoot">
        <div class="pbg"></div>
        <div class="ploading" id="pLoad" role="status"><b>Loading tracks</b><span id="pLoadN">0 of 6</span></div>
        <div class="pr">
            <div class="nav">
                <a href="{{ route('tracks') }}" class="ib sm" style="background:rgba(255,255,255,.08)" aria-label="Back to Tracks"><x-ui.icon name="chd" /></a>
                <div class="tt"><b>{{ $track->title }}</b><span>Practice</span></div>
                @if ($song)
                    <a href="{{ route('songs.show', $song) }}" class="pill" style="height:36px;background:rgba(255,255,255,.08)"><x-ui.icon name="doc" :size="17" />Chart</a>
                @else
                    <span style="width:60px"></span>
                @endif
            </div>

            <div class="met" id="met" aria-hidden="true">
                <div class="mh"><span><x-ui.icon name="metro" /><b id="metBpm">{{ $cfg['bpm'] ?? '–' }}</b> BPM · {{ $cfg['time'] ?? '4/4' }}</span><span id="metMode">Free</span></div>
                <div class="mb" id="metBars"><i></i><i></i><i></i><i></i></div>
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

            <div class="chn" id="chn" @if (! $cfg['chords']) hidden @endif aria-live="off">
                <div><small>Chord</small><b id="chNow">–</b></div>
                <div class="nx"><small>Next</small><b id="chNext">–</b></div>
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
                <button type="button" class="t on" id="pLoopBtn" aria-label="Loop"><x-ui.icon name="loop" /></button>
                <button type="button" class="t" id="pPrev" aria-label="Previous section"><x-ui.icon name="prev" /></button>
                <button type="button" class="play" id="pPlay" aria-label="Play"><x-ui.icon name="play" /></button>
                <button type="button" class="t" id="pNext" aria-label="Next section"><x-ui.icon name="next" /></button>
                <button type="button" class="t" id="pMet" aria-label="Metronome" aria-pressed="false"><x-ui.icon name="metro" /></button>
            </div>
        </div>

        <div class="pedit" id="pEdit">
            <div class="scroll edScroll"><div class="edl edList"></div></div>
            <div class="pseg"><div class="seg" id="pEdMode"><button type="button" class="on" data-mode="chords">Chords &amp; sections</button><button type="button" data-mode="timing">Line timing</button></div></div>
            <div class="pep glass" style="padding-right:14px">
                <button type="button" class="pp2" id="pepPlay" aria-label="Play"><x-ui.icon name="play" /></button>
                <div class="mid"><input class="rng" id="pepSeek" type="range" min="0" max="600" step="0.1" value="0" style="--c:#fff" aria-label="Position"><div class="tt2"><span id="pepT">0:30.0</span><span id="pepD">0:00</span></div></div>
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
