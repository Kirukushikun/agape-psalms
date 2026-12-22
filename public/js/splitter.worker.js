// Splits a song into six stems with HT-Demucs (ONNX, onnxruntime-web), finds its key, chords and tempo, and packs each stem as Ogg Opus.
// Ported from ICVault's Stem Splitter worker. The model loads from huggingface.co, the runtime from jsdelivr,
// both at run time (pinned); the model is cached in the browser after the first download.
const ORT = 'https://cdn.jsdelivr.net/npm/onnxruntime-web@1.31.1/dist/ort.webgpu.min.mjs';
const MODEL = { url: 'https://huggingface.co/kramp/htdemucs-6s-webgpu-onnx/resolve/main/htdemucs_6s.onnx', mb: 285 };
const CACHE = 'agape-splitter-model';
const RATE = 44100, N = 343980, OVERLAP = Math.floor(N / 4), STRIDE = N - OVERLAP, OPUS_BITRATE = 160000;
// The model's own order is drums, bass, other, vocals, guitar, piano; `at` is where each sits in it.
const TRACKS = [['vocals', 3], ['drums', 0], ['bass', 1], ['guitar', 4], ['piano', 5], ['other', 2]];

const fmt = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
const mb = (n) => (n / 1048576).toFixed(0) + ' MB';
const tick = () => new Promise((r) => setTimeout(r, 0));
// phase: model | split | save; pct is 0..1 across the whole job
const say = (phase, pct, text) => postMessage({ type: 'progress', phase, pct, text });

let ort, sessions = {};
async function modelBytes() {
  const cache = await caches.open(CACHE);
  let res = await cache.match(MODEL.url);
  if (res) return new Uint8Array(await res.arrayBuffer());
  res = await fetch(MODEL.url);
  if (!res.ok) throw new Error(`The model download failed (${res.status}).`);
  const total = +res.headers.get('content-length') || 0, reader = res.body.getReader(), parts = [];
  for (let got = 0; ;) {
    const { done, value } = await reader.read();
    if (done) break;
    parts.push(value); got += value.length;
    say('model', 0.02, `Downloading the model, once only: ${mb(got)}${total ? ' of ' + mb(total) : ''}`);
  }
  const blob = new Blob(parts);
  // Keeping it for next time is a bonus: if the browser has no room (private windows), the split still goes on.
  try { await cache.put(MODEL.url, new Response(blob)); } catch { /* not kept */ }
  return new Uint8Array(await blob.arrayBuffer());
}
async function session(kind, threads) {
  if (sessions[kind]) return sessions[kind];
  ort ??= await import(/* @vite-ignore */ ORT);
  ort.env.wasm.numThreads = threads;
  const bytes = await modelBytes();
  say('model', 0.04, 'Loading the model');
  await tick();
  return (sessions[kind] = await ort.InferenceSession.create(bytes, {
    executionProviders: kind === 'webgpu' ? ['webgpu'] : ['wasm'],
    graphOptimizationLevel: 'all',
  }));
}

async function split(L, R, engine, threads) {
  const take = L.length;
  // Demucs' own command line scales the song to zero mean and unit spread first, and back after.
  let sum = 0, sq = 0;
  for (let i = 0; i < take; i++) { const m = (L[i] + R[i]) / 2; sum += m; sq += m * m; }
  const mean = sum / take, std = Math.sqrt(Math.max(sq / take - mean * mean, 1e-10));

  const sess = await session(engine, threads);
  const out = Array.from({ length: 6 }, () => [new Float32Array(take), new Float32Array(take)]);
  const weight = new Float32Array(take);
  // Each window fades in and out over the overlap, so neighbouring parts blend without seams.
  const win = new Float32Array(N);
  for (let i = 0; i < N; i++) win[i] = Math.min(1, (i + 1) / (OVERLAP + 1), (N - i) / (OVERLAP + 1));

  const parts = Math.max(1, Math.ceil((take - OVERLAP) / STRIDE)), times = [];
  const input = new Float32Array(2 * N), started = performance.now();
  say('split', 0.1, `Splitting, part 1 of ${parts}`);
  for (let c = 0; c < parts; c++) {
    const start = c * STRIDE, len = Math.min(N, take - start);
    input.fill(0);
    for (let i = 0; i < len; i++) { input[i] = (L[start + i] - mean) / std; input[N + i] = (R[start + i] - mean) / std; }
    const t0 = performance.now();
    const res = await sess.run({ mix: new ort.Tensor('float32', input, [1, 2, N]) });
    times.push(performance.now() - t0);
    const stems = res.stems.data;
    for (let s = 0; s < 6; s++) for (let ch = 0; ch < 2; ch++) {
      const row = (s * 2 + ch) * N, dst = out[s][ch];
      for (let i = 0; i < len; i++) dst[start + i] += stems[row + i] * win[i];
    }
    for (let i = 0; i < len; i++) weight[start + i] += win[i];
    res.stems.dispose?.();
    const avg = times.reduce((a, b) => a + b, 0) / times.length;
    say('split', 0.1 + 0.7 * (c + 1) / parts, `Splitting, ${Math.round(100 * (c + 1) / parts)}%` + (c + 1 < parts ? `, about ${fmt((parts - c - 1) * avg / 1000)} left` : ''));
  }
  for (const [l, r] of out) for (let i = 0; i < take; i++) { const w = weight[i] || 1; l[i] = l[i] / w * std + mean; r[i] = r[i] / w * std + mean; }
  return { out, seconds: (performance.now() - started) / 1000 };
}

/* ---------- beat ---------- */
// Finds the beat from the drum track: when hits land (onsets), the most likely tempo
// from how they repeat, then a beat-by-beat path that may drift a little with the band.
function findBeats(out, take) {
  const HOP = 441, fps = RATE / HOP, n = Math.floor(take / HOP);
  const drums = out[0], loud = new Float32Array(n);
  let drumSq = 0, allSq = 0;
  for (let i = 0; i < take; i += 8) { const d = drums[0][i] + drums[1][i]; drumSq += d * d; for (const s of out) allSq += (s[0][i] + s[1][i]) ** 2 / 6; }
  // With hardly any drums, listen to everything instead.
  const src = drumSq > 0.05 * allSq ? [drums] : out;
  for (let f = 0; f < n; f++) {
    let e = 0;
    for (const s of src) for (let i = f * HOP, end = i + HOP; i < end; i += 2) { const v = s[0][i] + s[1][i]; e += v * v; }
    loud[f] = Math.log(1e-6 + e / HOP);
  }
  const on = new Float32Array(n);
  for (let f = 1; f < n; f++) on[f] = Math.max(0, loud[f] - loud[f - 1]);
  let mean = 0; for (const v of on) mean += v; mean /= n || 1;
  let sd = 0; for (const v of on) sd += (v - mean) ** 2; sd = Math.sqrt(sd / (n || 1)) || 1;
  for (let f = 0; f < n; f++) on[f] /= sd;

  // Tempo between 70 and 180 beats a minute, leaning towards 120.
  const lo = Math.round(fps * 60 / 180), hi = Math.round(fps * 60 / 70);
  let best = -1, P = Math.round(fps / 2);
  for (let lag = lo; lag <= hi; lag++) {
    let s = 0;
    for (let f = lag; f < n; f++) s += on[f] * on[f - lag];
    s = s / Math.max(1, n - lag) * Math.exp(-0.5 * (Math.log2(60 * fps / lag / 120) / 0.9) ** 2);
    if (s > best) { best = s; P = lag; }
  }
  // Each beat is a hit, one beat-length after the last; straying from that costs.
  const score = new Float32Array(n), back = new Int32Array(n).fill(-1), TIGHT = 100;
  for (let f = 0; f < n; f++) {
    let top = 0, from = -1;
    for (let p = f - 2 * P; p <= f - Math.round(P / 2); p++) {
      if (p < 0) continue;
      const v = score[p] - TIGHT * Math.log((f - p) / P) ** 2;
      if (from < 0 || v > top) { top = v; from = p; }
    }
    score[f] = on[f] + (from >= 0 ? Math.max(0, top) : 0);
    back[f] = from >= 0 && top > 0 ? from : -1;
  }
  let end = Math.max(0, n - P);
  for (let f = end; f < n; f++) if (score[f] > score[end]) end = f;
  const beats = [];
  for (let f = end; f >= 0; f = back[f]) beats.push(+(f / fps).toFixed(3));
  beats.reverse();
  const gaps = beats.slice(1).map((b, i) => b - beats[i]).sort((a, b) => a - b);
  const period = gaps[Math.floor(gaps.length / 2)] || P / fps;
  return { times: beats, period: +period.toFixed(4), bpm: Math.round(60 / period) };
}

/* ---------- chords ---------- */
// Listens to the bass, guitar, piano and other tracks only, so drums and voice can't
// pull it off. Measures how strong each of the 12 notes is about five times a second,
// matches that against every major and minor chord (the bass track votes for the
// root), then picks the most likely run of chords, which mustn't flicker between frames.

function fft(re, im) {
  const n = re.length;
  for (let i = 1, j = 0; i < n; i++) {
    let bit = n >> 1;
    for (; j & bit; bit >>= 1) j ^= bit;
    j ^= bit;
    if (i < j) { [re[i], re[j]] = [re[j], re[i]]; [im[i], im[j]] = [im[j], im[i]]; }
  }
  for (let len = 2; len <= n; len <<= 1) {
    const ang = -2 * Math.PI / len, half = len >> 1;
    for (let j = 0; j < half; j++) {
      const wr = Math.cos(ang * j), wi = Math.sin(ang * j);
      for (let i = j; i < n; i += len) {
        const b = i + half, xr = re[b] * wr - im[b] * wi, xi = re[b] * wi + im[b] * wr;
        re[b] = re[i] - xr; im[b] = im[i] - xi; re[i] += xr; im[i] += xi;
      }
    }
  }
}

// Tuned on a test song with a walking bass and a busy melody: the bass and "other" tracks
// count for less, because their passing notes were turning one chord into several.
const W_OTHER = 0.5, W_BASS = 0.25, W_ROOT = 0.15, CHANGE = 4, MIN_LEN = 0.8, VOCAB = 0.06;

function findChords(out, take) {
  const D = 4, SR = RATE / D, F = 8192, H = 2048, n = Math.floor(take / D);
  const [, bass, other, , guitar, piano] = out;
  const harm = new Float32Array(n), low = new Float32Array(n);
  for (let i = 0; i < n; i++) {
    let h = 0, b = 0;
    for (let k = i * D, e = k + D; k < e; k++) {
      const bb = bass[0][k] + bass[1][k];
      h += guitar[0][k] + guitar[1][k] + piano[0][k] + piano[1][k] + W_OTHER * (other[0][k] + other[1][k]) + W_BASS * bb;
      b += bb;
    }
    harm[i] = h / (2 * D); low[i] = b / (2 * D);
  }
  const frames = n < F ? 0 : 1 + Math.floor((n - F) / H);
  if (!frames) return { segs: [], key: { root: 0, minor: false } };

  const hann = new Float32Array(F).map((_, i) => 0.5 - 0.5 * Math.cos(2 * Math.PI * i / F));
  const re = new Float32Array(F), im = new Float32Array(F);
  const spectrum = (sig, at) => {
    for (let i = 0; i < F; i++) { re[i] = sig[at + i] * hann[i]; im[i] = 0; }
    fft(re, im);
    const mag = new Float32Array(F / 2);
    for (let k = 0; k < F / 2; k++) mag[k] = Math.hypot(re[k], im[k]);
    return mag;
  };
  const harmMags = [], lowMags = [];
  for (let f = 0; f < frames; f++) { harmMags.push(spectrum(harm, f * H)); lowMags.push(spectrum(low, f * H)); }

  // Songs aren't always tuned to A = 440 Hz: measure how far off the loudest peaks sit.
  let cs = 0, sn = 0;
  for (const mag of harmMags) {
    let top = 0;
    for (let k = 40; k < 750; k++) top = Math.max(top, mag[k]);
    for (let k = 40; k < 750; k++) {
      const a = mag[k - 1], b = mag[k], c = mag[k + 1];
      if (b < top * 0.2 || b <= a || b < c) continue;
      const peak = k + 0.5 * (a - c) / (a - 2 * b + c), p = 12 * Math.log2(peak * SR / F / 440);
      const dev = p - Math.round(p);
      cs += b * Math.cos(2 * Math.PI * dev); sn += b * Math.sin(2 * Math.PI * dev);
    }
  }
  const tune = Math.atan2(sn, cs) / (2 * Math.PI);

  // Which note each frequency bin belongs to, and how squarely.
  const note = new Int16Array(F / 2).fill(-1), fit = new Float32Array(F / 2);
  for (let k = 1; k < F / 2; k++) {
    const p = 12 * Math.log2(k * SR / F / 440) + 69 - tune, m = Math.round(p), d = Math.abs(p - m);
    if (d < 0.5) { note[k] = m; fit[k] = Math.cos(Math.PI * d) ** 2; }
  }
  const chroma = (mag, lo, hi) => {
    const loud = new Float32Array(128), c = new Float32Array(12);
    for (let k = 1; k < F / 2; k++) { const m = note[k]; if (m >= lo && m <= hi) loud[m] = Math.max(loud[m], mag[k] * fit[k]); }
    for (let m = lo; m <= hi; m++) c[m % 12] += loud[m];
    return c;
  };
  const H12 = harmMags.map(m => chroma(m, 36, 96)), B12 = lowMags.map(m => chroma(m, 24, 59));

  // Even out the frames a little, and note how loud each is.
  const smooth = rows => rows.map((_, f) => {
    const c = new Float32Array(12);
    for (let g = Math.max(0, f - 2); g <= Math.min(rows.length - 1, f + 2); g++) for (let i = 0; i < 12; i++) c[i] += rows[g][i];
    return c;
  });
  const hc = smooth(H12), bc = smooth(B12);
  const energy = hc.map(c => c.reduce((a, b) => a + b, 0)), bassEnergy = bc.map(c => c.reduce((a, b) => a + b, 0));
  const loudest = [...energy].sort((a, b) => a - b)[Math.floor(frames * 0.9)] || 1;
  const bassLoud = [...bassEnergy].sort((a, b) => a - b)[Math.floor(frames * 0.9)] || 1;

  // 24 chords and "no chord", scored for every frame.
  const S = 25, score = new Float32Array(frames * S), K = 10;
  for (let f = 0; f < frames; f++) {
    const c = hc[f], len = Math.hypot(...c) || 1, b = bc[f], bs = bassEnergy[f] > bassLoud * 0.1 ? bassEnergy[f] : 0;
    for (let r = 0; r < 12; r++) for (let q = 0; q < 2; q++) {
      const third = (r + (q ? 3 : 4)) % 12, fifth = (r + 7) % 12;
      let s = (c[r] + c[third] + c[fifth]) / len / Math.sqrt(3);
      if (bs) s += W_ROOT * b[r] / bs;
      score[f * S + r * 2 + q] = K * s;
    }
    score[f * S + 24] = K * (energy[f] < loudest * 0.06 ? 1.3 : 0.35);
  }

  // The best path through them, where every change of chord costs a little; only the
  // chords in `allowed` may be used.
  const back = new Uint8Array(frames * S);
  const walk = allowed => {
    let prev = new Float32Array(S), cur = new Float32Array(S);
    for (let s = 0; s < S; s++) prev[s] = allowed.has(s) ? score[s] : -Infinity;
    for (let f = 1; f < frames; f++) {
      let best = 24;
      for (const s of allowed) if (prev[s] > prev[best]) best = s;
      for (let s = 0; s < S; s++) {
        if (!allowed.has(s)) { cur[s] = -Infinity; continue; }
        const stay = prev[s], move = prev[best] - CHANGE;
        back[f * S + s] = stay >= move ? s : best;
        cur[s] = Math.max(stay, move) + score[f * S + s];
      }
      [prev, cur] = [cur, prev];
    }
    const path = new Uint8Array(frames);
    path[frames - 1] = prev.indexOf(Math.max(...prev));
    for (let f = frames - 1; f > 0; f--) path[f - 1] = back[f * S + path[f]];
    return path;
  };
  // Songs mostly loop a handful of chords. A first pass finds them; the second keeps to
  // those, so a passing bass note or melody can't add one-off chords that aren't there.
  const first = walk(new Set(Array.from({ length: S }, (_, s) => s)));
  const time = new Float32Array(24);
  first.forEach(s => { if (s < 24) time[s]++; });
  const sung = time.reduce((a, b) => a + b, 0) || 1, allowed = new Set([24]);
  let covered = 0;
  for (const s of [...time.keys()].sort((a, b) => time[b] - time[a])) {
    if (time[s] / sung < VOCAB || covered >= 0.95 || allowed.size > 8) break;
    allowed.add(s); covered += time[s] / sung;
  }
  const path = walk(allowed);

  // Into timed chords, dropping any too short to play.
  const at = f => f === 0 ? 0 : (f * H + F / 2 - H / 2) / SR;
  let segs = [];
  for (let f = 0; f < frames; f++) {
    if (f && path[f] === path[f - 1]) continue;
    segs.push({ start: at(f), s: path[f] });
  }
  segs.forEach((g, i) => g.end = segs[i + 1]?.start ?? take / RATE);
  for (let i = 0; i < segs.length; i++) {
    if (segs.length > 1 && segs[i].end - segs[i].start < MIN_LEN) {
      if (i > 0) segs[i - 1].end = segs[i].end; else segs[1].start = segs[0].start;
      segs.splice(i--, 1);
    }
  }
  segs = segs.reduce((list, g) => {
    const last = list[list.length - 1];
    if (last && last.s === g.s) last.end = g.end; else list.push(g);
    return list;
  }, []).map(g => ({ start: g.start, end: g.end, root: g.s === 24 ? -1 : g.s >> 1, minor: (g.s & 1) === 1 }));

  // The key, from how much each note sounds over the whole song (Krumhansl-Kessler profiles).
  const MAJ = [6.35, 2.23, 3.48, 2.33, 4.38, 4.09, 2.52, 5.19, 2.39, 3.66, 2.29, 2.88];
  const MIN = [6.33, 2.68, 3.52, 5.38, 2.60, 3.53, 2.54, 4.75, 3.98, 2.69, 3.34, 3.17];
  const all = new Float32Array(12);
  hc.forEach(c => { const t = c.reduce((a, b) => a + b, 0) || 1; for (let i = 0; i < 12; i++) all[i] += c[i] / t; });
  const corr = (x, y) => {
    const mx = x.reduce((a, b) => a + b) / 12, my = y.reduce((a, b) => a + b) / 12;
    let n = 0, dx = 0, dy = 0;
    for (let i = 0; i < 12; i++) { n += (x[i] - mx) * (y[i] - my); dx += (x[i] - mx) ** 2; dy += (y[i] - my) ** 2; }
    return n / Math.sqrt(dx * dy || 1);
  };
  let key = { root: 0, minor: false, r: -2 };
  for (let r = 0; r < 12; r++) for (const minor of [false, true]) {
    const base = minor ? MIN : MAJ, prof = base.map((_, i) => base[(i - r + 12) % 12]);
    const v = corr(all, prof);
    if (v > key.r) key = { root: r, minor, r: v };
  }
  return { segs, key };
}

// ---- what the stems tell us: key, tempo, first beat, chords ------------------------------------------------------
// The finders above are ICVault's, unchanged. Names are written the way a band writes them.
const KEY_MAJ = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'F#', 'G', 'Ab', 'A', 'Bb', 'B'], KEY_MIN = ['C', 'C#', 'D', 'Eb', 'E', 'F', 'F#', 'G', 'G#', 'A', 'Bb', 'B'];
const SHARP = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'], FLAT = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'Gb', 'G', 'Ab', 'A', 'Bb', 'B'];
const FLAT_KEYS = new Set(['F', 'Bb', 'Eb', 'Ab', 'Db', 'Gb', 'Dm', 'Gm', 'Cm', 'Fm', 'Bbm', 'Ebm']);

function analyse(out, take) {
  let found = null, beats = null;
  try { found = findChords(out, take); } catch (e) { console.warn('Chord finding failed', e); }
  try { beats = findBeats(out, take); } catch (e) { console.warn('Beat finding failed', e); }

  const sung = found ? found.segs.filter((g) => g.root >= 0) : [];
  const key = sung.length ? (found.key.minor ? KEY_MIN : KEY_MAJ)[found.key.root] + (found.key.minor ? 'm' : '') : null;
  const names = FLAT_KEYS.has(key) ? FLAT : SHARP;
  const chords = sung.map((g) => ({ s: +g.start.toFixed(1), e: +g.end.toFixed(1), c: names[g.root] + (g.minor ? 'm' : '') }));

  // A tempo only counts if enough beats were found to trust it.
  const steady = beats && beats.times.length >= 8 && beats.bpm >= 30 && beats.bpm <= 300;
  return { key, chords, bpm: steady ? beats.bpm : null, offset: steady ? +(beats.times[0] % beats.period).toFixed(3) : null };
}

// ---- Ogg Opus: the encoder gives raw Opus packets; a player needs a container ---------------------------------
const CRC = (() => { const t = new Uint32Array(256); for (let i = 0; i < 256; i++) { let r = i << 24; for (let k = 0; k < 8; k++) r = r & 0x80000000 ? (r << 1) ^ 0x04c11db7 : r << 1; t[i] = r >>> 0; } return t; })();
function crc32(b) { let c = 0; for (let i = 0; i < b.length; i++) c = ((c << 8) ^ CRC[((c >>> 24) ^ b[i]) & 255]) >>> 0; return c; }

function oggPage(packets, { granule, seq, serial, type }) {
  const lacing = [];
  for (const p of packets) { let n = p.length; while (n >= 255) { lacing.push(255); n -= 255; } lacing.push(n); }
  const body = packets.reduce((a, p) => a + p.length, 0), out = new Uint8Array(27 + lacing.length + body), v = new DataView(out.buffer);
  out.set([0x4f, 0x67, 0x67, 0x53, 0, type]);
  v.setBigUint64(6, BigInt(granule), true); v.setUint32(14, serial, true); v.setUint32(18, seq, true);
  out[26] = lacing.length; out.set(lacing, 27);
  let o = 27 + lacing.length; for (const p of packets) { out.set(p, o); o += p.length; }
  v.setUint32(22, crc32(out), true);
  return out;
}
const text = (s) => new TextEncoder().encode(s);
function opusHead(desc) {
  if (desc && desc.length >= 19 && String.fromCharCode(...desc.slice(0, 8)) === 'OpusHead') return desc;
  const h = new Uint8Array(19), v = new DataView(h.buffer);
  h.set(text('OpusHead')); h[8] = 1; h[9] = 2; v.setUint16(10, 312, true); v.setUint32(12, RATE, true);
  return h;
}
function oggOpus(packets, durations, head) {
  const serial = (Math.random() * 0xffffffff) >>> 0, tags = new Uint8Array([...text('OpusTags'), 5, 0, 0, 0, ...text('agape'), 0, 0, 0, 0]);
  const pages = [oggPage([head], { granule: 0, seq: 0, serial, type: 2 }), oggPage([tags], { granule: 0, seq: 1, serial, type: 0 })];
  let seq = 2, granule = 0, batch = [], segs = 0;
  const flush = (last) => { if (!batch.length) return; pages.push(oggPage(batch, { granule, seq: seq++, serial, type: last ? 4 : 0 })); batch = []; segs = 0; };
  packets.forEach((p, i) => {
    const need = Math.floor(p.length / 255) + 1;
    if (segs + need > 250) flush(false);
    batch.push(p); segs += need; granule += Math.round(durations[i] * 0.048);   // µs to 48 kHz samples
    if (i === packets.length - 1) flush(true);
  });
  const size = pages.reduce((a, p) => a + p.length, 0), all = new Uint8Array(size);
  let o = 0; for (const p of pages) { all.set(p, o); o += p.length; }
  return all;
}

async function pack(l, r) {
  const packets = [], durations = [];
  let config = null, failed = null;
  const enc = new AudioEncoder({
    output: (chunk, info) => {
      const d = new Uint8Array(chunk.byteLength); chunk.copyTo(d);
      packets.push(d); durations.push(chunk.duration || 20000);
      if (info?.decoderConfig && !config) config = info.decoderConfig;
    },
    error: (e) => { failed = e; },
  });
  enc.configure({ codec: 'opus', sampleRate: RATE, numberOfChannels: 2, bitrate: OPUS_BITRATE });
  for (let i = 0; i < l.length; i += RATE) {
    const n = Math.min(RATE, l.length - i), data = new Float32Array(n * 2);
    data.set(l.subarray(i, i + n)); data.set(r.subarray(i, i + n), n);
    enc.encode(new AudioData({ format: 'f32-planar', sampleRate: RATE, numberOfFrames: n, numberOfChannels: 2, timestamp: Math.round(i / RATE * 1e6), data }));
    if (enc.encodeQueueSize > 8) await new Promise((ok) => enc.addEventListener('dequeue', ok, { once: true }));
  }
  await enc.flush(); enc.close();
  if (failed || !packets.length) throw new Error(`Couldn't compress the tracks (${failed?.message || 'no Opus encoder in this browser'}).`);
  const desc = config?.description;
  const head = desc ? new Uint8Array(ArrayBuffer.isView(desc) ? desc.buffer.slice(desc.byteOffset, desc.byteOffset + desc.byteLength) : desc) : null;
  return oggOpus(packets, durations, opusHead(head));
}

async function run({ left, right, engine, threads }) {
  const take = left.length;
  const { out, seconds } = await split(left, right, engine, threads);
  left = right = null;
  say('save', 0.8, 'Finding the key, chords and tempo');
  await tick();
  postMessage({ type: 'analysis', ...analyse(out, take) });
  for (const [k, [name, at]] of TRACKS.entries()) {
    say('save', 0.84 + 0.16 * k / TRACKS.length, `Compressing ${name}`);
    const bytes = await pack(out[at][0], out[at][1]);
    out[at] = null;
    postMessage({ type: 'stem', name, bytes }, [bytes.buffer]);
  }
  return seconds;
}
onmessage = async (e) => {
  try {
    postMessage({ type: 'done', took: await run(e.data) });
  } catch (error) {
    postMessage({ type: 'error', message: error?.message || String(error) });
  }
};
