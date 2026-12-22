// "Keep on this phone": saves a setlist's pages so they open without signal.
//
// The service worker (public/sw.js) serves whatever is in the pages cache when the network is down.
// This file decides what goes in it: only the pages of setlists the person chose to keep, fetched
// with their own session. Signing out, or opening the sign-in page, empties it, so a shared phone
// never holds the last person's pages.

const PAGES = 'ap-pages-v1';
const KEY = 'ap.saved';
const STALE_MS = 12 * 60 * 60 * 1000;

const read = () => { try { return JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (_) { return {}; } };
const write = (v) => localStorage.setItem(KEY, JSON.stringify(v));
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

const api = {
    supported,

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
        const keep = new Set(Object.values(all).flatMap((s) => s.urls));
        const cache = await caches.open(PAGES);
        await Promise.all(mine.urls.filter((u) => !keep.has(u)).map((u) => cache.delete(u)));
    },

    /** Online and idle: bring saved setlists up to date, and forget ones that no longer exist. */
    async refresh() {
        if (!supported() || !navigator.onLine) return;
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
        if ('caches' in window) await caches.delete(PAGES);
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
const bar = Object.assign(document.createElement('div'), { className: 'offbar', textContent: 'Offline · saved setlists only', hidden: true });
bar.setAttribute('role', 'status');
const sync = () => { bar.hidden = navigator.onLine; };
window.addEventListener('online', sync);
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
