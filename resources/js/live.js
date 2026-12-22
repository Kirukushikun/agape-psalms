// Live mode (Step 12): the operator taps a section and every follower's screen jumps to it.
// Ported from the v2 mockup. The scaffold has no server, so the two pages talk to each other through
// a BroadcastChannel: open /live/operator and /live/follower in two tabs to see it work.
// The real version syncs by section over Laravel Reverb (Phase 5), never by scroll position.
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];

const KEY = 'agape.live.cur';

export function initLive({ role, start = 2 }) {
    const secs = $$('.lsec');
    const last = secs.length - 1;
    const stored = parseInt(localStorage.getItem(KEY) ?? '', 10);
    let cur = Number.isInteger(stored) && stored >= 0 && stored <= last ? stored : start;
    let following = true;
    const ch = 'BroadcastChannel' in window ? new BroadcastChannel('agape-live') : null;

    // put the current section's header near the top, so it is the first thing seen
    function center(smooth = true) {
        const sec = secs[cur];
        if (!sec) return;
        window.scrollTo({ top: sec.getBoundingClientRect().top + window.scrollY - 96, behavior: smooth ? 'smooth' : 'auto' });
    }

    function paint() {
        secs.forEach((x, i) => x.classList.toggle('on', role === 'operator' ? i === cur : following && i === cur));
        if (role === 'operator') {
            $$('#opDock .sc').forEach((b) => {
                const j = +b.dataset.i;
                b.className = 'sc' + (j === cur ? ' on' : j < cur ? ' done' : j === cur + 1 ? ' nx' : '');
            });
        } else {
            $('#fwWhere').textContent = (following ? 'Now on ' : 'Ana is on ') + secs[cur].dataset.name;
        }
    }

    function go(i, { broadcast = true } = {}) {
        cur = Math.max(0, Math.min(last, i));
        paint();
        if (role === 'operator') {
            center();
            if (broadcast) {
                localStorage.setItem(KEY, String(cur));
                ch?.postMessage({ i: cur });
            }
        } else if (following) {
            setTimeout(center, 180);
        }
    }

    if (role === 'operator') {
        $('#opDock').addEventListener('click', (e) => {
            const b = e.target.closest('.sc');
            if (b) go(+b.dataset.i);
        });
        // the other pages hear about the first section too, so a follower opened later starts in step
        localStorage.setItem(KEY, String(cur));
    } else {
        ch?.addEventListener('message', (e) => go(e.data.i, { broadcast: false }));
        $('#fwLeave').addEventListener('click', () => {
            following = !following;
            $('#fwDock').classList.toggle('off', !following);
            $('#fwLive').classList.toggle('idle', !following);
            $('#fwState').textContent = 'Following Ana';
            $('#fwLeave').textContent = following ? 'Leave' : 'Rejoin';
            // rejoining jumps back to wherever the band is now
            const stored = parseInt(localStorage.getItem(KEY) ?? '', 10);
            if (following && Number.isInteger(stored)) cur = Math.max(0, Math.min(last, stored));
            go(cur, { broadcast: false });
        });
    }

    requestAnimationFrame(() => {
        paint();
        center(false);
    });
}
