// "Keep on this phone": saves a setlist's pages so they open without signal.
//
// The service worker (public/sw.js) serves whatever is in the pages cache when the network is down.
// This file decides what goes in it: only the pages of setlists the person chose to keep, fetched
// with their own session. Signing out, or opening the sign-in page, empties it, so a shared phone
// never holds the last person's pages.

const PAGES = 'ap-pages-v1';
const KEY = 'ap.saved';
const AUTO = 'ap.all.auto';      // 'off' when the person turned automatic updates off
const ALL = 'ap.all';           // the whole-library download from Settings
const STATIC = 'ap-static-v1';
const TRACKS = 'ap-tracks-v1';  // practice-track audio, served by the service worker
const STALE_MS = 12 * 60 * 60 * 1000;

const read = () => { try { return JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (_) { return {}; } };
const write = (v) => localStorage.setItem(KEY, JSON.stringify(v));
// Wi-Fi (or a cable) when the browser says so; null when it can't tell (Safari on iPhone has no such API)
const link = () => { const c = navigator.connection; if (!c || c.saveData || !c.type) return null; return ['wifi', 'ethernet'].includes(c.type); };
const readAll = () => { try { return JSON.parse(localStorage.getItem(ALL) || 'null'); } catch (_) { return null; } };
const supported = () => 'caches' in window && 'serviceWorker' in navigator;

async function manifest(id) {
    const r = await fetch(`/setlists/${id}/offline.json`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!r.ok) throw Object.assign(new Error('manifest'), { status: r.status });
    return r.json();
}

/** Fetch each url with the person's session and keep the response. Returns the urls that failed. */
async function store(urls) {
    const cache = await caches.open(PAGES);
    const failed = [];
    let next = 0;
    const worker = async () => {
        while (next < urls.length) {
            const u = urls[next++];
            try {
                const r = await fetch(u, { credentials: 'same-origin' });
                // a redirect means the session ended (sign-in page): never keep that as a saved page
                if (!r.ok || r.redirected) throw new Error('bad');
                await cache.put(u, r);
            } catch (_) { failed.push(u); }
        }
    };
    await Promise.all([worker(), worker(), worker()]);
    return failed;
}

/** Fetch urls into a cache, a few at a time. `skip` urls already there are left alone. Returns the urls that failed. */
async function fill(cacheName, urls, { skip = false, onStep = () => {}, redirects = false } = {}) {
    const cache = await caches.open(cacheName);
    const failed = [];
    let next = 0;
    const worker = async () => {
        while (next < urls.length) {
            const u = urls[next++];
            try {
                if (!(skip && await cache.match(u))) {
                    const r = await fetch(u, { credentials: 'same-origin' });
                    if (!r.ok || (!redirects && r.redirected)) throw new Error('bad');
                    await cache.put(u, r);
                }
            } catch (_) { failed.push(u); }
            onStep();
        }
    };
    await Promise.all([worker(), worker(), worker()]);
    return failed;
}

const everything = {
    /** What is kept on this phone: null, or { at, version, songs, setlists, tracks, bytes, withTracks }. */
    state: () => { const a = readAll(); return a ? { ...a, urls: undefined } : null; },

    /** A summary of what a download would hold (it needs a connection). */
    async preview() {
        const r = await fetch('/offline/everything.json', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!r.ok) throw new Error('manifest');
        return r.json();
    },

    /** Download everything. onProgress gets { done, total, what }. Safe to run again: it only fetches what changed. */
    async download({ withTracks = false, keepTracks = false, onProgress = () => {} } = {}) {
        if (!supported()) throw new Error('unsupported');
        const m = await everything.preview();
        const keepOld = keepTracks && !withTracks;   // an automatic update on a connection that may be metered: leave the audio as it is
        const stems = withTracks ? m.stems.map((x) => x.url) : [];
        const total = m.pages.length + m.assets.length + stems.length;
        let done = 0;
        const step = (what) => () => onProgress({ done: ++done, total, what });

        const failedPages = await fill(PAGES, m.pages, { onStep: step('pages') });
        if (failedPages.length === m.pages.length) throw new Error('nothing saved');
        await fill(STATIC, m.assets, { skip: true, onStep: step('files') });
        const failedStems = await fill(TRACKS, stems, { skip: true, onStep: step('tracks') });

        // forget pages and audio that are no longer in the library, and audio if it was turned off
        const pages = await caches.open(PAGES);
        const mine = new Set(m.pages);
        const keep = new Set(Object.values(read()).flatMap((x) => x.urls));
        for (const old of readAll()?.urls ?? []) { if (!mine.has(old) && !keep.has(old)) await pages.delete(old); }
        const tracks = await caches.open(TRACKS);
        const want = new Set(stems);
        if (!keepOld) for (const req of await tracks.keys()) { if (!want.has(new URL(req.url).pathname)) await tracks.delete(req); }
        const before = readAll();

        navigator.storage?.persist?.();
        const state = {
            at: Date.now(), version: m.version, songs: m.songs, setlists: m.setlists, tracks: keepOld ? (before?.tracks ?? 0) : withTracks ? m.tracks : 0, bytes: keepOld ? (before?.bytes ?? 0) : withTracks ? m.bytes : 0,
            withTracks: keepOld ? !!before?.withTracks : withTracks, urls: m.pages.filter((u) => !failedPages.includes(u)), failed: failedPages.length + failedStems.length,
        };
        localStorage.setItem(ALL, JSON.stringify(state));
        return { ...state, urls: undefined };
    },

    /** Take it all off this phone (a setlist kept separately stays). */
    async remove() {
        const all = readAll();
        localStorage.removeItem(ALL);
        if (!supported()) return;
        await caches.delete(TRACKS);
        const keep = new Set(Object.values(read()).flatMap((x) => x.urls));
        const pages = await caches.open(PAGES);
        for (const u of all?.urls ?? []) { if (!keep.has(u)) await pages.delete(u); }
    },

    /** Is automatic updating on? (On unless the person turned it off.) */
    auto: () => localStorage.getItem(AUTO) !== 'off',
    setAuto(on) { on ? localStorage.removeItem(AUTO) : localStorage.setItem(AUTO, 'off'); },

    /** Can the browser say we are on Wi-Fi? true = yes, false = mobile data, null = it can't tell. */
    link,

    /**
     * Online and idle: if the library changed (or it is a day old), bring the download up to date.
     * Automatic runs only when the browser confirms Wi-Fi or a cable: never on mobile data, and never
     * on a guess. The Update button in Settings (force) always works.
     */
    async refresh({ force = false } = {}) {
        const a = readAll();
        if (!a || !supported() || !navigator.onLine) return;
        if (!force && (!everything.auto() || link() !== true)) return;
        try {
            const m = await everything.preview();
            if (force || m.version !== a.version || Date.now() - a.at > 24 * 60 * 60 * 1000) await everything.download({ withTracks: a.withTracks });
        } catch (e) { if (e.status === 403 || e.status === 401) await everything.remove(); }
    },
};

const api = {
    supported,
    all: everything,

    isSaved: (id) => !!read()[id],

    async save(id) {
        if (!supported()) throw new Error('unsupported');
        const m = await manifest(id);
        const failed = await store(m.urls);
        if (failed.length === m.urls.length) throw new Error('nothing saved');
        navigator.storage?.persist?.();
        const all = read();
        all[id] = { name: m.name, count: m.count, url: m.urls[0], version: m.version, urls: m.urls.filter((u) => !failed.includes(u)), at: Date.now() };
        write(all);
        return { saved: all[id].urls.length, failed: failed.length };
    },

    async remove(id) {
        const all = read();
        const mine = all[id];
        delete all[id];
        write(all);
        if (!mine || !supported()) return;
        // keep pages another saved setlist still needs (the library page, a shared song)
        const keep = new Set([...Object.values(all).flatMap((s) => s.urls), ...(readAll()?.urls ?? [])]);
        const cache = await caches.open(PAGES);
        await Promise.all(mine.urls.filter((u) => !keep.has(u)).map((u) => cache.delete(u)));
    },

    /** Online and idle: bring saved setlists up to date, and forget ones that no longer exist. */
    async refresh() {
        if (!supported() || !navigator.onLine) return;
        await everything.refresh();
        for (const [id, s] of Object.entries(read())) {
            try {
                const m = await manifest(id);
                if (m.version !== s.version || Date.now() - s.at > STALE_MS) {
                    const old = new Set(s.urls);
                    const failed = await store(m.urls);
                    const cache = await caches.open(PAGES);
                    await Promise.all([...old].filter((u) => !m.urls.includes(u)).map((u) => cache.delete(u)));
                    const all = read();
                    all[id] = { name: m.name, count: m.count, url: m.urls[0], version: m.version, urls: m.urls.filter((u) => !failed.includes(u)), at: Date.now() };
                    write(all);
                }
            } catch (e) {
                if (e.status === 404 || e.status === 403) await api.remove(id);
            }
        }
    },

    /** Forget everything kept on this phone. */
    async clear() {
        localStorage.removeItem(KEY);
        localStorage.removeItem(ALL);
        if ('caches' in window) { await caches.delete(PAGES); await caches.delete(TRACKS); }
    },
};

window.apOffline = api;

if ('serviceWorker' in navigator) {
    const boot = () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
        // the sign-in page is only reached by a guest: nothing kept for the last person should survive it
        if (document.querySelector('.authwrap')) api.clear();
        else setTimeout(() => api.refresh(), 2500);
    };
    // a prerendered page (see the layout's speculation rules) waits until it is actually shown
    window.addEventListener('load', () => (document.prerendering ? document.addEventListener('prerenderingchange', boot, { once: true }) : boot()));
}

// Offline: say so, and don't let a button that needs the server fail silently.
const bar = Object.assign(document.createElement('div'), { className: 'offbar', textContent: 'Offline · saved pages only', hidden: true });
bar.setAttribute('role', 'status');
const sync = () => { bar.hidden = navigator.onLine; };
window.addEventListener('online', sync);
// back on a connection (or just joined Wi-Fi): catch up
window.addEventListener('online', () => setTimeout(() => api.refresh(), 3000));
navigator.connection?.addEventListener?.('change', () => setTimeout(() => api.refresh(), 3000));
window.addEventListener('offline', sync);
document.addEventListener('DOMContentLoaded', () => { document.body.appendChild(bar); sync(); });
// wire:navigate swaps the body: put the bar back
document.addEventListener('livewire:navigated', () => { if (!bar.isConnected) document.body.appendChild(bar); sync(); });
// The service worker only answers real page loads with a saved copy, so offline, go the long way round.
document.addEventListener('livewire:navigate', (e) => {
    if (navigator.onLine || !e.detail?.url) return;
    e.preventDefault();
    location.href = e.detail.url;
});

// Does this element, or one around it, ask the server to do something (wire:click, wire:click.prevent, ...)?
const asksServer = (el) => {
    for (let n = el; n && n !== document.body; n = n.parentElement) {
        if (n.getAttributeNames().some((a) => a.startsWith('wire:click') || a === 'wire:sort:handle')) return true;
    }
    return false;
};

document.addEventListener('click', (e) => {
    if (navigator.onLine || !asksServer(e.target)) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    window.toast('You\'re offline. This needs a connection.');
}, true);
