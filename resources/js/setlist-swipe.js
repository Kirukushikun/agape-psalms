// Swipe between the songs of a setlist: left = next, right = previous (port of the v2 mockup).
// The page is a Livewire component; this animates the track and then asks the server to change song.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('setlistSwipe', () => ({
        g: null,
        dragged: false,

        get track() { return this.$refs.track; },

        peeks(dx) {
            const { i, count } = this.$wire;
            this.$refs.peekR.style.opacity = dx < 0 && i < count - 1 ? Math.min(1, -dx / 90) : 0;
            this.$refs.peekL.style.opacity = dx > 0 && i > 0 ? Math.min(1, dx / 90) : 0;
        },

        pts: 0,

        down(e) {
            this.pts++;
            if (this.pts > 1) { this.cancel(); return; }   // a second finger: it is a pinch, not a swipe
            if (e.target.closest('input, button, a, [data-tropen]')) return;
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
                    this.track.style.transition = 'none';
                } else return;
            }
            const { i, count } = this.$wire;
            const edge = (dx < 0 && i === count - 1) || (dx > 0 && i === 0);
            g.dx = dx;
            this.track.style.transform = `translateX(${edge ? dx * 0.25 : dx}px)`;
            this.peeks(dx);
        },

        cancel() {
            if (this.g?.h) { this.track.style.transition = 'transform .2s ease-out'; this.track.style.transform = ''; }
            this.g = null;
            this.peeks(0);
        },

        up() {
            this.pts = Math.max(0, this.pts - 1);
            const g = this.g;
            if (!g) return;
            this.g = null;
            this.peeks(0);
            if (!g.h) return;
            this.dragged = true;
            setTimeout(() => (this.dragged = false), 60);
            if (g.dx < -90) this.go(this.$wire.i + 1, -1);
            else if (g.dx > 90) this.go(this.$wire.i - 1, 1);
            else {
                this.track.style.transition = 'transform .25s ease-out';
                this.track.style.transform = '';
            }
        },

        async go(n, dir) {
            const tr = this.track;
            if (n < 0 || n >= this.$wire.count) {
                tr.style.transition = 'transform .3s cubic-bezier(.2,.9,.3,1.2)';
                tr.style.transform = '';
                return;
            }
            tr.style.transition = 'transform .22s ease-in, opacity .22s';
            tr.style.transform = `translateX(${dir * 110}%)`;
            tr.style.opacity = 0;
            await new Promise((r) => setTimeout(r, 220));
            const base = this.$root.dataset.base;
            if (!navigator.onLine) {
                // no server to ask: open the saved copy of that song's page
                location.assign(`${base}/${n + 1}`);
                return;
            }
            await this.$wire.go(n);
            history.replaceState(null, '', `${base}/${n + 1}`);
            window.scrollTo(0, 0);
            const t = this.track;
            t.style.transition = 'none';
            t.style.transform = `translateX(${-dir * 35}%)`;
            requestAnimationFrame(() => requestAnimationFrame(() => {
                t.style.transition = 'transform .32s cubic-bezier(.2,.8,.2,1), opacity .32s';
                t.style.transform = '';
                t.style.opacity = 1;
            }));
        },
    }));
});
