// A modal instead of the browser's prompt. Put data-confirm="Question?" on a button (optionally data-confirm-ok="Delete");
// the click is held back until the person says yes, then replayed. Lives on <body>, so Livewire never re-draws it away.
let ok = null;

function ask(message, label) {
    return new Promise((resolve) => {
        const ov = document.createElement('div');
        ov.className = 'cfm';
        ov.setAttribute('role', 'alertdialog');
        ov.setAttribute('aria-modal', 'true');
        ov.innerHTML = '<div class="cfmBox"><p></p><div class="cfmBtns"><button type="button" class="cfmNo">Cancel</button><button type="button" class="cfmYes"></button></div></div>';
        ov.querySelector('p').textContent = message;
        ov.querySelector('.cfmYes').textContent = label;
        const done = (v) => { document.removeEventListener('keydown', key, true); ov.remove(); resolve(v); };
        const key = (e) => { if (e.key === 'Escape') { e.preventDefault(); done(false); } };
        ov.addEventListener('click', (e) => { if (e.target === ov) done(false); });
        ov.querySelector('.cfmNo').addEventListener('click', () => done(false));
        ov.querySelector('.cfmYes').addEventListener('click', () => done(true));
        document.addEventListener('keydown', key, true);
        document.body.appendChild(ov);
        ov.querySelector('.cfmNo').focus();
    });
}

document.addEventListener('click', async (e) => {
    const el = e.target.closest('[data-confirm]');
    if (!el || el === ok) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    const text = el.dataset.confirm;
    const label = el.dataset.confirmOk || (/^(delete|remove|take)/i.test(text) ? text.split(' ')[0].replace(/^take$/i, 'Remove').replace(/^./, (c) => c.toUpperCase()) : 'Confirm');
    if (await ask(text, label)) {
        ok = el;
        el.click();
        ok = null;
    }
}, true);
