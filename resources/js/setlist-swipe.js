// Swipe between the songs of a setlist: left = next, right = previous (port of the v2 mockup).
// The songs either side are already drawn just off screen (.slghost), so the track slides straight
// onto the next song while the server is asked for it. When Livewire's redraw lands, the same song is
// now the real page: the track is put back in place in that same frame, so the swap can't be seen.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('setlistSwipe', () => ({
        g: null,
        dragged: false,
        pts: 0,
        pending: null,

        get track() { return this.$refs.track; },

        init() {
            this._m = (e) => { if (this.pending && this.$root.contains(e.detail)) this.landed(); };
            window.addEventListener('lw-morphed', this._m);
        },

        destroy() { window.removeEventListener('lw-morphed', this._m); },

        // the songs off screen line up with the top of the screen, wherever the page is scrolled to
        level() { this.track.style.setProperty('--gy', `${window.scrollY}px`); },

        down(e) {
            this.pts++;
            if (this.pts > 1) { this.cancel(); return; }   // a second finger: it is a pinch, not a swipe
            if (this.pending || e.target.closest('input, button, a, [data-tropen]')) return;
            this.g = { x: e.clientX, y: e.clientY, h: false, dx: 0 };
        },

        move(e) {
            const g = this.g;
            if (!g) return;
            const dx = e.clientX - g.x, dy = e.clientY - g.y;
            if (!g.h) {
                if (Math.abs(dx) > 10 && Math.abs(dx) > Math.abs(dy) * 1.3) {
                    g.h = true;
                    e.currentTarget.setPointerCapture(e.pointerId);
                    this.level();
                    this.track.style.transition = 'none';
                } else return;
            }
            const { i, count } = this.$wire;
            const edge = (dx < 0 && i === count - 1) || (dx > 0 && i === 0);
            g.dx = dx;
            this.track.style.transform = `translateX(${edge ? dx * 0.25 : dx}px)`;
        },

        cancel() {
            if (this.g?.h) { this.track.style.transition = 'transform .2s ease-out'; this.track.style.transform = ''; }
            this.g = null;
        },

        up() {
            this.pts = Math.max(0, this.pts - 1);
            const g = this.g;
            if (!g) return;
            this.g = null;
            if (!g.h) return;
            this.dragged = true;
            setTimeout(() => (this.dragged = false), 60);
            const w = this.track.offsetWidth;
            if (g.dx < -Math.min(90, w * 0.22)) this.go(this.$wire.i + 1, -1);
            else if (g.dx > Math.min(90, w * 0.22)) this.go(this.$wire.i - 1, 1);
            else {
                this.track.style.transition = 'transform .25s ease-out';
                this.track.style.transform = '';
            }
        },

        go(n, dir) {
            const tr = this.track;
            if (this.pending) return;
            if (n < 0 || n >= this.$wire.count) {
                tr.style.transition = 'transform .3s cubic-bezier(.2,.9,.3,1.2)';
                tr.style.transform = '';
                return;
            }
            const base = this.$root.dataset.base;
            if (!navigator.onLine) {
                location.assign(`${base}/${n + 1}`);   // no server to ask: open the saved copy of that song's page
                return;
            }
            if (!tr.style.transform) this.level();   // the Next button: nothing was dragged yet
            tr.style.transition = 'transform .24s cubic-bezier(.2,.8,.2,1)';
            tr.style.transform = `translateX(${dir * 100}%)`;
            this.pending = { n };
            this.$root.dataset.swipePending = '';

            // show the key and capo of the song coming in straight away
            const gh = tr.querySelector(`.slghost.${dir < 0 ? 'r' : 'l'}`);
            const dock = this.$root.querySelector('.dock');
            if (gh && dock) {
                dock.querySelector('.kv').textContent = gh.dataset.key;
                dock.querySelector('.cv').textContent = gh.dataset.capo;
            }
            history.replaceState(null, '', `${base}/${n + 1}`);
            this.$wire.go(n).catch(() => location.assign(`${base}/${n + 1}`));
        },

        // the server's page for the new song is in: it is what the off-screen copy showed, so put the track back
        landed() {
            this.pending = null;
            delete this.$root.dataset.swipePending;
            const t = this.track;
            t.style.transition = 'none';
            t.style.transform = '';
            t.style.removeProperty('--gy');
            window.scrollTo({ top: 0, behavior: 'instant' });
        },
    }));
});
