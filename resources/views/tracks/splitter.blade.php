<x-layouts.app title="Splitter" :tabs="false">
    <div class="lt" style="padding-top:calc(14px + env(safe-area-inset-top))">
        <div class="row" style="gap:10px">
            <a href="{{ route('tracks') }}" class="ib sm" aria-label="Back"><x-ui.icon name="chl" /></a>
            <div><div class="eyebrow">This computer does the work</div><h1>Splitter</h1></div>
        </div>
    </div>

    <p id="spWarn" hidden style="margin:0 0 12px;color:var(--red);font-size:13.5px;line-height:1.45">This page isn't on HTTPS, so the browser blocks the graphics card and extra cores. Open it from the https address.</p>

    <div class="card" style="padding:14px">
        <div class="row" style="gap:8px;flex-wrap:wrap">
            <span class="tag" id="spGpu">Checking…</span><span class="tag" id="spCores"></span>
        </div>
        <div class="lbl" style="margin-top:14px">Run on</div>
        <div class="seg"><button type="button" data-engine="webgpu" aria-pressed="false">Graphics card</button><button type="button" data-engine="wasm" aria-pressed="false">Processor</button></div>
        <p style="margin:10px 0 0;font-size:12.5px;color:var(--t3);line-height:1.45">The first song downloads the separation model (285 MB) once; this computer keeps it. Songs up to 10 minutes.</p>
    </div>

    <div class="job" style="margin-top:14px">
        <div class="k" id="spTitle">Stopped</div>
        <p id="spText" style="margin:6px 0 12px">Press Start.</p>
        <div style="height:8px;border-radius:99px;background:rgba(255,255,255,.08);overflow:hidden"><div id="spBar" style="height:100%;width:0;background:var(--acc);transition:width .3s"></div></div>
        <p id="spErr" style="margin:10px 0 0;color:var(--red);font-size:13px"></p>
    </div>

    <button type="button" class="big acc" id="spGo" style="margin-top:14px;width:100%">Start splitting</button>

    <div id="spDoneWrap" hidden><x-ui.section-header title="Done this visit" /><ul id="spDone" style="margin:0;padding-left:18px;color:var(--t2);line-height:1.7"></ul></div>

    <script>document.addEventListener('DOMContentLoaded', () => window.initSplitter());</script>
</x-layouts.app>
