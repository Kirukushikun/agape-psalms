// The splitter on the Tracks page (Admins, on a capable PC). One song at a time: a new split starts straight away on
// this computer, and "Split now" on the first song in line starts that one; the rest wait. Each song: get its audio,
// split it with HT-Demucs in a worker, send the six stems to the server and mark the request ready, with the three
// stages drawn on the page. Heartbeats keep the claim alive. Timed lyrics come from LRCLIB and are saved as the
// song's practice lyrics when it has no chart of its own.

const $ = (s, root = document) => root.querySelector(s);
const xsrf = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
const mb = (n) => (n / 1048576).toFixed(0) + ' MB';
const RATE = 44100, MAX_MINUTES = 10, PIECE = 900 * 1024;   // under the 1 MB a web server usually accepts at once
const MODEL_URL = 'https://huggingface.co/kramp/htdemucs-6s-webgpu-onnx/resolve/main/htdemucs_6s.onnx', MODEL_CACHE = 'agape-splitter-model';
const api = (path, o = {}) => fetch(path, { credentials: 'same-origin', ...o, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), ...(o.headers || {}) } });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

// The three stages, from the overall progress (0 to 1): 1 get the audio, 2 split, 3 compress and save.
// The server draws the same stages from the saved progress (components/tracks/stages.blade.php).
const STAGE_ENDS = [0.05, 0.77, 1];

// ---- lyrics: LRCLIB (lrclib.net), a free, open library whose lyrics are mostly timed line by line. Only the
// song's name, artist and length are sent.
// Video titles carry extras like "(Official Video)" or "Artist - Song"; this pulls out the song.
function guess(title, artist) {
  let track = title
    .replace(/\s*[([][^)\]]*\b(official|video|audio|lyrics?|visuali[sz]er|hd|4k|remaster(ed)?|mv|m\/v)\b[^)\]]*[)\]]/gi, '')
    .replace(/\s+\|.*$/, '')
    .replace(/\b(official (music )?video|lyrics? video)\b/gi, '').trim();
  let who = (artist || '').replace(/\s*-\s*topic$/i, '').replace(/vevo$/i, '').trim();
  const dash = track.match(/^(.+?)\s+[-–—]\s+(.+)$/);
  if (dash) [, who, track] = dash;
  track = track.replace(/\s+(ft\.?|feat\.?|featuring)\s.*$/i, '').trim();
  return `${track} ${who}`.trim();
}
function parseLrc(text) {
  const out = [];
  for (const row of text.split(/\r?\n/)) {
    const words = row.replace(/\[[^\]]*\]/g, '').trim();
    if (!words) continue;   // a gap in the singing
    for (const m of row.matchAll(/\[(\d+):(\d+(?:\.\d+)?)\]/g)) out.push({ text: words.slice(0, 600), t: +m[1] * 60 + +m[2] });
  }
  return out.sort((a, b) => a.t - b.t);
}
// The lines to keep with the song, or null. The closest in length wins; timed lyrics only count if the version is
// within 45 s of this one, otherwise untimed lyrics are spread evenly over the recording.
async function lookUpLyrics(query, seconds) {
  try {
    const res = await fetch(`https://lrclib.net/api/search?q=${encodeURIComponent(query)}`);
    if (!res.ok) return null;
    const off = (x) => Math.abs(x.duration - seconds);
    const usable = (await res.json()).filter((x) => !x.instrumental && (x.syncedLyrics || x.plainLyrics)).sort((a, b) => off(a) - off(b));
    const timed = usable.find((x) => x.syncedLyrics && off(x) <= 45), pick = timed || usable[0];
    if (!pick) return null;
    let lines = timed ? parseLrc(timed.syncedLyrics) : [];
    if (!lines.length) {
      const words = (pick.plainLyrics || parseLrc(pick.syncedLyrics || '').map((l) => l.text).join('\n')).split(/\r?\n/).map((l) => l.trim().slice(0, 600)).filter(Boolean);
      lines = words.map((text, i) => ({ text, t: Math.round(i * seconds / words.length * 10) / 10 }));
      return lines.length ? { lines: lines.slice(0, 400), timed: false } : null;
    }
    return { lines: lines.slice(0, 400), timed: true };
  } catch { return null; }
}

let current = null;   // the splitter of the page that is open
let wired = false;

export function initSplitter(wire) {
  const isolated = self.crossOriginIsolated, cores = navigator.hardwareConcurrency || 4, threads = isolated ? Math.min(cores, 8) : 1;
  current = makeSplitter(wire, threads);

  // What this computer will use, shown in the New split sheet.
  const engine = $('[data-sp-engine]');
  if (engine) engine.textContent = `Processor, ${isolated ? `${cores} cores` : '1 core'}`;
  const warn = $('[data-sp-warn]');
  if (warn) warn.hidden = isolated;
  const model = $('[data-sp-model]');
  if (model) {
    model.textContent = '285 MB, downloads on the first split';
    caches?.open(MODEL_CACHE).then((c) => c.match(MODEL_URL)).then((hit) => { if (hit) model.textContent = 'Ready on this computer (285 MB)'; }).catch(() => {});
  }

  wire.$on('split-now', (e) => current?.run(e?.id ?? e?.[0]?.id ?? null));
  if (!wired) {
    wired = true;
    document.addEventListener('click', (e) => { const b = e.target.closest('[data-sp-run]'); if (b) current?.run(+b.dataset.id || null); });
    addEventListener('beforeunload', (e) => { if (current?.busy()) { e.preventDefault(); e.returnValue = ''; } });
  }
}

function makeSplitter(wire, threads) {
  let on = false, ctl = null, worker = null, job = null, pct = 0, card = null;

  // ---- the card for the song being split here --------------------------------------------------------------
  function mountCard() {
    const slot = $('#spSlot'), tpl = $('#spLocalTpl');
    if (!slot || !tpl) return;
    slot.replaceChildren(tpl.content.cloneNode(true));
    card = $('[data-local]', slot);
    $('[data-title]', card).textContent = job.title;
    $('[data-stop]', card).onclick = stop;
  }
  function paint(text, p) {
    if (!card) return;
    if (text != null) $('[data-text]', card).textContent = text;
    if (p != null) pct = p;
    $('[data-pct]', card).textContent = Math.round(pct * 100) + '%';
    $('[data-ring]', card).style.strokeDashoffset = (182.2 * (1 - pct)).toFixed(1);
    const at = pct < STAGE_ENDS[0] ? 0 : pct < STAGE_ENDS[1] ? 1 : 2;
    card.querySelectorAll('.stage').forEach((el, i) => {
      const from = i ? STAGE_ENDS[i - 1] : 0, fill = Math.max(0, Math.min(1, (pct - from) / (STAGE_ENDS[i] - from)));
      $('i', el).style.width = Math.round(fill * 100) + '%';
      el.classList.toggle('on', at === i);
      el.classList.toggle('done', at > i);
    });
  }
  const stemDone = (name) => card && $(`[data-stem="${name}"]`, card)?.classList.add('d');
  function dropCard() { card = null; $('#spSlot')?.replaceChildren(); }

  // ---- getting the audio -----------------------------------------------------------------------------------
  async function decode(bytes) {
    const ctx = new AudioContext({ sampleRate: RATE });   // resamples whatever it decodes to the model's rate
    try {
      const b = await ctx.decodeAudioData(bytes);
      return { left: b.getChannelData(0), right: b.numberOfChannels > 1 ? b.getChannelData(1) : b.getChannelData(0), seconds: b.duration };
    } finally { ctx.close(); }
  }
  async function readAll(res, label) {
    const total = +res.headers.get('content-length') || 0, reader = res.body.getReader(), parts = [];
    for (let got = 0; ;) {
      const { done, value } = await reader.read();
      if (done) break;
      parts.push(value); got += value.length;
      paint(`${label}${total ? ` ${mb(got)} of ${mb(total)}` : ''}`, total ? 0.05 * got / total : null);
    }
    return new Blob(parts).arrayBuffer();
  }
  async function getAudio(j) {
    paint('Getting the audio', 0.01);
    const res = j.audio ? await api(j.audio, { signal: ctl.signal }) : await api(j.youtube, { method: 'POST', signal: ctl.signal });
    if (!res.ok) {
      const d = await res.json().catch(() => null);
      throw new Error(d?.message ?? `Couldn't get the audio (${res.status}).`);
    }
    if (!j.audio) { j.name = decodeURIComponent(res.headers.get('X-Title') || j.name); j.title = j.name + (j.by ? ` · ${j.by}` : ''); if (card) $('[data-title]', card).textContent = j.title; }
    const bytes = await readAll(res, 'Getting the audio');
    try { return await decode(bytes); } catch { throw new Error('That file isn\'t audio this browser can read. Upload an MP3, WAV or M4A instead.'); }
  }

  // ---- the worker ------------------------------------------------------------------------------------------
  // The page is cross-origin isolated (for several cores), and an isolated page may only start workers whose script
  // carries the same headers. A worker made from a Blob inherits the page's policy, so the script is fetched into one.
  async function startWorker() {
    // The worker is a plain file in public/js, not part of the Vite bundle: the dev server rewrites bundled files with
    // imports a Blob can't resolve (that made the worker fail to start with no message).
    const res = await fetch('/js/splitter.worker.js', { cache: 'no-cache' });
    if (!res.ok) throw new Error(`The splitting engine didn't load (${res.status}).`);
    const code = await res.text();
    return new Worker(URL.createObjectURL(new Blob([code], { type: 'text/javascript' })), { type: 'module' });
  }
  function dropWorker() { worker?.terminate(); worker = null; }

  // A web server usually refuses a request body over 1 MB, and a stem is several MB, so it goes up in pieces.
  async function sendStem(base, name, bytes, signal) {
    for (let at = 0; at < bytes.length; at += PIECE) {
      const piece = bytes.subarray(at, Math.min(at + PIECE, bytes.length));
      const r = await api(`${base}/stems/${name}?at=${at}&total=${bytes.length}`, { method: 'PUT', headers: { 'Content-Type': 'audio/ogg' }, body: piece, signal });
      if (!r.ok) throw new Error((await r.json().catch(() => null))?.message ?? `Saving ${name} failed (${r.status}).`);
    }
    stemDone(name);
  }

  function splitAndUpload(j, audio) {
    return new Promise(async (ok, no) => {
      const { signal } = ctl;
      signal.throwIfAborted();
      try { worker ??= await startWorker(); } catch (e) { return no(e); }
      let upload = Promise.resolve(), analysis = null;
      const stopped = () => { dropWorker(); no(signal.reason); };
      signal.addEventListener('abort', stopped, { once: true });
      worker.onerror = (e) => {
        console.error('Splitting worker failed', { message: e.message, file: e.filename, line: e.lineno, col: e.colno });
        signal.removeEventListener('abort', stopped); dropWorker();
        no(new Error(e.message || 'The splitting worker stopped unexpectedly.'));
      };
      worker.onmessage = ({ data }) => {
        if (data.type === 'progress') paint(data.text, 0.05 + 0.9 * data.pct);
        else if (data.type === 'stem') {
          // one stem at a time, in order, in pieces under 1 MB; the worker carries on compressing the next meanwhile
          upload = upload.then(() => sendStem(j.base, data.name, data.bytes, signal));
          upload.catch(() => {});   // the failure is reported when the song finishes, not as an unhandled error
        } else if (data.type === 'analysis') analysis = data;   // the key, chords and tempo found in the stems
        else if (data.type === 'error') { signal.removeEventListener('abort', stopped); dropWorker(); no(new Error(data.message)); }
        else { signal.removeEventListener('abort', stopped); upload.then(() => ok(analysis), no); }
      };
      const left = audio.left.slice(), right = audio.right.slice();
      worker.postMessage({ left, right, engine: 'wasm', threads }, [left.buffer, right.buffer]);
    });
  }

  // ---- one song, then the next -----------------------------------------------------------------------------
  async function work(j) {
    job = j; ctl = new AbortController(); pct = 0;
    mountCard();
    wire.set('localId', j.id);
    const beat = setInterval(() => api(`${j.base}/heartbeat`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ progress: Math.round(pct * 100) }) }).catch(() => {}), 15000);
    try {
      const audio = await getAudio(j);
      if (audio.left.length > MAX_MINUTES * 60 * RATE) throw new Error(`Songs longer than ${MAX_MINUTES} minutes are too big to split in the browser.`);
      // Looks the lyrics up while the song splits, so they are usually ready first.
      const lyricsAsk = j.lyrics ? lookUpLyrics(guess(j.name, j.by), audio.seconds) : Promise.resolve(null);
      const analysis = await splitAndUpload(j, audio);
      const heard = await saveAnalysis(j, analysis);
      clearInterval(beat);   // no heartbeat may land after the request is complete
      const done = await api(`${j.base}/complete`, { method: 'POST' });
      if (!done.ok) throw new Error((await done.json().catch(() => null))?.message ?? 'Couldn\'t finish the song.');
      paint('Ready. It is on the Tracks screen now.', 1);
      const note = heard + await saveLyrics(j, await lyricsAsk);
      window.toast?.(`${j.title} is ready.${note}`);
      await sleep(2500);
    } catch (e) {
      if (ctl.signal.aborted) { await api(`${j.base}/release`, { method: 'POST' }).catch(() => {}); window.toast?.('Stopped. The song is back in line.'); }
      else {
        const splitting = /session|run|model|wasm/i.test(e.message || '');
        const reason = splitting ? `Splitting failed: ${e.message}` : (e.message || String(e));
        await api(`${j.base}/fail`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ reason }) }).catch(() => {});
        window.toast?.(reason);   // it also shows under "Needs attention", with a Try again button
      }
    } finally {
      clearInterval(beat); dropWorker(); dropCard(); job = null;
      wire.set('localId', null);
    }
  }

  // The key, tempo and chords found in the stems. Saved before the song is marked ready, but never fails the split:
  // without them the song just has no chord display and no detected tempo.
  async function saveAnalysis(j, a) {
    if (!a) return '';
    try {
      const r = await api(`${j.base}/analysis`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ key: a.key, bpm: a.bpm, offset: a.offset, chords: a.chords }) });
      if (!r.ok) return ' The key and chords could not be saved.';
    } catch { return ' The key and chords could not be saved.'; }
    const found = [a.key && `key ${a.key}`, a.bpm && `${a.bpm} BPM`, a.chords.length && `${a.chords.length} chords`].filter(Boolean);
    return found.length ? ` Found ${found.join(', ')}.` : ' No key or chords found.';
  }

  // A bonus: the song is already ready, so a failure here only means no lyrics.
  async function saveLyrics(j, found) {
    if (!j.lyrics) return '';
    if (!found) return ' No lyrics found for it.';
    try {
      const r = await api(j.lyrics, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ lines: found.lines, marks: [] }) });
      if (!r.ok) return ' The lyrics could not be saved.';
    } catch { return ' The lyrics could not be saved.'; }
    return found.timed ? ' Timed lyrics added.' : ' Lyrics added, spread evenly over the song (not timed).';
  }

  function stop() { ctl?.abort(); }

  // Splits one song: the request just added or the one whose button was pressed (null: the oldest in line).
  // Anything else in line waits until someone starts it.
  async function run(id) {
    if (on) { window.toast?.('Already splitting a song. This one waits in line.'); return; }
    on = true;
    try {
      let res;
      try { res = await api('/tracks/splitter/claim', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(id ? { id } : {}) }); }
      catch { window.toast?.('Can\'t reach the server.'); return; }
      if (res.status === 204) { window.toast?.('That song is no longer waiting.'); return; }
      if (!res.ok) { window.toast?.(res.status === 401 || res.status === 419 ? 'Your session ended. Reload the page and sign in.' : `The server said ${res.status}.`); return; }
      const j = await res.json();
      j.base = `/tracks/splitter/${j.id}`; j.name = j.title; j.by = j.artist; j.title = j.title + (j.artist ? ` · ${j.artist}` : '');
      await work(j);
    } finally {
      on = false;
      wire.$refresh();
    }
  }

  return { run, busy: () => !!job };
}
