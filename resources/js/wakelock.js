// Keep the screen on while the app is open and showing, so a chart never goes dark mid-song.
// The browser drops the lock whenever the page is hidden (or the phone is locked), so it is asked
// for again each time the app comes back. Turned off by the switch in Settings.
const KEY = 'keep-awake';
let lock = null;

const wanted = () => localStorage.getItem(KEY) !== 'off';
const supported = () => 'wakeLock' in navigator;

async function hold() {
    if (!supported() || !wanted() || lock || document.visibilityState !== 'visible') return;
    try {
        lock = await navigator.wakeLock.request('screen');
        lock.addEventListener('release', () => { lock = null; });
    } catch (_) { lock = null; } // refused (for example battery saver): quietly carry on
}

async function drop() {
    const l = lock; lock = null;
    try { await l?.release(); } catch (_) {}
}

document.addEventListener('visibilitychange', () => (document.visibilityState === 'visible' ? hold() : (lock = null)));
// some browsers only allow it after a touch, so try again on the first one
['pointerdown', 'keydown'].forEach((e) => document.addEventListener(e, hold, { passive: true }));
window.addEventListener('pageshow', hold);
hold();

window.apAwake = {
    supported,
    on: wanted,
    set(on) { on ? localStorage.removeItem(KEY) : localStorage.setItem(KEY, 'off'); on ? hold() : drop(); },
};
