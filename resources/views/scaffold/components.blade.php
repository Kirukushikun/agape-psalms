{{-- Scaffold-only gallery of the shared components (Step 1). Not part of the product; not routed in production. --}}
<x-layouts.app title="Components" :tabs="false">
    <style>.stub .sh{padding-left:0;padding-right:0}.stub .seek{margin:0}</style>
    <div class="stub" style="padding-bottom:60px">
        <div class="eyebrow">Scaffold · Step 1</div>
        <h1>Components</h1>

        <x-ui.section-header title="Buttons" meta="icon · pill · tag · chip" />
        <div class="row" style="flex-wrap:wrap;gap:10px;padding:0 0 8px">
            <x-ui.icon-button icon="search" label="Search" />
            <x-ui.icon-button icon="plus" label="Add a song" variant="acc" data-toast="Nothing is saved yet (scaffold)" />
            <x-ui.icon-button icon="more" label="More" size="sm" />
            <x-ui.button>Open</x-ui.button>
            <x-ui.button variant="acc" trail="chr" data-toast="Nothing is saved yet (scaffold)">Open setlist</x-ui.button>
            <x-ui.button variant="red">Go live</x-ui.button>
            <x-ui.tag>Ready</x-ui.tag><x-ui.tag variant="acc" :dot="true">Following</x-ui.tag><x-ui.tag variant="red">Failed</x-ui.tag>
            <x-ui.chip label="Key">G</x-ui.chip><x-ui.chip label="Capo">0</x-ui.chip>
        </div>

        <x-ui.section-header title="People" />
        <div class="row" style="gap:12px;padding:14px;border-radius:22px;background:var(--s1);border:1px solid var(--line2)">
            <x-ui.avatar name="Ana Reyes" color="#B05C8A" />
            <div><b style="display:block">Ana Reyes</b><span style="display:block;font-size:12.5px;color:var(--t3)">Invited today</span></div>
            <x-ui.role-badge role="Editor" />
        </div>

        <x-ui.section-header title="Segmented, slider, sheet" />
        <x-ui.segmented :options="['chords' => 'Chords & sections', 'timing' => 'Line timing']" />
        <div class="row" style="margin-top:8px"><x-ui.range :value="65" label="Speed" /></div>
        <x-ui.button data-sheet="demo" style="margin-top:8px">Open a sheet</x-ui.button>

        <x-ui.section-header title="Seek line" meta="verse · chorus · bridge" />
        <x-ui.seek :sections="[['intro','Intro',16],['verse','V1',40],['chorus','Chorus',32],['verse','V2',40],['bridge','Bridge',24],['outro','Outro',16]]" :position="70" style="margin:0" />

        <x-ui.section-header title="Setlist progress" />
        <x-ui.progress-line :count="4" :current="1" />

        <x-ui.section-header title="Chords" meta="key of G" />
        <div style="padding:6px 0"><x-ui.chord>G</x-ui.chord> <x-ui.chord>G - Am - Bm</x-ui.chord></div>
        <x-ui.chord-palette key="G" />

        <x-ui.section-header title="PIN" />
        <div x-data="{ n: 0 }" x-on:pin-key.window="n = $event.detail.key === 'b' ? Math.max(0, n - 1) : $event.detail.key === 'x' ? 0 : Math.min(4, n + 1)">
            <div class="dots"><template x-for="i in 4"><i :class="{ f: i <= n }"></i></template></div>
            <x-ui.pin-pad />
        </div>

        <x-ui.section-header title="Empty state" />
        <x-ui.empty icon="music" title="No songs yet" text="Add a song to start your library." />
    </div>

    <x-ui.sheet name="demo" title="Jump to" sub="Dimmed letters have no songs">
        <div class="row" style="margin-top:14px"><x-ui.button>A</x-ui.button><x-ui.button data-toast="Nothing is saved yet (scaffold)">B</x-ui.button><x-ui.button variant="acc" data-toast="Nothing is saved yet (scaffold)">C</x-ui.button></div>
    </x-ui.sheet>
</x-layouts.app>
