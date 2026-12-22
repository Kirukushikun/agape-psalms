// "Someone changed this": a banner with Refresh when another person saves a setlist or a chart that
// the page on screen was drawn from. Nothing is swapped in unasked, so no one's reading or playing is
// interrupted.
//
// Pages say what they show with data-watch='{"setlist:3": <version>, "song:7": <version>}' (App\Support\Revisions).
// A change arrives two ways: pushed on the live channel (instant), and pulled from /changes when the phone
// comes back to the app or reconnects (so a missed push never leaves a page quietly out of date).
import { getEcho } from './echo';

const me = () => Number(document.querySelector('meta[name="user-id"]')?.content) || 0;
const known = {};      // key -> newest revision heard of {v, by, name, title, gone}
let dismissed = 0;     // the version the person waved away
let bar = null;

const page = () => document.querySelector('[data-watch]');
const watched = () => {
    try { return JSON.parse(page()?.dataset.watch || '{}'); } catch { return {}; }
};

/** The newest change by someone else that this page does not show yet, or null. */
function stale() {
    let hit = null;
    for (const [key, drawn] of Object.entries(watched())) {
        const r = known[key];
        if (r && r.v > drawn && r.by !== me() && (!hit || r.v > hit.v)) hit = { ...r, key };
    }
    return hit;
}

const el = (tag, cls, text) => Object.assign(document.createElement(tag), { className: cls || '', textContent: text ?? '' });

function words(hit, editing) {
    const who = hit.name || 'Someone';
    const what = hit.title ? ` ${hit.title}` : '';
    if (hit.gone) return [`${who} deleted${what || ' this'}`, null];
    if (hit.key.startsWith('song:')) return [`${who} changed the chart${hit.title ? ` of ${hit.title}` : ''}`, editing ? 'Saving yours will replace their changes.' : null];
    return [`${who} updated${what || ' the setlist'}`, null];
}

function show(hit) {
    if (!bar || !bar.isConnected) {
        bar = el('div', 'chgbar');
        bar.setAttribute('role', 'status');
        document.body.appendChild(bar);
    }
    const editing = page()?.hasAttribute('data-watch-editing');
    const [line, note] = words(hit, editing);
    const text = el('div', 'chgtx');
    text.append(el('b', '', line));
    if (note) text.append(el('small', '', note));
    const go = el('button', 'chgbtn', hit.gone ? 'Back' : editing ? 'Reload' : 'Refresh');
    go.type = 'button';
    go.onclick = () => apply(hit);
    const x = el('button', 'chgx', '×');
    x.type = 'button';
    x.setAttribute('aria-label', 'Dismiss');
    x.onclick = () => { dismissed = hit.v; evaluate(); };
    bar.replaceChildren(text, go, x);
    bar.hidden = false;
}

function evaluate() {
    const hit = stale();
    if (hit && hit.v > dismissed) show(hit);
    else if (bar) bar.hidden = true;
}

async function apply(hit) {
    const root = page();
    const home = root?.dataset.watchHome;
    const primary = Object.keys(watched())[0];
    // the page's own setlist or song is gone: there is nothing to refresh into
    if (hit.gone && hit.key === primary && home) {
        if (window.Livewire) window.Livewire.navigate(home); else location.href = home;
        return;
    }

    const id = root?.getAttribute('wire:id');
    const component = id && window.Livewire?.find(id);
    if (component) {
        bar.hidden = true;
        await component.$refresh();   // the same page, redrawn from the server: no flash, scroll stays
        evaluate();
        return;
    }
    // a page that is not a Livewire component (the chart editor): only a reload shows the new chart
    if (window.editorDirty?.() && !confirm('Reload and lose the changes you have not saved?')) return;
    location.reload();
}

/** Ask the server for the newest versions of what this page shows. */
let pulling = 0;
async function pull() {
    const keys = Object.keys(watched());
    if (!keys.length || !navigator.onLine || Date.now() - pulling < 4000) return;
    pulling = Date.now();
    try {
        const r = await fetch('/changes?keys=' + encodeURIComponent(keys.join(',')), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (r.ok) heard(await r.json());
    } catch { /* offline or asleep: the next return tries again */ }
}

function heard(revisions) {
    for (const [key, r] of Object.entries(revisions)) {
        if (!known[key] || r.v > known[key].v) known[key] = r;
    }
    evaluate();
}

// Saved setlists on this phone: bring them up to date when something changes anywhere, not only on the open page.
let offlineTimer;
const keepFresh = () => {
    clearTimeout(offlineTimer);
    offlineTimer = setTimeout(() => window.apOffline?.refresh?.(), 3000);
};

document.addEventListener('DOMContentLoaded', () => window.whenShown(() => {
    if (!document.querySelector('meta[name="live-channel"]')) return;

    const echo = getEcho();
    echo.join('live').listen('.changed', (e) => {
        const { keys, ...r } = e;
        heard(Object.fromEntries(keys.map((k) => [k, k.endsWith(':*') ? { ...r, gone: false } : r])));
        if (r.by !== me()) keepFresh();
    });
    // A page that has just loaded is current, so only a reconnect needs to ask what it missed.
    let connected = false;
    echo.connector.pusher?.connection.bind('connected', () => { if (connected) pull(); connected = true; });

    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && pull());
    addEventListener('online', pull);
    addEventListener('pageshow', (e) => e.persisted && pull());
    document.addEventListener('livewire:navigated', evaluate);
    // a Livewire redraw changes data-watch to the new versions: the banner goes away by itself
    new MutationObserver(evaluate).observe(document.documentElement, { attributes: true, attributeFilter: ['data-watch'], subtree: true });
}));
