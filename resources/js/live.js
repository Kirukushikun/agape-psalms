// Live mode: the operator taps a section and every phone jumps to it.
//
// The server decides (App\Services\Live checks that the tap comes from the current operator) and tells
// everyone over Reverb. Phones sync by SECTION, never by scroll position: each one scrolls its own
// layout to that section's header. If a phone sleeps or loses signal it asks /live/state to catch up.
import { getEcho } from './echo';

const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];

export function initLive({ role, wire, index, session, stateUrl, liveUrl, home }) {
    let cur = index;          // where the band is (follower) or where I am (operator)
    let here = 0;
    const secs = () => $$('.lsec');
    const last = () => secs().length - 1;
    const following = () => role === 'operator' || wire.following;

    // put the section's header near the top, so it is the first thing seen
    function center(smooth = true) {
        const sec = secs()[cur];
        if (!sec) return;
        window.scrollTo({ top: sec.getBoundingClientRect().top + window.scrollY - 96, behavior: smooth ? 'smooth' : 'auto' });
    }

    function paint() {
        secs().forEach((x, i) => x.classList.toggle('on', following() && i === cur));
        if (role === 'operator') {
            $$('#opDock .sc').forEach((b) => {
                const j = +b.dataset.i;
                b.className = 'sc' + (j === cur ? ' on' : j < cur ? ' done' : j === cur + 1 ? ' nx' : '');
                if (j === cur) b.scrollIntoView({ inline: 'center', block: 'nearest' });   // a long song's dock scrolls sideways
            });
        } else {
            const name = secs()[cur]?.dataset.name;
            const where = $('#fwWhere');
            if (where && name) where.textContent = (following() ? 'Now on ' : 'Band is on ') + name;
        }
    }

    function move(i, { scroll = true } = {}) {
        cur = Math.max(0, Math.min(last(), i));
        paint();
        if (scroll && following()) setTimeout(center, role === 'operator' ? 0 : 180);
    }

    function count() {
        const el = $('#liveHere');
        if (el) el.textContent = `${Math.max(0, here - 1)} following`;
    }

    const bye = (msg, to) => { window.toast(msg); setTimeout(() => location.assign(to), 1600); };

    // ---- what the server says --------------------------------------------------------------------
    const ch = getEcho().join('live')
        .here((u) => { here = u.length; count(); })
        .joining(() => { here++; count(); })
        .leaving(() => { here = Math.max(0, here - 1); count(); })
        .listen('.section', (e) => {
            if (e.session !== session) return;
            latest = e.index;
            if (role === 'follower') move(e.index);
        })
        .listen('.song', (e) => { if (e.session === session) location.reload(); })
        .listen('.operator', (e) => { if (e.session === session) location.assign(liveUrl); })
        .listen('.ended', (e) => { if (e.session === session) bye('Live has ended', home); });

    let latest = index;

    // catch up after sleeping, a dropped connection, or a missed message
    async function resync() {
        try {
            const r = await fetch(stateUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!r.ok) return;
            const s = await r.json();
            if (!s.live) return bye('Live has ended', home);
            if (s.session !== session || s.song !== window.__liveSong) return location.reload();
            if (s.operator !== window.__liveOperator) return location.assign(liveUrl);
            latest = s.index;
            if (role === 'follower' && following() && s.index !== cur) move(s.index);
        } catch (_) { /* offline: try again later */ }
    }
    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && resync());
    window.addEventListener('online', resync);
    getEcho().connector.pusher.connection.bind('connected', resync);
    setInterval(resync, 20000);

    // ---- what I do -------------------------------------------------------------------------------
    if (role === 'operator') {
        $('#opDock').addEventListener('click', async (e) => {
            const b = e.target.closest('.sc');
            if (!b) return;
            move(+b.dataset.i);
            const ok = await wire.go(+b.dataset.i);
            if (ok === false) location.assign(liveUrl);   // someone else has the role now
        });
    }

    // buttons that change what the page shows ask the server, then the page is painted again
    window.liveAct = async (name, ...args) => {
        await wire[name](...args);
        if (name === 'rejoin') await resync();
        cur = name === 'rejoin' ? latest : cur;
        requestAnimationFrame(() => { paint(); if (name === 'rejoin') center(false); });
    };

    requestAnimationFrame(() => { paint(); center(false); });
    return ch;
}
