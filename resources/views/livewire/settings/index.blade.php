<div>
    <div class="lt">
        <div class="row" style="gap:10px">
            <a href="{{ route('library') }}" wire:navigate class="ib sm" aria-label="Back"><x-ui.icon name="chl" /></a>
            <div><div class="eyebrow"><span class="wm" role="img" aria-label="Agape Psalms" style="height:12px;opacity:.85"></span></div><h1>Settings</h1></div>
        </div>
    </div>

    <div class="card" style="margin-top:6px">
        <div class="top">
            <x-ui.avatar :name="$me->name" :color="$me->gradient()" :size="54" />
            <div style="flex:1"><h2>{{ $me->name }}</h2><p>{{ $me->instrument }} · signed in on this phone</p></div>
            <x-ui.role-badge :role="$me->role->label()" />
        </div>
        <div class="opt">
            <x-ui.icon name="user" style="color:var(--acc)" />
            <div class="tx"><b>Your PIN</b><span>If you forget it, an Admin can reset it</span></div>
            <button type="button" class="pill" data-sheet="pin">Change</button>
        </div>
    </div>

    <x-ui.section-header title="When you open a song" />
    <div class="card">
        <div class="opt" style="border-top:0">
            <x-ui.icon name="text" style="color:var(--acc)" />
            <div class="tx"><b>Text size</b><span>How big charts open. Pinch a chart to change it any time.</span></div>
            <div class="seg" style="width:132px" wire:ignore x-data="{ fs: +(localStorage.getItem('chart-fs') || 19), pick(px) { this.fs = window.setChartSize(px) } }">
                @foreach (['S' => 16, 'M' => 19, 'L' => 24] as $s => $px)
                    <button type="button" :class="{ on: {{ $px === 16 ? 'fs < 17.5' : ($px === 19 ? 'fs >= 17.5 && fs < 21.5' : 'fs >= 21.5') }} }" x-on:click="pick({{ $px }})">{{ $s }}</button>
                @endforeach
            </div>
        </div>
        <div class="opt">
            <x-ui.icon name="music" style="color:var(--acc)" />
            <div class="tx"><b>Capo</b><span>Songs open with this capo until you set one on the song</span></div>
            <div class="stp">
                <button type="button" wire:click="capoDown" aria-label="Capo down"><x-ui.icon name="minus" /></button>
                <div class="v"><b>{{ $capo }}</b></div>
                <button type="button" wire:click="capoUp" aria-label="Capo up"><x-ui.icon name="plus" /></button>
            </div>
        </div>
        <label class="opt" wire:ignore x-data="{ ok: !!window.apAwake?.supported?.(), on: window.apAwake?.on?.() ?? true }" x-show="ok" style="cursor:pointer;display:none">
            <x-ui.icon name="spark" style="color:var(--acc)" />
            <div class="tx"><b>Keep the screen on</b><span>Stops the screen going dark while the app is open</span></div>
            <input type="checkbox" x-model="on" x-on:change="window.apAwake.set(on)" style="width:22px;height:22px;flex:none;accent-color:var(--acc)">
        </label>
    </div>

    <x-ui.section-header title="Offline mode" />
    {{-- wire:ignore: this is all on the phone (caches and local storage), Livewire has nothing to redraw --}}
    <div class="card" wire:ignore x-data="{
        ok: !!window.apOffline?.supported?.(), st: null, info: null, withTracks: false, busy: false, p: 0, what: '', err: '', stale: false, auto: window.apOffline?.all.auto?.() ?? true, wifi: window.apOffline?.all.link?.() ?? null,
        size(b) { return b > 1048576 ? (b / 1048576).toFixed(0) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; },
        when(t) { return new Date(t).toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }); },
        async look() {
            this.st = window.apOffline?.all.state() ?? null;
            if (this.st) this.withTracks = this.st.withTracks;
            try { this.info = await window.apOffline.all.preview(); this.stale = !!this.st && this.st.version !== this.info.version; } catch (_) { this.info = null; }
        },
        async go() {
            this.busy = true; this.err = ''; this.p = 0;
            try {
                await window.apOffline.all.download({ withTracks: this.withTracks, onProgress: (x) => { this.p = Math.round(x.done / x.total * 100); this.what = x.what; } });
                window.toast('Everything is saved on this phone');
            } catch (_) { this.err = navigator.onLine ? 'Something went wrong. Try again.' : 'You need a connection to download.'; }
            this.busy = false; await this.look();
        },
        setAuto() { window.apOffline.all.setAuto(this.auto); },
        async drop() { await window.apOffline.all.remove(); this.withTracks = false; window.toast('Removed from this phone'); await this.look(); },
    }" x-init="ok && look()">
        <template x-if="!ok">
            <div class="opt" style="border-top:0"><x-ui.icon name="cloud" style="color:var(--t3)" /><div class="tx"><b>Offline mode</b><span>This browser can't keep files for offline use.</span></div></div>
        </template>
        <template x-if="ok">
            <div>
                <div class="opt" style="border-top:0">
                    <x-ui.icon name="cloud" style="color:var(--acc)" />
                    <div class="tx">
                        <b x-text="st ? 'Saved on this phone' : 'Use the app without signal'"></b>
                        <span x-show="!st && !busy">Download every chart, setlist and practice page so they open offline.</span>
                        <span x-show="st && !busy"><span x-text="'Last updated ' + (st ? when(st.at) : '')"></span><span x-show="stale" style="color:var(--acc)"> · newer songs are available</span></span>
                        <span x-show="busy" x-text="'Downloading ' + what + ' · ' + p + '%'"></span>
                    </div>
                    <button type="button" class="pill" :class="{ acc: !st || stale }" :disabled="busy" x-on:click="go()" x-text="busy ? '…' : (st ? 'Update' : 'Download')"></button>
                </div>
                <div x-show="busy" style="height:4px;margin:0 16px 12px;border-radius:2px;background:rgba(255,255,255,.08);overflow:hidden"><div style="height:100%;background:var(--acc);transition:width .2s" :style="'width:' + p + '%'"></div></div>
                <div class="opt" x-show="st" style="display:none">
                    <x-ui.icon name="doc" style="color:var(--acc)" />
                    <div class="tx"><b>What's kept</b><span x-text="st ? st.songs + ' songs · ' + st.setlists + ' setlists' + (st.tracks ? ' · ' + st.tracks + ' practice tracks (' + size(st.bytes) + ')' : ' · no practice audio') : ''"></span></div>
                </div>
                <label class="opt" x-show="st" style="cursor:pointer;display:none">
                    <x-ui.icon name="cloud" style="color:var(--acc)" />
                    <div class="tx"><b>Update on Wi-Fi</b><span x-text="wifi === null ? 'Only when this browser can confirm Wi-Fi. If it can\'t, tap Update. Never on mobile data.' : 'Keeps this up to date by itself. Never on mobile data.'"></span></div>
                    <input type="checkbox" x-model="auto" x-on:change="setAuto()" style="width:22px;height:22px;accent-color:var(--acc)">
                </label>
                <label class="opt" x-show="info && info.tracks > 0" style="cursor:pointer;display:none">
                    <x-ui.icon name="wave" style="color:var(--acc)" />
                    <div class="tx"><b>Include practice tracks</b><span x-text="info ? 'The audio of ' + info.tracks + ' songs, about ' + size(info.bytes) + '. Use Wi-Fi.' : ''"></span></div>
                    <input type="checkbox" x-model="withTracks" :disabled="busy" style="width:22px;height:22px;accent-color:var(--acc)">
                </label>
                <button type="button" class="opt" x-show="st" style="display:none;width:100%;text-align:left;color:var(--red)" x-on:click="drop()" data-confirm-ok="Remove" data-confirm="Remove everything saved on this phone? You can download it again later.">
                    <x-ui.icon name="trash" style="color:var(--red)" />
                    <div class="tx"><b>Remove from this phone</b><span>Frees the space. Your songs on the server are untouched.</span></div>
                </button>
                <p x-show="err" x-text="err" style="margin:0;padding:0 16px 12px;font-size:13px;color:var(--red)"></p>
            </div>
        </template>
    </div>

    @can('manage-people')
    <x-ui.section-header title="Team" />
    <div class="card">
        <a class="opt" style="border-top:0;color:inherit;text-decoration:none" href="{{ route('people') }}" wire:navigate>
            <x-ui.icon name="user" style="color:var(--acc)" />
            <div class="tx"><b>People</b><span>Invite, roles and PIN resets · admins only</span></div>
            <x-ui.icon name="chr" style="color:var(--t3)" />
        </a>
    </div>

    <x-ui.section-header title="Backup" />
    <div class="card">
        {{-- a plain link: the file is built when it is asked for. `download` keeps it out of wire:navigate and prerendering --}}
        <a class="opt" style="border-top:0;color:inherit;text-decoration:none" href="{{ route('backup.download') }}" download>
            <x-ui.icon name="cloud" style="color:var(--acc)" />
            <div class="tx"><b>Download a backup</b><span>{{ $songCount }} {{ \Illuminate\Support\Str::plural('song', $songCount) }} and {{ $setlistCount }} {{ \Illuminate\Support\Str::plural('setlist', $setlistCount) }}, in one file</span></div>
            <x-ui.icon name="chr" style="color:var(--t3)" />
        </a>
        @if ($zipOk)
            {{-- a zip of the same file plus the audio: built when asked for, so it can take a moment and be large --}}
            <a class="opt" href="{{ route('backup.download.tracks') }}" download x-data="{ busy: false }" x-on:click="busy = true; setTimeout(() => busy = false, 4000)" style="color:inherit;text-decoration:none">
                <x-ui.icon name="wave" style="color:var(--acc)" />
                <div class="tx"><b>Download with practice tracks</b><span x-show="!busy">Also the audio of {{ $trackSets }} {{ \Illuminate\Support\Str::plural('song', $trackSets) }}, about {{ \Illuminate\Support\Number::fileSize($trackBytes) }}</span><span x-show="busy" style="display:none">Getting it ready. The download starts in a moment…</span></div>
                <x-ui.icon name="chr" style="color:var(--t3)" />
            </a>
        @endif
        <label class="opt" for="backupFile" style="cursor:pointer" wire:target="file">
            <x-ui.icon name="upload" style="color:var(--acc)" />
            <div class="tx"><b>Restore from a backup</b><span wire:loading.remove wire:target="file">Choose the file you downloaded (either kind). Nothing changes until you confirm.</span><span wire:loading wire:target="file" style="display:none">Reading the file…</span></div>
            <x-ui.icon name="chr" style="color:var(--t3)" />
            <input id="backupFile" type="file" accept=".json,.zip,application/json,application/zip" wire:model="file" hidden x-on:click="$el.value = ''">
        </label>
        <p style="margin:0;padding:10px 16px 14px;font-size:12.5px;line-height:1.45;color:var(--t3)">The everyday backup has charts, keys, sung orders, setlists, leaders and transitions. The one with practice tracks also has the audio and practice timing, so it is much bigger.</p>
    </div>
    @endcan

    <x-ui.sheet name="pin" title="Change your PIN" sub="4 to 6 numbers">
        <form wire:submit="changePin" x-on:close-sheet.window="$wire.cancelPin()" autocomplete="off">
            @foreach ([['pinNow', 'Current PIN', 'current-password'], ['pinNew', 'New PIN', 'new-password'], ['pinAgain', 'New PIN again', 'new-password']] as [$f, $label, $ac])
                <div class="lbl" @style(['margin-top:4px' => $loop->first])>{{ $label }}</div>
                <div @class(['field', 'bad' => $errors->has($f)])>
                    <input type="password" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="{{ $ac }}" wire:model="{{ $f }}" aria-label="{{ $label }}" style="letter-spacing:.3em;font-size:18px">
                </div>
                @error($f)<div class="errmsg">{{ $message }}</div>@enderror
            @endforeach
            <button type="submit" class="btn acc" style="margin-top:18px">Change PIN</button>
        </form>
    </x-ui.sheet>

    <div style="padding:24px 20px 40px">
        <button type="button" class="btn" style="color:var(--red);width:100%;height:48px;margin:0" x-data x-on:click="window.apOffline?.clear()" wire:click="signOut">Sign out of this phone</button>
    </div>
    @can('manage-people')
    <x-ui.sheet name="restore" title="Restore backup" :sub="$preview && $preview['made'] ? 'made '.\Illuminate\Support\Carbon::parse($preview['made'])->format('j M Y') : null">
        @if ($preview)
            <div class="card" style="margin:12px 0 0">
                <div class="opt" style="border-top:0">
                    <x-ui.icon name="music" style="color:var(--acc)" />
                    <div class="tx"><b>{{ $preview['songs'] }} {{ \Illuminate\Support\Str::plural('song', $preview['songs']) }}</b><span>{{ $preview['songs_new'] }} new · {{ $preview['songs_here'] }} already here</span></div>
                </div>
                <div class="opt">
                    <x-ui.icon name="list" style="color:var(--acc)" />
                    <div class="tx"><b>{{ $preview['setlists'] }} {{ \Illuminate\Support\Str::plural('setlist', $preview['setlists']) }}</b><span>{{ $preview['setlists_new'] }} new · {{ $preview['setlists_here'] }} already here</span></div>
                </div>
                @if ($preview['tracks'])
                    <div class="opt">
                        <x-ui.icon name="wave" style="color:var(--acc)" />
                        <div class="tx"><b>{{ $preview['tracks'] }} practice {{ \Illuminate\Support\Str::plural('track', $preview['tracks']) }}</b><span>{{ $preview['tracks_new'] }} new · {{ $preview['tracks_here'] }} already here · {{ \Illuminate\Support\Number::fileSize($preview['tracks_bytes']) }}</span></div>
                    </div>
                @endif
            </div>

            <div class="seg" style="margin:14px 0 8px" role="tablist">
                <button type="button" role="tab" @class(['on' => $mode === 'add']) wire:click="$set('mode', 'add')">Add what's missing</button>
                <button type="button" role="tab" @class(['on' => $mode === 'replace']) wire:click="$set('mode', 'replace')">Replace matching</button>
            </div>
            <p style="margin:0 0 6px;font-size:13.5px;line-height:1.45;color:var(--t2)">
                @if ($mode === 'add')
                    Songs and setlists you already have stay exactly as they are. Only the ones that are missing are added.
                @else
                    A song with the same address, a setlist with the same name and date, and practice tracks for the same song, take the backup's version. Your edits to those are lost.
                @endif
                Nothing is ever deleted.
            </p>
            @if ($preview['people_missing'])
                <p style="margin:0 0 6px;font-size:12.5px;line-height:1.45;color:var(--t3)">{{ $preview['people_missing'] }} {{ \Illuminate\Support\Str::plural('person', $preview['people_missing']) }} named in the file {{ $preview['people_missing'] === 1 ? 'is' : 'are' }} not on this team, so their leader keys and leader names are left out.</p>
            @endif

            {{-- two buttons, not one with a changing wire:confirm: Livewire keeps a confirm it has seen, so going back to "Add" would still ask --}}
            @if ($mode === 'replace')
                <button type="button" class="anext" style="width:100%" wire:key="restore-replace" wire:click="restore" wire:loading.attr="disabled" wire:target="restore"
                    data-confirm-ok="Replace" data-confirm="Replace the songs and setlists that match? Your changes to those will be lost.">
                    <span wire:loading.remove wire:target="restore">Restore and replace</span><span wire:loading wire:target="restore" style="display:none">Restoring…</span>
                </button>
            @else
                <button type="button" class="anext" style="width:100%" wire:key="restore-add" wire:click="restore" wire:loading.attr="disabled" wire:target="restore">
                    <span wire:loading.remove wire:target="restore">Restore</span><span wire:loading wire:target="restore" style="display:none">Restoring…</span>
                </button>
            @endif
            <button type="button" class="btn" style="width:100%;margin:8px 0 0" wire:click="cancelRestore">Cancel</button>
        @endif
    </x-ui.sheet>
    @endcan
</div>
