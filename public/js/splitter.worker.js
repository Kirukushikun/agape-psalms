// Splits a song into six stems with HT-Demucs (ONNX, onnxruntime-web) and packs each stem as Ogg Opus.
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
  const { out, seconds } = await split(left, right, engine, threads);
  left = right = null;
  for (const [k, [name, at]] of TRACKS.entries()) {
    say('save', 0.8 + 0.2 * k / TRACKS.length, `Compressing ${name}`);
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
