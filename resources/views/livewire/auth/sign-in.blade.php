<div class="authwrap"
     x-data="{
        pin: '', lock: false, state: '', msg: '', msgClass: '',
        reset() { this.pin = ''; this.state = ''; this.msg = ''; this.msgClass = ''; this.lock = false },
        async key(k) {
            if (this.lock || $wire.who === null) return;
            if (k === 'b') this.pin = this.pin.slice(0, -1);
            else if (k === 'x') this.pin = '';
            else if (this.pin.length < 4) this.pin += k;
            if (this.pin.length < 4) return;
            this.lock = true;
            const r = await $wire.attempt(this.pin);
            if (r.status === 'ok') {
                this.state = 'ok'; this.msgClass = 'ok'; this.msg = 'Signed in';
                setTimeout(() => $wire.enter(), 1200);
                return;
            }
            this.state = 'bad'; this.msgClass = 'bad';
            this.msg = r.status === 'locked' ? `Too many tries · wait ${r.wait >= 120 ? Math.ceil(r.wait / 60) + ' minutes' : (r.wait || 30) + ' seconds'}`
                : `Wrong PIN · ${r.left} ${r.left === 1 ? 'try' : 'tries'} left`;
            setTimeout(() => { this.pin = ''; this.state = ''; if (r.status !== 'locked') this.lock = false }, 450);
            if (r.status === 'locked') setTimeout(() => this.reset(), Math.min(r.wait || 30, 30) * 1000);
        }
     }"
     x-on:pin-key.window="key($event.detail.key)">
    <div class="abg"></div>

    <div class="auth {{ $who !== null ? 'away' : '' }}">
        <div class="brand"><span class="wm" role="img" aria-label="Agape Psalms" style="height:24px"></span></div>
        <h2>Who's here?</h2>
        <p class="lede">Tap your name to sign in on this phone.</p>
        <div class="who">
            @foreach ($team as $p)
                <button type="button" wire:key="who-{{ $p->id }}" x-on:click="reset(); $wire.select({{ $p->id }})">
                    <x-ui.avatar :name="$p->name" :color="$p->gradient()" :size="54" />
                    {{ $p->name }}<small>{{ $p->instrument }}</small>
                </button>
            @endforeach
        </div>
        <p class="afoot">Not on the list? Ask a leader for an invite.</p>
    </div>

    <div class="auth {{ $who === null ? 'right' : '' }}">
        <button type="button" class="ib sm aback" aria-label="Back to names" x-on:click="reset(); $wire.back()"><x-ui.icon name="chl" /></button>
        @if ($me)
            <div class="pinhead">
                <x-ui.avatar :name="$me->name" :color="$me->gradient()" :size="72" />
                <h3>Hi {{ $me->name }}</h3>
                <p>Enter your PIN</p>
            </div>
        @else
            <div class="pinhead"></div>
        @endif
        <div class="dots" :class="state" aria-hidden="true"><template x-for="i in 4"><i :class="{ f: i <= pin.length }"></i></template></div>
        <div class="pmsg" :class="msgClass" x-text="msg" role="status"></div>
        <x-ui.pin-pad />
        <p class="afoot">Forgot your PIN? <b>A leader can reset it.</b><br>You'll stay signed in on this phone.</p>
    </div>
</div>
