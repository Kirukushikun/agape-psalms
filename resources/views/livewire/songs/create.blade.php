<div x-data="{ title: $wire.entangle('title'), file(e) { const f = e.target.files[0]; if (!f) return; if (f.size > 200000) { window.toast('That file is too big for a song.'); return } f.text().then(t => { $wire.set('text', t); window.toast('Loaded ' + f.name) }) } }">
    <div class="lt" style="padding-top:calc(14px + env(safe-area-inset-top))">
        <div class="row" style="gap:10px">
            <a href="{{ route('library') }}" class="ib sm" aria-label="Back"><x-ui.icon name="chl" /></a>
            <div><div class="eyebrow">Library</div><h1>Add a song</h1></div>
        </div>
    </div>

    <div style="padding:6px 20px 40px">
        <div class="lbl">Title</div>
        <div @class(['field', 'bad' => $errors->has('title')])><input wire:model="title" x-model="title" placeholder="Song title" aria-label="Title" autocomplete="off"></div>
        @error('title')<div class="errmsg">{{ $message }}</div>@enderror

        <div class="lbl">Artist</div>
        <div class="field"><input wire:model="artist" placeholder="Optional" aria-label="Artist" autocomplete="off"></div>

        <div class="lbl">Key</div>
        <div class="field"><select wire:model="key" aria-label="Key" style="width:100%;background:none;color:inherit;border:0;font:inherit;padding:0;margin:0 0 0 -4px">
            <option value="">Work it out from the chords</option>
            @foreach ($keys as $k)<option value="{{ $k }}">{{ $k }}</option>@endforeach
        </select></div>
        @error('key')<div class="errmsg">{{ $message }}</div>@enderror

        <div class="lbl">Paste a chart <span style="color:var(--t3);font-weight:400">(optional)</span></div>
        <div @class(['field', 'bad' => $errors->has('text')]) style="height:auto;align-items:stretch">
            <textarea wire:model="text" rows="9" aria-label="Chart text" placeholder="ChordPro, or chords above the words. Leave empty to write it in the editor." style="width:100%;background:none;color:inherit;border:0;font:13px/1.5 ui-monospace,Menlo,monospace;padding:10px 0;resize:vertical"></textarea>
        </div>
        @error('text')<div class="errmsg">{{ $message }}</div>@enderror
        <p style="font-size:12.5px;color:var(--t3);margin:8px 0 0">Headings like [Verse 1] and [Chorus] become sections.</p>

        <div class="row" style="gap:10px;margin-top:14px;flex-wrap:wrap">
            <label class="pill" style="cursor:pointer"><x-ui.icon name="doc" :size="16" />Load a file<input type="file" accept=".pro,.cho,.chopro,.crd,.txt,text/plain" x-on:change="file($event)" style="display:none"></label>
            <a class="pill" target="_blank" rel="noopener noreferrer" :href="'https://www.ultimate-guitar.com/search.php?search_type=title&value=' + encodeURIComponent(title)"><x-ui.icon name="search" :size="16" />Find on Ultimate Guitar</a>
        </div>
        <p style="font-size:12.5px;color:var(--t3);margin:8px 0 0">Ultimate Guitar opens in a new tab. Copy a chart from there and paste it above.</p>

        <button type="button" class="btn acc" style="margin-top:22px" wire:click="save">Add song</button>
    </div>
</div>
