// One shared connection to Reverb (the WebSocket server). Live mode and the "someone is live" pill use it.
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

let echo = null;

export function getEcho() {
    if (!echo) {
        const env = import.meta.env;
        const secure = env.VITE_REVERB_SCHEME === 'https';
        echo = new Echo({
            broadcaster: 'reverb',
            key: env.VITE_REVERB_APP_KEY,
            wsHost: env.VITE_REVERB_HOST,
            wsPort: Number(env.VITE_REVERB_PORT ?? 80),
            wssPort: Number(env.VITE_REVERB_PORT ?? 443),
            forceTLS: secure,
            enabledTransports: ['ws', 'wss'],
        });
    }
    return echo;
}

window.getEcho = getEcho;

// "Someone is live" pill: shown on every page except the live screens themselves.
const whenShown = (fn) => (document.prerendering ? document.addEventListener('prerenderingchange', fn, { once: true }) : fn());
window.whenShown = whenShown;

document.addEventListener('DOMContentLoaded', () => whenShown(() => {
    if (!document.querySelector('meta[name="live-channel"]')) return;
    const pill = document.getElementById('livePill');
    if (!pill || pill.dataset.here === '1') {
        if (!pill) return;
    }
    getEcho().join('live')
        // looked up each time: wire:navigate swaps the page, pill included, while this connection stays
        .listen('.started', () => { const p = document.getElementById('livePill'); if (p) { p.hidden = false; p.querySelector('b').textContent = 'Live now'; } })
        .listen('.ended', () => { const p = document.getElementById('livePill'); if (p) p.hidden = true; });
}));
