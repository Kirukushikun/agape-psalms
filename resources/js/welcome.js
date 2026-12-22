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
        document.getElementById('iosSheet').hidden = false;
        return;
    }
    document.getElementById('install').scrollIntoView({ behavior: 'smooth' });
    note(android
        ? 'Open this page in Chrome, then use menu ⋮ → Install app.'
        : 'Your browser hasn\'t offered install yet. In Chrome or Edge, use the install icon in the address bar.');
}

document.addEventListener('DOMContentLoaded', () => {
    buttons().forEach((b) => b.addEventListener('click', install));

    const sheet = document.getElementById('iosSheet');
    sheet.addEventListener('click', (e) => { if (e.target === sheet || e.target.closest('[data-close]')) sheet.hidden = true; });
    addEventListener('keydown', (e) => { if (e.key === 'Escape') sheet.hidden = true; });

    // Highlight the instructions for the device in hand.
    document.querySelector(`.wl-step[data-os="${os}"]`)?.classList.add('me');

    // Fade sections in as they scroll into view.
    const items = document.querySelectorAll('.wl-feat .wl-copy, .wl-phone.solo, .wl-pair, .wl-live, .wl-card, .wl-panel');
    if ('IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
        const io = new IntersectionObserver((entries) => entries.forEach((en) => {
            if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); }
        }), { rootMargin: '0px 0px -8% 0px' });
        items.forEach((el) => { el.classList.add('wl-reveal'); io.observe(el); });
    }
});
