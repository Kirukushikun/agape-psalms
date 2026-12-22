<div class="authwrap"
     x-data="{
        pin: '', state: '', msg: '', msgClass: '', busy: false,
        get n() { return Math.max(4, Math.min(6, this.pin.length + (this.pin.length < 6 ? 1 : 0))) },
        key(k) {
            if (this.busy || $wire.step === 'done') return;
            if (k === 'b') this.pin = this.pin.slice(0, -1);
            else if (k === 'x') this.pin = '';
            else if (this.pin.length < 6) this.pin += k;
            this.msg = '';
        },
        async next() {
            if (this.pin.length < 4 || this.busy) return;
            this.busy = true;
            const r = await $wire.next(this.pin);
            if (r === 'mismatch') {
                this.state = 'bad'; this.msgClass = 'bad'; this.msg = 'That didn\'t match. Make it again.';
                setTimeout(() => { this.pin = ''; this.state = ''; this.busy = false }, 900);
                return;
            }
            this.pin = ''; this.busy = false;
        }
     }"
     x-on:pin-key.window="key($event.detail.key)">
    <div class="abg"></div>

    <div class="auth {{ $step === 'done' ? 'away' : '' }}">
        <div class="brand"><span class="wm" role="img" aria-label="Agape Psalms" style="height:24px"></span></div>
        <div class="invite">
            <x-ui.avatar name="Mark" color="linear-gradient(140deg,#86EFAC,#15803D)" :size="44" />
            <div><b>Mark invited you</b><span>Agape worship team</span></div>
            <x-ui.role-badge role="Member" />
        </div>
        @if ($step === 'confirm')
            <h2 style="font-size:26px;margin-top:22px">Type it again</h2>
            <p class="lede">Just to be sure.</p>
        @else
            <h2 style="font-size:26px;margin-top:22px">Hi Ana, make a PIN</h2>
            <p class="lede">4 to 6 digits. You'll use it on a new phone.</p>
        @endif
        <div class="dots" :class="state" style="margin-top:20px" aria-hidden="true"><template x-for="i in n"><i :class="{ f: i <= pin.length }"></i></template></div>
        <div class="pmsg" :class="msgClass" x-text="msg" role="status"></div>
        <x-ui.pin-pad style="margin-top:8px" />
        <button type="button" class="anext" :disabled="pin.length < 4 || busy" x-on:click="next()">{{ $step === 'confirm' ? 'Done' : 'Next' }}</button>
    </div>

    <div class="auth {{ $step === 'done' ? '' : 'right' }}">
        <div class="done">
            <div class="ck"><x-ui.icon name="check" /></div>
            <h3>You're in, Ana</h3>
            <p>This phone stays signed in. If you forget your PIN, a leader can reset it.</p>
        </div>
        <button type="button" class="anext" wire:click="open">Open the songbook</button>
    </div>
</div>
