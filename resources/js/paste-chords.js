// Turns pasted text into practice lines and sections. Two layouts are understood, and they can be mixed:
//
//   A       B               chords on their own line, over the words that follow
//   Lyrics sample
//
//   [A]Lyrics [B]sample     ChordPro: the chords sit inside the words
//
// Headings such as "Verse 1", "[Chorus]", "(Bridge)" or ChordPro's {c: Verse 1} / {start_of_chorus} start a section.
// The result is what the practice editor loads: `lines` (text with [chord] marks) and `marks` ({ type, at }).
// Every line comes back without a time: the times are set by hand afterwards.

const CHORD = /^\(?[A-G][#b]?(?:maj|min|m|M|dim|aug|sus|add|\+|°|º)?\d*(?:(?:sus|add|maj|min|dim|aug|b|#)\d*)*(?:\/[A-G][#b]?)?\)?$/;
const NOISE = /^[|\-–—/:.]+$/;          // bar lines and dashes between chords
const NC = /^N\.?C\.?$/i;

const WORDS = [
    ['intro', /^intro(?:duction)?$/],
    ['outro', /^(?:outro|ending|end)$/],
    ['pre', /^pre-?\s?chorus$|^prechorus$/],
    ['chorus', /^chorus$|^refrain$/],
    ['bridge', /^bridge$/],
    ['solo', /^(?:solo|instrumental|interlude|break)$/],
    ['tag', /^(?:tag|turnaround|post-?chorus|transition|last\s?\d*)$/],
    ['verse', /^verse$/],
];

/** The section type a heading line names, or null when the line is not a heading. */
export function headingType(raw) {
    let s = raw.trim();
    let m = s.match(/^\{\s*(?:c|comment|ci|comment_italic|cb|comment_box)\s*:\s*(.+?)\s*\}$/i);
    if (m) s = m[1];
    else if ((m = s.match(/^\{\s*start_of_(\w+)(?:\s*:?\s*(.*?))?\s*\}$/i))) s = m[2] ? m[2] : m[1];
    else if ((m = s.match(/^\{\s*so([cvb])(?:\s*:?\s*(.*?))?\s*\}$/i))) s = m[2] || { c: 'chorus', v: 'verse', b: 'bridge' }[m[1].toLowerCase()];
    else if (/^\{/.test(s)) return null;
    s = s.replace(/^[\[(]\s*|\s*[\])]$/g, '').replace(/:$/, '').trim().toLowerCase();
    s = s.replace(/\s*\d+\s*$/, '').replace(/\s*x\d+$/, '').trim();
    for (const [type, re] of WORDS) if (re.test(s)) return type;
    return null;
}

const isChordToken = (t) => CHORD.test(t) || NC.test(t);

/** A line made only of chords (and bar lines or dashes between them). */
export function isChordRow(line) {
    const toks = line.trim().split(/\s+/).filter(Boolean);
    if (!toks.length) return false;
    let chords = 0;
    for (const t of toks) { if (isChordToken(t)) chords++; else if (!NOISE.test(t)) return false; }
    return chords > 0;
}

/** Chords over words: each chord goes in front of the letter it sits over. */
export function mergeRow(chordRow, lyric) {
    const at = [];
    for (const m of chordRow.matchAll(/\S+/g)) if (isChordToken(m[0])) at.push([m.index, m[0].replace(/^\(|\)$/g, '')]);
    let out = '', last = 0;
    for (const [col, ch] of at) {
        const i = Math.min(col, lyric.length);
        out += lyric.slice(last, i) + `[${ch}]`;
        last = i;
    }
    return out + lyric.slice(last);
}

const chordsOnly = (row) => [...row.matchAll(/\S+/g)].filter((m) => isChordToken(m[0])).map((m) => `[${m[0].replace(/^\(|\)$/g, '')}]`).join('   ');

export function parsePaste(text) {
    const src = text.replace(/\r\n?/g, '\n').replace(/\t/g, '    ').split('\n');
    const lines = [], marks = [];
    let i = 0;
    while (i < src.length) {
        const raw = src[i].replace(/\s+$/, '');
        i++;
        if (!raw.trim()) continue;
        const type = headingType(raw);
        if (type) { marks.push({ type, at: lines.length }); continue; }
        if (/^\{\s*(?:end_of_|eo[cvb]\b|title|t\s*:|subtitle|artist|key|capo|tempo|time|ccli|comment|c\s*:)/i.test(raw.trim()) || (/^\{.*\}$/.test(raw.trim()) && !/\[/.test(raw))) continue;
        if (!/\[[^\]]+\]/.test(raw) && isChordRow(raw)) {
            // chords over words: the next line with words is the one they sit over
            let j = i;
            while (j < src.length && !src[j].trim()) j++;
            const next = j < src.length ? src[j].replace(/\s+$/, '') : null;
            if (next !== null && !headingType(next) && !isChordRow(next) && !/^\{/.test(next.trim())) {
                lines.push(mergeRow(raw, next).replace(/^((?:\[[^\]]*\])*)\s+/, '$1'));
                i = j + 1;
            } else {
                lines.push(chordsOnly(raw));     // a line of chords with no words: an instrumental line
            }
            continue;
        }
        lines.push(raw.replace(/^\s+/, ''));
    }
    // a chart always starts with a section
    if (!marks.length || marks[0].at > 0) marks.unshift({ type: 'verse', at: 0 });
    return { lines, marks };
}
