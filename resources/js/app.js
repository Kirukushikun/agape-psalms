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

// The chord editor is shared by the chart editor and the practice lyric editor; pages call window.ChordEditor.
import * as ChordEditor from './chord-editor';
window.ChordEditor = ChordEditor;
import './setlist-swipe';
import './offline';
import './echo';

// Server-side toasts: $this->dispatch('toast', message: '…') from a Livewire component.
window.addEventListener('toast', (e) => window.toast(e.detail.message ?? e.detail[0]?.message ?? 'Done'));

import { initLive } from './live';
window.initLive = initLive;

import { initPractice } from './practice';
window.initPractice = initPractice;
import { initSplitter } from './splitter';
window.initSplitter = initSplitter;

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

// Copy to clipboard: <button data-copy="text" data-toast="Copied">.
document.addEventListener('click', (e) => {
    const c = e.target.closest('[data-copy]');
    if (c) navigator.clipboard?.writeText(c.dataset.copy).catch(() => {});
});
