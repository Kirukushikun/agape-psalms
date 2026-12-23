// Lyrics editor: change the words of a chart without touching its chords.
//
// A chord belongs to the letter it sits over. When the words change, every chord follows its letter:
//  - typing or deleting before a chord moves the chord along with its word
//  - a letter that is deleted hands its chord to the letter that takes its place (the next one,
//    or the last one if it was at the end of the line); two chords that meet stack
//  - Enter splits a line (each chord stays with its half), Backspace at the start joins it to the one above
//  - a line that is removed takes its chords with it, and the editor says so and offers Undo
// The pure helpers are exported so they can be tested without a page.
import { toEL, fromEL, STYPE, STYPES } from './chord-editor';

/** The line `L` ({ text, ch }) with its text changed to `next`: where every chord ends up. */
export function remapEdit(L, next) {
    const old = L.text;
    const max = Math.min(old.length, next.length);
    let pre = 0;
    while (pre < max && old[pre] === next[pre]) pre++;
    let suf = 0;
    while (suf < max - pre && old[old.length - 1 - suf] === next[next.length - 1 - suf]) suf++;
    const end = old.length - suf;          // old [pre, end) was replaced
    const delta = next.length - old.length;
    const ch = {};
    let moved = 0;
    let lost = 0;
    for (const [k, arr] of Object.entries(L.ch || {})) {
        let i = +k;
        let slid = false;
        if (i >= end) i += delta;
        else if (i >= pre) { i = pre; slid = true; }   // its letter is gone
        if (i >= next.length) { i = next.length - 1; slid = true; }
        if (i < 0) { lost += arr.length; continue; }   // nothing left on the line to hold it
        if (slid) moved += arr.length;
        ch[i] = [...new Set([...(ch[i] || []), ...arr])];
    }
    return { text: next, ch, moved, lost };
}

/** One line cut in two at `at`: the chord on the letter at `at` goes with the right half. */
export function splitLine(L, at) {
    const left = { text: L.text.slice(0, at), ch: {} };
    const right = { text: L.text.slice(at), ch: {} };
    for (const [k, arr] of Object.entries(L.ch || {})) {
        if (+k < at) left.ch[+k] = [...arr];
        else right.ch[+k - at] = [...arr];
    }
    return [left, right];
}

/** Two lines made one. */
export function joinLines(A, B) {
    const ch = {};
    for (const [k, arr] of Object.entries(A.ch || {})) ch[+k] = [...arr];
    for (const [k, arr] of Object.entries(B.ch || {})) {
        const i = +k + A.text.length;
        ch[i] = [...new Set([...(ch[i] || []), ...arr])];
    }
    return { text: A.text + B.text, ch };
}

const chordCount = (L) => Object.values(L.ch || {}).reduce((n, a) => n + a.length, 0);
const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
const plural = (n, w) => `${n} ${w}${n === 1 ? '' : 's'}`;

export function makeLyricsEditor(root, { onChange } = {}) {
    const list = root.querySelector('.lxList');
    const banner = root.querySelector('.lxBanner');
    const S = { EL: [], MK: [], dirty: false };
    let bannerTimer = null;

    const copy = () => ({
        EL: S.EL.map((L) => ({ ...L, ch: structuredClone(L.ch || {}), seq: L.seq ? structuredClone(L.seq) : undefined })),
        MK: S.MK.map((m) => ({ ...m })),
    });
    const markDirty = () => { S.dirty = true; onChange?.(true); };
    const markAt = (li) => S.MK.some((m) => m.at === li);
    const shiftMarks = (after, by) => S.MK.forEach((m) => { if (m.at > after) m.at += by; });
    const label = (k) => {
        const m = S.MK[k];
        if (m.type !== 'verse') return STYPE[m.type]?.n ?? m.name ?? '';
        return 'Verse ' + S.MK.slice(0, k + 1).filter((x) => x.type === 'verse').length;
    };

    // ---- the little "2 chords moved · Undo" bar ---------------------------------------------------
    // One bar per burst of edits: Undo goes back to how the chart was before the first chord moved.
    let burst = null;
    function say({ moved = 0, lost = 0 }, snap, focus) {
        clearTimeout(bannerTimer);
        if (!burst) burst = { snap, focus, moved: 0, lost: 0 };
        burst.moved = Math.max(burst.moved, moved);
        burst.lost += lost;
        const text = burst.lost ? `${plural(burst.lost, 'chord')} went with the text` : `${plural(burst.moved, 'chord')} moved along`;
        const undo = el('button', '', 'Undo');
        undo.type = 'button';
        const b = burst;
        undo.onclick = () => { S.EL = b.snap.EL; S.MK = b.snap.MK; hide(); render(); focusLine(b.focus.l, b.focus.i); markDirty(); };
        banner.replaceChildren(el('span', '', text), undo);
        banner.classList.add('show');
        bannerTimer = setTimeout(hide, 7000);
    }
    function hide() { clearTimeout(bannerTimer); burst = null; banner.classList.remove('show'); }

    // ---- the section header: tap it to change the section, copy it, add a line to it ----------------
    let openK = null;
    const sectionEnd = (k) => { const nx = S.MK.find((m, j) => j > k && m.at > S.MK[k].at); return nx ? nx.at : S.EL.length; };
    // new lines get a time between the last line of the section and whatever comes next (practice lyrics)
    const timesFor = (after, n) => {
        const prev = S.EL[after - 1]?.t;
        if (prev == null) return Array(n).fill(undefined);
        const nt = S.EL[after]?.t ?? prev + 4 * (n + 1);
        return Array.from({ length: n }, (_, i) => Math.round((prev + (nt - prev) * (i + 1) / (n + 1)) * 10) / 10);
    };
    const hasTimes = () => S.EL.some((L) => L.t != null);
    function panel(k) {
        const m = S.MK[k];
        const box = el('div', 'lxa');
        const types = el('div', 'lxs');
        STYPES.forEach(([key, name, color]) => {
            const b = el('button', key === m.type ? 'on' : '', name);
            b.type = 'button';
            b.style.setProperty('--c', color);
            b.onclick = () => { m.type = key; delete m.name; openK = null; markDirty(); render(); };
            types.append(b);
        });
        const acts = el('div', 'lxb');
        const act = (text, fn) => { const b = el('button', '', text); b.type = 'button'; b.onclick = fn; acts.append(b); };
        act('Add a line', () => {
            const end = sectionEnd(k);
            const [t] = timesFor(end, 1);
            S.MK.forEach((x, j) => { if (j > k && x.at >= end) x.at += 1; });
            S.EL.splice(end, 0, { text: '', ch: {}, t });
            openK = null; markDirty(); render(); focusLine(end, 0);
        });
        act('Copy this section', () => {
            const from = m.at, end = sectionEnd(k), n = end - from;
            const ts = timesFor(end, n);
            const clones = S.EL.slice(from, end).map((L, i) => ({ ...L, ch: structuredClone(L.ch || {}), seq: L.seq ? structuredClone(L.seq) : undefined, t: ts[i] }));
            S.MK.forEach((x, j) => { if (j > k && x.at >= end) x.at += n; });
            S.EL.splice(end, 0, ...clones);
            S.MK.splice(k + 1, 0, { type: m.type, at: end, t: null });
            openK = null; markDirty(); render();
            if (hasTimes()) window.toast?.('Copied. Set its timing in Line timing.');
        });
        if (k > 0) act('Remove header', () => { S.MK.splice(k, 1); openK = null; markDirty(); render(); });
        box.append(types, acts);
        return box;
    }
    list.addEventListener('click', (e) => {
        const h = e.target.closest('.lxh');
        if (!h) return;
        const k = +h.dataset.k;
        openK = openK === k ? null : k;
        render();
    });

    // ---- drawing -----------------------------------------------------------------------------------
    const rows = [];
    function render() {
        list.replaceChildren();
        rows.length = 0;
        const header = (k) => {
            const h = el('button', 'lxh', label(k));
            h.type = 'button';
            h.dataset.k = k;
            h.setAttribute('aria-expanded', String(openK === k));
            const c = STYPE[S.MK[k].type]?.c;
            if (c) h.style.setProperty('--c', c);
            h.append(el('i', 'lxd', openK === k ? '\u25B4' : '\u25BE'));
            return openK === k ? [h, panel(k)] : [h];
        };
        S.EL.forEach((L, li) => {
            S.MK.forEach((m, k) => { if (m.at === li) list.append(...header(k)); });
            if (L.inst) {
                const r = el('div', 'lxi');
                r.append(el('span', '', 'Chords only'), el('b', '', L.seq.map((c) => c.join(' - ')).join('   ')));
                list.append(r);
                return;
            }
            const row = el('div', 'lxr');
            row.dataset.l = li;
            const layer = el('div', 'lxk');
            const mirror = el('div', 'lxm');
            mirror.setAttribute('aria-hidden', 'true');
            const ta = el('textarea', 'lxt');
            ta.rows = 1;
            ta.value = L.text;
            ta.spellcheck = false;
            ta.autocapitalize = 'off';
            ta.setAttribute('autocomplete', 'off');
            ta.setAttribute('aria-label', 'Lyric line ' + (li + 1));
            row.append(layer, mirror, ta);
            list.append(row);
            rows[li] = row;
        });
        S.MK.forEach((m, k) => { if (m.at >= S.EL.length) list.append(...header(k)); });
        requestAnimationFrame(placeAll);
    }

    // chords sit above their letters. The mirror is the same text in the same box, so a Range on it
    // says where each letter really is (wrapped lines included).
    function place(li) {
        const row = rows[li];
        const L = S.EL[li];
        if (!row || !L) return;
        const ta = row.querySelector('textarea');
        const mirror = row.querySelector('.lxm');
        const layer = row.querySelector('.lxk');
        mirror.textContent = L.text || '\u200b';
        ta.style.height = 'auto';
        ta.style.height = ta.scrollHeight + 'px';
        layer.replaceChildren();
        const node = mirror.firstChild;
        const base = row.getBoundingClientRect();
        const lastRight = {};
        for (const k of Object.keys(L.ch).map(Number).sort((a, b) => a - b)) {
            if (k >= L.text.length) continue;
            const r = document.createRange();
            r.setStart(node, k);
            r.setEnd(node, k + 1);
            const box = r.getBoundingClientRect();
            const chip = el('b', '', L.ch[k].join(' · '));
            const y = Math.round(box.top - base.top - 25);
            let x = box.left - base.left - 3;
            if (lastRight[y] != null && x < lastRight[y] + 3) x = lastRight[y] + 3;   // two chords close together: side by side
            chip.style.left = x + 'px';
            chip.style.top = y + 'px';
            layer.append(chip);
            lastRight[y] = x + chip.offsetWidth;
        }
    }
    const placeAll = () => rows.forEach((_, li) => place(li));
    window.addEventListener('resize', () => { if (root.offsetParent) placeAll(); });

    function focusLine(li, at) {
        const ta = rows[li]?.querySelector('textarea');
        if (!ta) return;
        ta.focus();
        const p = at == null ? ta.value.length : Math.min(at, ta.value.length);
        ta.setSelectionRange(p, p);
    }

    // ---- editing -----------------------------------------------------------------------------------
    // `value` is what the box now holds; it may contain line breaks (Enter, or a paste)
    function commit(li, value, caret) {
        const L = S.EL[li];
        const r = remapEdit(L, value);
        const breaks = (value.match(/\n/g) || []).length;
        const snap = r.moved || r.lost || breaks ? copy() : null;

        let parts = [{ text: r.text, ch: r.ch }];
        for (let n = 0; n < breaks; n++) {
            const last = parts.pop();
            const cut = last.text.indexOf('\n');
            const [a, b] = splitLine(last, cut);
            b.text = b.text.slice(1);                    // the line break itself
            b.ch = Object.fromEntries(Object.entries(b.ch).map(([k, v]) => [Math.max(0, +k - 1), v]));
            parts.push(a, b);
        }
        // a line left with nothing on it cannot hold chords
        let dropped = 0;
        parts = parts.map((p) => { if (p.text === '' && chordCount(p)) { dropped += chordCount(p); return { text: '', ch: {} }; } return p; });

        // practice lyrics: a line cut in pieces shares out its time up to the next line
        if (L.t != null) {
            const nt = S.EL[li + 1]?.t ?? L.t + 4;
            parts.forEach((p, n) => { p.t = Math.round((L.t + (nt - L.t) * n / parts.length) * 10) / 10; });
        }
        S.EL.splice(li, 1, ...parts);
        shiftMarks(li, parts.length - 1);
        markDirty();

        if (breaks) {
            // the caret goes to the line it was in
            let line = li;
            let pos = caret;
            for (let n = 0; n < parts.length - 1; n++) { if (pos > parts[n].text.length) { pos -= parts[n].text.length + 1; line++; } else break; }
            render();
            focusLine(line, pos);
        } else {
            place(li);
        }
        if (r.moved || r.lost || dropped) say({ moved: r.moved, lost: r.lost + dropped }, snap, { l: li, i: caret });
    }

    function join(li) {            // line li goes up into the one above
        const at = S.EL[li - 1].text.length;
        const joined = joinLines(S.EL[li - 1], S.EL[li]);
        joined.t = S.EL[li - 1].t;
        S.EL.splice(li - 1, 2, joined);
        shiftMarks(li, -1);
        markDirty();
        render();
        focusLine(li - 1, at);
        hide();
    }

    function removeLine(li) {
        const L = S.EL[li];
        const snap = chordCount(L) ? copy() : null;
        S.EL.splice(li, 1);
        shiftMarks(li, -1);
        markDirty();
        render();
        const back = Math.max(0, li - 1);
        focusLine(S.EL[back]?.inst ? li : back);
        if (snap) say({ lost: chordCount(L) }, snap, { l: li, i: 0 });
    }

    list.addEventListener('input', (e) => {
        const ta = e.target.closest('textarea');
        if (!ta) return;
        commit(+ta.closest('.lxr').dataset.l, ta.value.replace(/\r\n?/g, '\n'), ta.selectionStart);
    });

    list.addEventListener('keydown', (e) => {
        const ta = e.target.closest('textarea');
        if (!ta || e.isComposing) return;
        const li = +ta.closest('.lxr').dataset.l;
        const a = ta.selectionStart;
        const b = ta.selectionEnd;
        const prev = S.EL[li - 1];
        const next = S.EL[li + 1];

        if (e.key === 'Enter') {
            e.preventDefault();
            commit(li, ta.value.slice(0, a) + '\n' + ta.value.slice(b), a + 1);
        } else if (e.key === 'Backspace' && a === 0 && b === 0 && li > 0) {
            e.preventDefault();
            if (!ta.value) removeLine(li);
            else if (prev && !prev.inst && !markAt(li)) join(li);
        } else if (e.key === 'Delete' && a === ta.value.length && b === a && next && !next.inst && !markAt(li + 1)) {
            e.preventDefault();
            join(li + 1);
        } else if (e.key === 'ArrowUp' && a === 0 && b === 0) {
            const t = rows.slice(0, li).reverse().find(Boolean);
            if (t) { e.preventDefault(); focusLine(+t.dataset.l); }
        } else if (e.key === 'ArrowDown' && a === ta.value.length && b === a) {
            const t = rows.slice(li + 1).find(Boolean);
            if (t) { e.preventDefault(); focusLine(+t.dataset.l, 0); }
        }
    });

    return {
        load(lines, marks, times) {
            S.EL = lines.map(toEL);
            if (times) S.EL.forEach((L, i) => { L.t = times[i]; });   // practice lyrics: each line keeps its start time
            S.MK = marks.map((m) => ({ ...m }));
            S.dirty = false;
            openK = null;
            hide();
            render();
        },
        /** What to save. Lines left empty are dropped (a section that loses all its lines stays, empty). */
        lines() {
            const keep = S.EL.map((L) => L.inst || L.text.trim() !== '' || chordCount(L) > 0);
            const before = [];
            let n = 0;
            S.EL.forEach((_, i) => { before[i] = n; if (keep[i]) n++; });
            before[S.EL.length] = n;
            return {
                lines: S.EL.filter((_, i) => keep[i]).map(fromEL),
                times: S.EL.filter((_, i) => keep[i]).map((L) => L.t),
                marks: S.MK.map((m) => ({ ...m, at: before[Math.min(m.at, S.EL.length)] })),
            };
        },
        isDirty: () => S.dirty,
        clean() { S.dirty = false; onChange?.(false); },
        render,
    };
}
