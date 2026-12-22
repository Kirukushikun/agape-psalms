// Agape Psalms service worker.
//
// What it does, and deliberately only this:
//  1. Keeps the app's own files (build assets, icons, Livewire's script) so the app starts without signal.
//  2. Serves a saved page when the network is down or slow. A page is "saved" only when the person
//     chose "Keep on this phone" for a setlist: those pages are put in the pages cache by the app
//     (resources/js/offline.js). Nothing else a person looks at is ever stored.
//  3. Shows /offline.html for any other page while offline.
// It never touches anything but GET requests, so saving, sign-in and live updates always go to the server.

const STATIC = 'ap-static-v1';
const PAGES = 'ap-pages-v1';
const SLOW_MS = 3000; // with a saved copy to fall back on, give up on the network after this long

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC)
            .then((c) => c.addAll(['/offline.html', '/manifest.webmanifest', '/img/icon-192.png', '/img/icon-512.png', '/img/apple-touch-icon.png']))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== STATIC && k !== PAGES).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

const isAsset = (url) =>
    url.pathname.startsWith('/build/') || url.pathname.startsWith('/img/') ||
    (url.pathname.startsWith('/livewire') && url.pathname.endsWith('.js'));

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (isAsset(url)) {
        event.respondWith(assetFirst(req));
    } else if (req.mode === 'navigate') {
        event.respondWith(page(req, url));
    }
});

// Files with a hash in the name never change, so the cached one is always right.
async function assetFirst(req) {
    const cache = await caches.open(STATIC);
    const hit = await cache.match(req);
    if (hit) return hit;
    const res = await fetch(req);
    if (res.ok) cache.put(req, res.clone());
    return res;
}

async function page(req, url) {
    const pages = await caches.open(PAGES);
    const key = url.pathname + url.search;
    const saved = await pages.match(key);

    try {
        const res = await (saved ? withTimeout(fetch(req), SLOW_MS) : fetch(req));
        // keep a saved page fresh, but never overwrite it with a redirect (for instance to sign-in)
        if (saved && res.ok && !res.redirected) pages.put(key, res.clone());
        return res;
    } catch (_) {
        if (saved) return saved;
        const fallback = await (await caches.open(STATIC)).match('/offline.html');
        return fallback || new Response('You are offline.', { status: 503, headers: { 'Content-Type': 'text/plain' } });
    }
}

function withTimeout(promise, ms) {
    return new Promise((resolve, reject) => {
        const t = setTimeout(() => reject(new Error('slow')), ms);
        promise.then((r) => { clearTimeout(t); resolve(r); }, (e) => { clearTimeout(t); reject(e); });
    });
}
