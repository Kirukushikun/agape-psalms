<x-layouts.app title="Practice" :tabs="false">
    <div id="pracRoot">
        <div class="pbg"></div>
        <div class="pr">
            <div class="nav">
                <a href="{{ route('songs.show', $slug) }}" class="ib sm" style="background:rgba(255,255,255,.08)" aria-label="Close"><x-ui.icon name="chd" /></a>
                <div class="tt"><b>{{ $song['title'] }}</b><span>Practice</span></div>
                <a href="{{ route('songs.show', $slug) }}" class="pill" style="height:36px;background:rgba(255,255,255,.08)"><x-ui.icon name="doc" :size="17" />Chart</a>
            </div>

            <div class="met" id="met" aria-hidden="true">
                <div class="mh"><span><x-ui.icon name="metro" /><b id="metBpm">72</b> BPM · 4/4</span><span id="metMode">Free</span></div>
                <div class="mb" id="metBars"><i></i><i></i><i></i><i></i></div>
            </div>

            <div class="ks">
                <div class="stp">
                    <button type="button" aria-label="Key down" data-toast="Key changes in practice come with the audio (scaffold)"><x-ui.icon name="minus" /></button>
                    <div class="v"><small>Key</small><b>{{ $song['key'] }}</b></div>
                    <button type="button" aria-label="Key up" data-toast="Key changes in practice come with the audio (scaffold)"><x-ui.icon name="plus" /></button>
                </div>
                <div class="stp">
                    <button type="button" data-spd="-5" aria-label="Slower"><x-ui.icon name="minus" /></button>
                    <div class="v"><small>Speed</small><b id="pSpd">100%</b></div>
                    <button type="button" data-spd="5" aria-label="Faster"><x-ui.icon name="plus" /></button>
                </div>
            </div>

            <div class="lyr" id="lyr">
                <button type="button" class="lyedit" id="lyEdit" aria-label="Edit practice lyrics"><x-ui.icon name="edit" /></button>
                <div class="lyrs" id="lyrs"></div>
            </div>

            <div class="mix">
                <div class="hd"><b>Stems</b><button type="button" style="font-size:14px;color:var(--acc);font-weight:600" data-toast="Reset comes with the audio (scaffold)">Reset</button></div>
                <div id="mixer"></div>
            </div>
        </div>

        <div class="pbar glass">
            <div class="seek" id="seek" aria-label="Song sections"></div>
            <div class="times"><span>0:30</span><span><x-ui.icon name="loop" />Looping verse 1</span><span>3:52</span></div>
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
                <div class="mid"><input class="rng" id="pepSeek" type="range" min="0" max="232" step="0.1" value="30" style="--c:#fff" aria-label="Position"><div class="tt2"><span id="pepT">0:30.0</span><span>3:52</span></div></div>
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
        document.addEventListener('DOMContentLoaded', () => window.initPractice(@json($practice)));
    </script>
</x-layouts.app>
