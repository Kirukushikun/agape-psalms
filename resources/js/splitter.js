// The splitting page (Editors and Admins, on a capable PC): takes the next waiting request, gets its audio,
// splits it with HT-Demucs in a worker, sends the six stems to the server and marks the request ready.
// It carries on to the next request until stopped. Heartbeats keep the claim alive.
import workerUrl from './splitter.worker.js?url';

const $ = (s) => document.querySelector(s);
const xsrf = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
const mb = (n) => (n / 1048576).toFixed(0) + ' MB';
const RATE = 44100, MAX_MINUTES = 10;
const api = (path, o = {}) => fetch(path, { credentials: 'same-origin', ...o, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), ...(o.headers || {}) } });

export async function initSplitter() {
  let gpu = false;
  try { gpu = !!(navigator.gpu && await navigator.gpu.requestAdapter()); } catch { /* none */ }
  const isolated = self.crossOriginIsolated, cores = navigator.hardwareConcurrency || 4, threads = isolated ? Math.min(cores, 8) : 1;
  $('#spGpu').textContent = gpu ? 'Graphics card ready' : 'No graphics card access';
  $('#spGpu').classList.toggle('off', !gpu);
  $('#spCores').textContent = isolated ? `${cores} processor cores` : '1 processor core usable';
  if (!window.isSecureContext) $('#spWarn').hidden = false;

  const KEY = 'agape-splitter-engine';
  let engine = gpu && localStorage.getItem(KEY) !== 'wasm' ? 'webgpu' : 'wasm';
  const engBtns = [...document.querySelectorAll('[data-engine]')];
  const showEngine = () => engBtns.forEach((b) => b.setAttribute('aria-pressed', b.dataset.engine === engine));
  engBtns.forEach((b) => { b.disabled = b.dataset.engine === 'webgpu' && !gpu; b.onclick = () => { engine = b.dataset.engine; localStorage.setItem(KEY, engine); showEngine(); }; });
  showEngine();

  let on = false, ctl = null, worker = null, job = null, pct = 0;
  const show = (title, text, p) => {
    $('#spTitle').textContent = title; $('#spText').textContent = text;
    if (p != null) { pct = p; $('#spBar').style.width = Math.round(p * 100) + '%'; }
  };
  const idle = (text) => show(on ? 'Waiting for songs' : 'Stopped', text, 0);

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
      show(job.title, `${label}${total ? ` ${mb(got)} of ${mb(total)}` : ''}`, total ? 0.05 * got / total : null);
    }
    return new Blob(parts).arrayBuffer();
  }
  async function getAudio(j) {
    show(j.title, 'Getting the audio', 0.01);
    const res = j.audio ? await api(j.audio, { signal: ctl.signal }) : await api(j.youtube, { method: 'POST', signal: ctl.signal });
    if (!res.ok) {
      const d = await res.json().catch(() => null);
      throw new Error(d?.message ?? `Couldn't get the audio (${res.status}).`);
    }
    if (!j.audio) { j.title = decodeURIComponent(res.headers.get('X-Title') || j.title); }
    const bytes = await readAll(res, 'Getting the audio');
    try { return await decode(bytes); } catch { throw new Error('That file isn\'t audio this browser can read. Upload an MP3, WAV or M4A instead.'); }
  }

  // The page is cross-origin isolated (for several cores), and an isolated page may only start workers whose script
  // carries the same headers. A worker made from a Blob inherits the page's policy, so the script is fetched into one.
  async function startWorker() {
    const code = await (await fetch(workerUrl)).text();
    return new Worker(URL.createObjectURL(new Blob([code], { type: 'text/javascript' })), { type: 'module' });
  }
  function dropWorker() { worker?.terminate(); worker = null; }

  function splitAndUpload(j, audio) {
    return new Promise(async (ok, no) => {
      const { signal } = ctl;
      signal.throwIfAborted();
      try { worker ??= await startWorker(); } catch (e) { return no(e); }
      const sent = [];
      const stop = () => { dropWorker(); no(signal.reason); };
      signal.addEventListener('abort', stop, { once: true });
      worker.onerror = (e) => { signal.removeEventListener('abort', stop); dropWorker(); no(new Error(e.message || 'The splitting worker stopped unexpectedly.')); };
      worker.onmessage = ({ data }) => {
        if (data.type === 'progress') show(j.title, data.text, 0.05 + 0.9 * data.pct);
        else if (data.type === 'stem') {
          // one at a time, in order; the worker carries on compressing the next meanwhile
          sent.push(api(`${j.base}/stems/${data.name}`, { method: 'PUT', headers: { 'Content-Type': 'audio/ogg' }, body: data.bytes, signal })
            .then((r) => { if (!r.ok) throw new Error(`Saving ${data.name} failed (${r.status}).`); }));
        } else if (data.type === 'error') { signal.removeEventListener('abort', stop); dropWorker(); no(new Error(data.message)); }
        else { signal.removeEventListener('abort', stop); Promise.all(sent).then(ok, no); }
      };
      const left = audio.left.slice(), right = audio.right.slice();
      worker.postMessage({ left, right, engine, threads }, [left.buffer, right.buffer]);
    });
  }

  async function work(j) {
    job = j; ctl = new AbortController();
    const beat = setInterval(() => api(`${j.base}/heartbeat`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ progress: Math.round(pct * 100) }) }).catch(() => {}), 15000);
    try {
      const audio = await getAudio(j);
      if (audio.left.length > MAX_MINUTES * 60 * RATE) throw new Error(`Songs longer than ${MAX_MINUTES} minutes are too big to split in the browser.`);
      await splitAndUpload(j, audio);
      clearInterval(beat);   // no heartbeat may land after the request is complete
      const done = await api(`${j.base}/complete`, { method: 'POST' });
      if (!done.ok) throw new Error((await done.json().catch(() => null))?.message ?? 'Couldn\'t finish the song.');
      show(j.title, 'Ready. It is on the Tracks screen now.', 1);
      addDone(j.title);
    } catch (e) {
      if (ctl.signal.aborted) { await api(`${j.base}/release`, { method: 'POST' }).catch(() => {}); show(j.title, 'Stopped. The song is back in line.', 0); return; }
      const splitting = /session|run|webgpu|model|wasm/i.test(e.message || '');
      const reason = splitting ? `Splitting failed: ${e.message}` + (engine === 'webgpu' ? ' Try running on the processor.' : '') : (e.message || String(e));
      await api(`${j.base}/fail`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ reason }) }).catch(() => {});
      show(j.title, reason, 0); $('#spErr').textContent = reason;
    } finally { clearInterval(beat); job = null; }
  }
  function addDone(title) { const li = document.createElement('li'); li.textContent = title; $('#spDone').prepend(li); $('#spDoneWrap').hidden = false; }

  async function loop() {
    while (on) {
      let res;
      try { res = await api('/tracks/splitter/claim', { method: 'POST' }); } catch { idle('Can\'t reach the server. Trying again.'); await sleep(10000); continue; }
      if (res.status === 204) { idle('Nothing in line. This page checks every 20 seconds, so leave it open.'); await sleep(20000); continue; }
      if (!res.ok) { idle(res.status === 401 || res.status === 419 ? 'Your session ended. Reload the page and sign in.' : `The server said ${res.status}.`); on = false; button(); break; }
      const j = await res.json();
      j.base = `/tracks/splitter/${j.id}`; j.title = j.title + (j.artist ? ` · ${j.artist}` : '');
      $('#spErr').textContent = '';
      await work(j);
    }
  }
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  function button() { $('#spGo').textContent = on ? 'Stop' : 'Start splitting'; $('#spGo').classList.toggle('acc', !on); }
  $('#spGo').onclick = () => {
    on = !on; button();
    if (on) { idle('Looking for a song…'); loop(); }
    else { ctl?.abort(); dropWorker(); idle('Stopped.'); }
  };
  addEventListener('beforeunload', (e) => { if (job) { e.preventDefault(); e.returnValue = ''; } });
  idle('Press Start. This page splits whatever is waiting, one song at a time.');
}
