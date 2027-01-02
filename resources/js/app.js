//

// Document-level delegation so behaviour survives DOM swaps (wire:navigate, Livewire updates).

// Toast: nothing is persisted in the scaffold, so write buttons say so. Use data-toast="message".
let toastTimer;
window.toast = (message) => {
    document.querySelector('.toast')?.remove();
    const el = Object.assign(document.createElement('div'), { className: 'toast', textContent: message });
    el.setAttribute('role', 'status');
    document.body.appendChild(el);
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.remove(), 2400);
};
document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-toast]');
    if (t) window.toast(t.dataset.toast || 'Nothing is saved yet (scaffold)');

    const s = e.target.closest('[data-sheet]');
    if (s) window.dispatchEvent(new CustomEvent('open-sheet', { detail: { name: s.dataset.sheet } }));
});

// The heavy screens load their code only when they open, so every other page starts lighter:
// the chord editor (chart editor; practice brings its own copy of the import), practice, the splitter.
window.loadChordEditor = () => import('./chord-editor');
window.loadLyricsEditor = () => import('./lyrics-editor');
import './setlist-swipe';
import './quick-key';
import './offline';
import './echo';
import './watch';
import './confirm';
import './wakelock';
import { setChartSize } from './chart-zoom';
window.setChartSize = setChartSize;

// Server-side toasts: $this->dispatch('toast', message: '…') from a Livewire component.
window.addEventListener('toast', (e) => window.toast(e.detail.message ?? e.detail[0]?.message ?? 'Done'));

import { initLive } from './live';
window.initLive = initLive;

window.initPractice = (cfg) => import('./practice').then((m) => m.initPractice(cfg));
window.initSplitter = (wire) => import('./splitter').then((m) => m.initSplitter(wire));

// Value bubble above any .rng slider while it is dragged.
{
    let bt;
    document.addEventListener('input', (e) => {
        const r = e.target;
        if (!r.classList?.contains('rng')) return;
        let bub = document.getElementById('bub');
        if (!bub) { bub = Object.assign(document.createElement('div'), { id: 'bub' }); document.body.appendChild(bub); }
        const q = r.getBoundingClientRect(), p = (r.value - r.min) / (r.max - r.min);
        bub.textContent = r.value;
        bub.style.left = q.left + 10 + (q.width - 20) * p + 'px';
        bub.style.top = q.top - 4 + 'px';
        bub.style.opacity = 1;
        clearTimeout(bt);
        bt = setTimeout(() => (bub.style.opacity = 0), 900);
    });
}

// Copy a link that the server is still making: copyLink(() => $wire.invite()). The copy is started in the
// same tap (Safari only lets a tap write to the clipboard), with the text arriving when the server answers.
// If that way is refused, it tries once more with the text in hand. Tells the page with 'link-copied'.
window.copyLink = (make) => {
    const got = Promise.resolve(make()).then((link) => { if (!link) throw new Error('no link'); return link; });
    const plain = () => got.then((l) => navigator.clipboard.writeText(l));
    let copy;
    try {
        copy = window.ClipboardItem && navigator.clipboard?.write
            ? navigator.clipboard.write([new ClipboardItem({ 'text/plain': got.then((l) => new Blob([l], { type: 'text/plain' })) })])
            : plain();
    } catch (_) { copy = plain(); }
    const said = (l) => { window.__copiedLink = l; window.dispatchEvent(new CustomEvent('link-copied', { detail: l })); window.toast('Link copied'); };
    copy.then(() => got.then(said), () => plain().then(() => got.then(said))).catch(() => {});   // no link, or no clipboard: the sheet still shows it with Copy
};

// Copy to clipboard: <button data-copy="text" data-toast="Copied">.
document.addEventListener('click', (e) => {
    const c = e.target.closest('[data-copy]');
    if (c) navigator.clipboard?.writeText(c.dataset.copy).then(() => { window.__copiedLink = c.dataset.copy; window.dispatchEvent(new CustomEvent('link-copied', { detail: c.dataset.copy })); }).catch(() => {});
});

// A tiny buzz on phones that support it, so a tap on a button feels registered even before the server answers.
document.addEventListener('pointerdown', (e) => {
    if (e.pointerType === 'touch' && e.target.closest('button[wire\\:click], .stp button')) navigator.vibrate?.(8);
}, { passive: true });
