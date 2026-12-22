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

// Server-side toasts: $this->dispatch('toast', message: '…') from a Livewire component.
window.addEventListener('toast', (e) => window.toast(e.detail.message ?? e.detail[0]?.message ?? 'Done'));
