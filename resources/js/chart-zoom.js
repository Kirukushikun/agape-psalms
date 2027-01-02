// Chart text size by gesture: pinch a chart with two fingers (or ctrl + scroll / trackpad pinch on a computer) to make
// the words and chords bigger or smaller. The size is kept on this phone and every chart opens at it.
// The size lives on <html> as --chart-fs, so Livewire re-drawing a chart never loses it.

const KEY = 'chart-fs';
const MIN = 13, MAX = 36, START = 19;
const clamp = (v) => Math.max(MIN, Math.min(MAX, v));

export function chartSize() {
    const v = +localStorage.getItem(KEY);
    return v >= MIN && v <= MAX ? v : START;
}

export function setChartSize(px, save = true) {
    const v = Math.round(clamp(px) * 10) / 10;
    document.documentElement.style.setProperty('--chart-fs', v + 'px');
    if (save) try { localStorage.setItem(KEY, String(Math.round(v))); } catch (_) { /* private mode */ }
    return v;
}

setChartSize(chartSize(), false);

const hasChart = () => document.querySelector('.chart');
const dist = (t) => Math.hypot(t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY);

// keep the line between the fingers where it was while the text grows or shrinks
function resize(next, anchorY) {
    const before = cur;
    cur = setChartSize(next, false);
    if (before && cur !== before) window.scrollTo(0, (window.scrollY + anchorY) * (cur / before) - anchorY);
}

let d0 = 0, f0 = 0, cur = chartSize();

document.addEventListener('touchstart', (e) => {
    if (e.touches.length === 2 && hasChart()) { d0 = dist(e.touches); f0 = cur = chartSize(); }
}, { passive: true });

document.addEventListener('touchmove', (e) => {
    if (!d0 || e.touches.length !== 2) return;
    e.preventDefault();                       // the chart zooms, not the whole page
    resize(f0 * dist(e.touches) / d0, (e.touches[0].clientY + e.touches[1].clientY) / 2);
}, { passive: false });

document.addEventListener('touchend', (e) => {
    if (d0 && e.touches.length < 2) { d0 = 0; setChartSize(cur); }
});

// iPhone Safari zooms the page on its own gesture events
document.addEventListener('gesturestart', (e) => { if (hasChart()) e.preventDefault(); });

// computer: ctrl + wheel, which is also what a trackpad pinch sends
let wheelTimer = 0;
window.addEventListener('wheel', (e) => {
    if (!e.ctrlKey || !hasChart()) return;
    e.preventDefault();
    resize(cur * (1 - Math.max(-0.2, Math.min(0.2, e.deltaY * 0.01))), e.clientY);
    clearTimeout(wheelTimer);
    wheelTimer = setTimeout(() => setChartSize(cur), 200);
}, { passive: false });
