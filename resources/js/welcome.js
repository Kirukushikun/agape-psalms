// Home page: the install button and a gentle reveal on scroll.
//
// Install works three ways:
//  - Chrome, Edge and Android: the browser offers `beforeinstallprompt`; the button shows its install dialog.
//  - iPhone and iPad: there is no prompt, so the button opens a short "Share → Add to Home Screen" how-to.
//  - Anything else (or the browser hasn't offered yet): the button scrolls to the step-by-step instructions.
// Opened from the installed app itself, this page steps aside and goes straight to sign-in.

const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
if (standalone) location.replace('/sign-in');

const ua = navigator.userAgent;
const ios = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const android = /Android/.test(ua);
const os = ios ? 'ios' : android ? 'android' : 'desktop';

// iPhone browsers other than Safari (and the browsers inside Facebook, Instagram...) cannot always add to the home screen.
const inApp = /FBAN|FBAV|Instagram|Line\/|Messenger|TikTok|GSA\//.test(ua);
const otherIos = /CriOS|FxiOS|EdgiOS|OPiOS|DuckDuckGo/.test(ua);

let deferred = null;

// The browser only offers install once a service worker controls the site.
if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});

const buttons = () => document.querySelectorAll('[data-install]');
const setLabel = (text) => document.querySelectorAll('[data-install-label]').forEach((l) => { l.textContent = text; });
const note = (text) => document.querySelectorAll('[data-install-note]').forEach((n) => { n.textContent = text; n.hidden = !text; });

addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferred = e;
    setLabel('Install the app');
});

addEventListener('appinstalled', () => {
    deferred = null;
    setLabel('Installed · open it from your home screen');
    buttons().forEach((b) => { b.disabled = true; });
});

async function install() {
    if (deferred) {
        deferred.prompt();
        const { outcome } = await deferred.userChoice;
        deferred = null;
        if (outcome === 'accepted') setLabel('Installing…');
        return;
    }
    if (ios) {
        showHowTo();
        return;
    }
    document.getElementById('install').scrollIntoView({ behavior: 'smooth' });
    note(android
        ? 'Open this page in Chrome, then use menu ⋮ → Install app.'
        : 'Your browser hasn\'t offered install yet. In Chrome or Edge, use the install icon in the address bar.');
}

function showHowTo() {
    const tip = document.getElementById('iosTip');
    const copy = document.getElementById('iosCopy');
    if (inApp) {
        tip.textContent = 'This browser is inside another app, which cannot add to the home screen. Copy the link and open it in Safari first.';
    } else if (otherIos) {
        tip.textContent = 'Safari is the most reliable way to install on iPhone. If the steps below are missing in this browser, open the link in Safari.';
        document.getElementById('iosShare').textContent = '(the square with an arrow, next to the address bar or under the ⋯ menu)';
    }
    tip.hidden = !(inApp || otherIos);
    copy.hidden = !(inApp || otherIos);
    document.getElementById('iosSheet').hidden = false;
}

document.addEventListener('DOMContentLoaded', () => {
    buttons().forEach((b) => b.addEventListener('click', install));

    // iPhone: a second button that always opens the how-to, and the main one says what it does
    if (ios) {
        document.querySelectorAll('[data-howto]').forEach((b) => { b.hidden = false; b.addEventListener('click', showHowTo); });
        setLabel('Add to Home Screen');
    }
    document.getElementById('iosCopy').addEventListener('click', async (e) => {
        try { await navigator.clipboard.writeText(location.origin + '/'); e.target.textContent = 'Link copied. Paste it in Safari'; }
        catch { e.target.textContent = location.origin + '/'; }
    });

    const sheet = document.getElementById('iosSheet');
    sheet.addEventListener('click', (e) => { if (e.target === sheet || e.target.closest('[data-close]')) sheet.hidden = true; });
    addEventListener('keydown', (e) => { if (e.key === 'Escape') sheet.hidden = true; });

    // Highlight the instructions for the device in hand.
    document.querySelector(`.wl-step[data-os="${os}"]`)?.classList.add('me');

    // Fade sections in as they scroll into view.
    const items = document.querySelectorAll('.wl-feat .wl-copy, .wl-chart, .wl-deck, .wl-pair, .wl-live, .wl-card, .wl-panel');
    if ('IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
        const io = new IntersectionObserver((entries) => entries.forEach((en) => {
            if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); }
        }), { rootMargin: '0px 0px -8% 0px' });
        items.forEach((el) => { el.classList.add('wl-reveal'); io.observe(el); });
    }

    if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
        lightLyrics();
        cycleKeys();
        followLeader();
    }
});

// Practice card: the sung line lights up, one after another (in time with the loop bar's 9.6s sweep).
function lightLyrics() {
    const lines = [...document.querySelectorAll('[data-lyrics] .wln')];
    if (!lines.length) return;
    let at = 0;
    setInterval(() => {
        at = (at + 1) % lines.length;
        lines.forEach((l, i) => { l.classList.toggle('on', i === at); l.classList.toggle('past', i < at); });
    }, 2400);
}

// Songbook card: the key steps up and every chord follows.
const SHARP = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];
const FLAT = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'Gb', 'G', 'Ab', 'A', 'Bb', 'B'];
const pitch = (n) => Math.max(SHARP.indexOf(n), FLAT.indexOf(n));

function transpose(chord, by, flats) {
    return chord.replace(/[A-G][#b]?/g, (n) => (flats ? FLAT : SHARP)[(pitch(n) + by + 12) % 12]);
}

function cycleKeys() {
    const card = document.querySelector('[data-transpose]');
    if (!card) return;
    const chords = [...card.querySelectorAll('.wch')];
    chords.forEach((c) => { c.dataset.o = c.dataset.c; });
    const keys = ['G', 'A', 'Bb', 'C', 'D', 'G'];
    let at = 0;
    setInterval(() => {
        at = (at + 1) % (keys.length - 1);
        const key = keys[at], by = pitch(key) - pitch('G'), flats = /b/.test(key) || key === 'F';
        card.classList.add('flip');
        setTimeout(() => {
            chords.forEach((c) => { c.dataset.c = transpose(c.dataset.o, by, flats); });
            card.querySelectorAll('[data-key]').forEach((k) => { k.textContent = key; });
            card.classList.remove('flip');
        }, 250);
    }, 2800);
}

// Live card: the leader taps the next verse; a moment later the band's screen is on it too.
function followLeader() {
    const box = document.querySelector('[data-live]');
    if (!box) return;
    const [lead, band] = box.querySelectorAll('.wl-lv');
    const dock = [...lead.querySelectorAll('.wdock span')];
    const mark = (card, at) => card.querySelectorAll('.wsc').forEach((s, i) => s.classList.toggle('on', i === at));
    const now = box.querySelector('[data-now]');
    let at = 0;
    setInterval(() => {
        at = (at + 1) % dock.length;
        dock.forEach((d, i) => d.classList.toggle('on', i === at));
        mark(lead, at);
        setTimeout(() => { mark(band, at); now.textContent = 'Verse ' + (at + 1); }, 450);
    }, 3000);
}
