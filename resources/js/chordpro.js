// ChordPro line parsing, client side (mirror of App\Services\Chords::parse).
export function parse(l) {
    const out = [];
    const re = /\[([^\]]+)\]/g;
    let last = 0, chord = '', m;
    while ((m = re.exec(l))) {
        out.push([chord, l.slice(last, m.index)]);
        chord = m[1];
        last = re.lastIndex;
    }
    out.push([chord, l.slice(last)]);
    return out.filter((x) => x[0] || x[1]);
}
