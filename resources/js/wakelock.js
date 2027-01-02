// Keep the screen on while the app is open and showing, so a chart never goes dark mid-song.
//
// First choice is the browser's screen wake lock. Battery saver / Low Power Mode often refuses it, or
// takes it away after a while, and some browsers don't have it at all. Then a tiny silent video (from
// nosleep.js) plays, unseen and on a loop, and the phone stays awake as it would for any video.
// Playing a video needs a tap first, so it starts on the next touch if it could not start by itself.
// The browser stops both whenever the page is hidden or the phone is locked, so they are started again
// each time the app comes back. Turned off by the switch in Settings.
const KEY = 'keep-awake';
let lock = null;
let video = null;          // the fallback, made the first time it is needed
let refused = false;       // the wake lock was refused or is missing: use the video

const wanted = () => localStorage.getItem(KEY) !== 'off';
const visible = () => document.visibilityState === 'visible';
const hasLock = () => 'wakeLock' in navigator;

async function makeVideo() {
    if (video) return video;
    const { webm, mp4 } = await import('nosleep.js/src/media.js');
    if (video) return video;
    const v = document.createElement('video');
    v.setAttribute('title', 'Keep screen on');
    v.setAttribute('playsinline', '');
    v.setAttribute('aria-hidden', 'true');
    v.disablePictureInPicture = true;
    for (const [type, src] of [['webm', webm], ['mp4', mp4]]) {
        const s = document.createElement('source');
        Object.assign(s, { src, type: `video/${type}` });
        v.appendChild(s);
    }
    // the webm is under a second and loops; the mp4 is longer and is kept near its start
    v.addEventListener('loadedmetadata', () => {
        if (v.duration <= 1) v.loop = true;
        else v.addEventListener('timeupdate', () => { if (v.currentTime > 0.5) v.currentTime = Math.random(); });
    });
    video = v;
    return v;
}

// must be called straight from a touch the first time (no await before play), or the browser refuses it
function playVideo() {
    if (!video || !wanted() || !visible() || !video.paused) return;
    video.play().catch(() => {});   // not allowed yet: the next touch tries again
}

async function useVideo() {
    refused = true;
    await makeVideo();
    playVideo();
}

function stopVideo() { video?.pause(); }

async function hold() {
    if (!wanted() || !visible()) return;
    if (lock) return;
    if (!hasLock()) return useVideo();
    try {
        lock = await navigator.wakeLock.request('screen');
        refused = false;
        stopVideo();
        lock.addEventListener('release', () => {
            lock = null;
            // taken away while the app is still on screen (battery saver does this): ask again, or fall back
            if (wanted() && visible()) setTimeout(hold, 250);
        });
    } catch (_) {
        lock = null;
        useVideo();
    }
}

async function drop() {
    const l = lock; lock = null;
    try { await l?.release(); } catch (_) {}
    stopVideo();
}

document.addEventListener('visibilitychange', () => (visible() ? hold() : (lock = null)));
// a touch: start the video at once if it is the one in use (it needs the touch), then try for the lock again.
// Browsers count a touch as the person's own action when the finger lifts (pointerup / touchend / click), not when it lands.
['pointerup', 'touchend', 'click', 'keydown'].forEach((e) => document.addEventListener(e, () => { if (refused) playVideo(); hold(); }, { passive: true, capture: true }));
window.addEventListener('pageshow', hold);
// a safety net: whatever stopped it, start it again
setInterval(() => { if (wanted() && visible() && !lock) { if (refused) playVideo(); hold(); } }, 20000);
hold();

window.apAwake = {
    supported: () => true,   // the video works wherever the wake lock does not
    on: wanted,
    set(on) { on ? localStorage.removeItem(KEY) : localStorage.setItem(KEY, 'off'); on ? hold() : drop(); },
    // for checking on a phone: which way the screen is being kept on right now
    state: () => (lock ? 'wake lock' : video && !video.paused ? 'video' : 'off'),
};
