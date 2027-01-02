// Key and capo that change at once. The dock redraws the chords on the page itself (the same rules as
// App\Services\Chords), then saves to the server a moment after the last tap. When the server's redraw
// lands it should match; if more taps came while it was on its way, the chords are put back to what
// was last chosen straight after, in the same frame, so nothing flickers.

const SHARP = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];
const FLAT = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'Gb', 'G', 'Ab', 'A', 'Bb', 'B'];
const FLAT_KEYS = ['F', 'Bb', 'Eb', 'Ab', 'Db', 'Gb', 'Dm', 'Gm'];
const MINOR = ['Cm', 'C#m', 'Dm', 'Ebm', 'Em', 'Fm', 'F#m', 'Gm', 'G#m', 'Am', 'Bbm', 'Bm'];

const minor = (k) => k.length > 1 && k.endsWith('m');

export function index(note) {
    const n = minor(note) ? note.slice(0, -1) : note;
    const i = SHARP.indexOf(n);
    return i >= 0 ? i : FLAT.indexOf(n);
}

export const prefersFlats = (key) => FLAT_KEYS.includes(key);

export function shiftKey(key, by) {
    const i = (((index(key) + by) % 12) + 12) % 12;
    if (minor(key)) return MINOR[i];
    return (prefersFlats(key) || FLAT_KEYS.includes(FLAT[i]) ? FLAT : SHARP)[i];
}

export function transpose(chord, steps, flats) {
    const names = flats ? FLAT : SHARP;
    return chord.replace(/[A-G][#b]?/g, (n) => {
        const i = index(n);
        return i < 0 ? n : names[(((i + steps) % 12) + 12) % 12];
    });
}

// one hook for every dock: tell them when Livewire has redrawn a component
const hook = () => window.Livewire.hook('morphed', ({ el }) => window.dispatchEvent(new CustomEvent('lw-morphed', { detail: el })));
if (window.Livewire?.hook) hook();
else document.addEventListener('livewire:init', hook);

document.addEventListener('alpine:init', () => {
    window.Alpine.data('quickKey', () => ({
        dock: false,
        want: null,   // { item, key, capo }: what was last chosen
        shown: null,  // what the chords on the page are drawn in now
        timer: null,

        init() {
            this.want = this.read();
            this.shown = { ...this.want };
            this._m = () => this.morphed();
            this._p = (e) => this.pickKey(e.detail);
            window.addEventListener('lw-morphed', this._m);
            window.addEventListener('qk-pick', this._p);
        },

        destroy() {
            window.removeEventListener('lw-morphed', this._m);
            window.removeEventListener('qk-pick', this._p);
            clearTimeout(this.timer);
        },

        read() {
            const d = this.$root.dataset;
            return { item: d.item ?? '', key: d.key, capo: +d.capo || 0 };
        },

        // the chords and labels this dock looks after: the page's chart, not the songs drawn off screen
        chords() { return document.querySelectorAll('.chart .ch:not(.slghost *)'); },

        busy() { return !!document.querySelector('[data-swipe-pending]'); },

        keyBy(n) {
            if (this.busy()) return;
            if ('keyLocked' in this.$root.dataset) return this.$wire.keyUp();   // the server explains why not
            this.choose({ key: shiftKey(this.want.key, n) });
        },

        pickKey(k) {
            if (this.busy() || !document.contains(this.$root)) return;
            if ('keyLocked' in this.$root.dataset) return this.$wire.keyUp();
            this.choose({ key: k });
        },

        capoBy(n) {
            if (this.busy()) return;
            this.choose({ capo: Math.max(0, Math.min(7, this.want.capo + n)) });
        },

        // taps not yet saved: until the server has them, its redraws are older than what the phone shows
        dirty: false,

        choose(change) {
            this.want = { ...this.want, ...change };
            this.dirty = true;
            this.paint(this.shown, this.want);
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.save(), 350);
        },

        save() {
            const w = { ...this.want };
            const sent = w.item !== '' ? this.$wire.quick(+w.item, w.key, w.capo) : this.$wire.quick(w.key, w.capo);
            const same = () => this.want.key === w.key && this.want.capo === w.capo;
            Promise.resolve(sent).finally(() => { if (same()) this.dirty = false; });
        },

        morphed() {
            if (!document.contains(this.$root)) return;
            const r = this.read();
            this.shown = r;                                     // the server has just drawn the page in r
            // another song now, or the key was changed some other way (a leader's key, the live band): take the server's
            if (r.item !== this.want.item || !this.dirty) { this.want = { ...r }; this.dirty = false; clearTimeout(this.timer); return; }
            if (r.key !== this.want.key || r.capo !== this.want.capo) this.paint(r, this.want);   // taps still on their way: keep them
        },

        paint(from, to) {
            if (from.key === to.key && from.capo === to.capo) return;
            const a = shiftKey(from.key, -from.capo), b = shiftKey(to.key, -to.capo);
            const steps = index(b) - index(a), flats = prefersFlats(b);
            if (a !== b) {
                this.chords().forEach((c) => {
                    const t = c.textContent;
                    if (t.trim() !== '') c.textContent = transpose(t, steps, flats);
                });
            }
            // a transition is written in the song's key, not the capo shapes
            const ks = index(to.key) - index(from.key);
            if (ks % 12 !== 0) document.querySelectorAll('.trline span').forEach((c) => (c.textContent = transpose(c.textContent, ks, prefersFlats(to.key))));

            this.$root.querySelector('.kv').textContent = to.key;
            this.$root.querySelector('.cv').textContent = to.capo;
            document.querySelectorAll('.kgrid [data-k]').forEach((b) => b.classList.toggle('on', b.dataset.k === to.key));
            this.shown = { ...to };
        },
    }));
});
