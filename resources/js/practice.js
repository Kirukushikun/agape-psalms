// Practice screen: the player (six stems mixed in Web Audio, key and speed through SoundTouch), the seek line by
// section, section looping, the practice lyrics that follow the recording
// and their editor (chords, and tap-along line timing). The page hands over its data as `cfg` (PracticeController).
//
// Audio graph:  each stem: AudioBufferSource -> stem gain -> master -> SoundTouchNode -> speakers
// Speed is source.playbackRate AND the SoundTouch node's playbackRate (the node cancels the pitch change);
// key is the node's pitchSemitones. If the worklet cannot load, speed still works (pitch follows) and the key is locked.
import * as ChordEditor from './chord-editor';
import { makeLyricsEditor } from './lyrics-editor';
import { parsePaste } from './paste-chords';
import { parse } from './chordpro';
import { decodeStem } from './ogg-opus';
import { SoundTouchNode } from '@soundtouchjs/audio-worklet';
import processorUrl from '@soundtouchjs/audio-worklet/processor?url';

const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const svg = (id) => `<svg class="i"><use href="#${id}"/></svg>`;
const fill = (r) => r.style.setProperty('--p', ((r.value - r.min) / (r.max - r.min)) * 100 + '%');
const mmss = (t) => Math.floor(t / 60) + ':' + String(Math.floor(t % 60)).padStart(2, '0');
const toast = (m) => window.toast(m);

const TY = { intro: 'i', verse: 'v', pre: 'p', chorus: 'c', bridge: 'b', solo: 's', tag: 't', outro: 'o' };
const COL = { x: '#C9F36A', i: '#8A8A95', o: '#8A8A95', v: '#C9F36A', p: '#FFC46B', c: '#7CC4FF', b: '#B49CFF', s: '#FF9CC8', t: '#6BF0C8' };
const HEAD = { x: 'Song', i: 'Intro', o: 'Outro', c: 'Chorus', b: 'Bridge', s: 'Solo', p: 'Pre-chorus', t: 'Tag' };
const SHORT = { x: 'All', i: 'In', o: 'Out', c: 'C', b: 'B', s: 'So', p: 'PC', t: 'T' };

// Key names the way a band writes them: Bb not A#, but F# not Gb.
const MAJ = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'F#', 'G', 'Ab', 'A', 'Bb', 'B'];
const MIN = ['C', 'C#', 'D', 'Eb', 'E', 'F', 'F#', 'G', 'G#', 'A', 'Bb', 'B'];
const PC = { C: 0, 'C#': 1, Db: 1, D: 2, 'D#': 3, Eb: 3, E: 4, F: 5, 'F#': 6, Gb: 6, G: 7, 'G#': 8, Ab: 8, A: 9, 'A#': 10, Bb: 10, B: 11 };
// A chord symbol moved by n semitones: "Em" to "Gm" at +3, and any bass note ("D/F#") moves with it.
function shiftChord(chord, n) {
  if (!n) return chord;
  return chord.replace(/[A-G][#b]?/g, (note) => MAJ[(((PC[note] + n) % 12) + 12) % 12]);
}
function shiftKey(key, n) {
  const m = /^([A-G][#b]?)(.*)$/.exec(key || '');
  if (!m || PC[m[1]] === undefined) return key || '';
  const minor = /^m(?!aj)/.test(m[2]);
  return (minor ? MIN : MAJ)[(((PC[m[1]] + n) % 12) + 12) % 12] + m[2];
}

export function initPractice(cfg) {
  // ---- state ---------------------------------------------------------------------------------------------
  const BPM = cfg.bpm || 0;
  const OFF = cfg.beatOffset || 0;            // where the first beat falls in the recording, from the splitter
  const CHORDS = cfg.chords || [];            // [{s, e, c}]: what the band plays when, found in the stems
  let D = 0;                                  // the recording's length, from the decoded stems
  let pPos = 0, pPlaying = false, pSpeed = 100, pLoop = 0, semis = 0;
  const PSEC = [];                             // [code, short label, seconds] per section, rebuilt from the lyrics
  const PMK = [], PLINE = [];                  // lyric markers (a section each) and lines with start times
  let ready = false;

  // ---- the audio engine ------------------------------------------------------------------------------
  const E = { ctx: null, st: null, master: null, stems: [], srcs: [], t0: 0, p0: 0 };
  const vols = cfg.stems.map(() => 80), muted = cfg.stems.map(() => false), solo = cfg.stems.map(() => false);
  const gainFor = (i) => { const anySolo = solo.some(Boolean); return muted[i] || (anySolo && !solo[i]) ? 0 : vols[i] / 100; };
  const applyGains = () => E.stems.forEach((s, i) => { s.gain.gain.setTargetAtTime(gainFor(i), E.ctx.currentTime, 0.015); });

  async function load() {
    const AC = window.AudioContext || window.webkitAudioContext;
    E.ctx = new AC();
    E.master = E.ctx.createGain();
    try {
      await SoundTouchNode.register(E.ctx, processorUrl);
      E.st = new SoundTouchNode({ context: E.ctx });
      E.master.connect(E.st).connect(E.ctx.destination);
    } catch (e) {
      console.warn('SoundTouch unavailable, key change is off', e);
      E.master.connect(E.ctx.destination);
    }
    let n = 0;
    // decoded one after another, not all at once: a phone holds six stems in memory, so peak use stays lower
    for (const [i, s] of cfg.stems.entries()) {
      const res = await fetch(s.url, { credentials: 'same-origin' });
      if (!res.ok) throw new Error(`${s.name} did not load (${res.status})`);
      const buf = await decodeStem(E.ctx, await res.arrayBuffer());
      const gain = E.ctx.createGain();
      gain.gain.value = gainFor(i);
      gain.connect(E.master);
      E.stems.push({ buf, gain });
      $('#pLoadN').textContent = `${++n} of ${cfg.stems.length}`;
    }
    D = Math.max(...E.stems.map((s) => s.buf.duration));
  }

  const speed = () => pSpeed / 100;
  const loopRange = () => { const a = secStart(pLoop); return [a, a + PSEC[pLoop][2]]; };
  const loopOn = () => $('#pLoopBtn').classList.contains('on') && !pEdOpen();

  function stopSources() {
    E.srcs.forEach((s) => { s.onended = null; try { s.stop(); } catch (e) { /* already stopped */ } s.disconnect(); });
    E.srcs = [];
  }
  function startSources(from) {
    stopSources();
    const [ls, le] = loopRange(), looping = loopOn() && from < le;
    const when = E.ctx.currentTime + 0.03;
    E.stems.forEach((s) => {
      const src = E.ctx.createBufferSource();
      src.buffer = s.buf;
      src.playbackRate.value = speed();
      if (looping) { src.loop = true; src.loopStart = ls; src.loopEnd = Math.min(le, s.buf.duration); }
      src.connect(s.gain);
      src.start(when, Math.min(from, s.buf.duration - 0.01));
      E.srcs.push(src);
    });
    E.srcs[0].onended = () => { if (pPlaying) { pPos = D; setPlay(false); pPos = D; seekUpdate(); playIcon(false); } };
    E.t0 = when; E.p0 = from;
    applySoundTouch();
  }
  function applySoundTouch() {
    if (!E.st) return;
    E.st.playbackRate.value = speed();
    E.st.pitchSemitones.value = semis;
  }
  // where the song is now: from the audio clock, with the loop wrapped the way the sources wrap it
  function position() {
    if (!pPlaying) return pPos;
    let p = E.p0 + Math.max(0, E.ctx.currentTime - E.t0) * speed();
    if (loopOn()) { const [ls, le] = loopRange(); if (E.p0 < le && p >= le) p = ls + ((p - ls) % (le - ls)); }
    return Math.min(D, p);
  }
  function rebase() { if (pPlaying) { pPos = position(); startSources(pPos); } }

  // ---- sections, seek line ---------------------------------------------------------------------------------
  const secStart = (k) => PSEC.slice(0, k).reduce((a, x) => a + x[2], 0);
  const secAt = (t) => { let st = 0; for (let k = 0; k < PSEC.length; k++) { if (t < st + PSEC[k][2] || k === PSEC.length - 1) return k; st += PSEC[k][2]; } return 0; };
  const secName = (k) => PMK[k].name;

  function seekDraw() {
    $('#seek').innerHTML = PSEC.map(([t, l, d], k) => `<button class="sgm" data-k="${k}" style="flex:${d};--c:${COL[t]}" aria-label="Loop ${PMK[k].name}"><i></i><span>${l}</span></button>`).join('')
      + `<i class="knob" role="slider" aria-label="Position" aria-valuemin="0" aria-valuemax="${Math.round(D)}"></i>`;
    seekUpdate();
  }
  let timesShown = '';   // the time row as last drawn
  function seekUpdate() {
    // runs every frame while playing: read the layout first, then write, so the browser never lays out twice;
    // the knob moves by translate (compositor only), with no easing while playing so it never trails the music
    const segs = $$('#seek .sgm'), k = secAt(pPos), sg = segs[k], x = sg.offsetLeft + (pPos - secStart(k)) / PSEC[k][2] * sg.offsetWidth;
    let st = 0;
    segs.forEach((b, n) => { const d = PSEC[n][2]; b.style.setProperty('--p', Math.max(0, Math.min(100, (pPos - st) / d * 100)) + '%'); b.classList.toggle('on', n === pLoop); st += d; });
    const kn = $('#seek .knob');
    kn.parentElement.classList.toggle('running', pPlaying);   // not 'play': that is the play button's class
    kn.style.translate = x.toFixed(1) + 'px 0';
    kn.setAttribute('aria-valuenow', Math.round(pPos));
    lyrUpdate();
    const looping = $('#pLoopBtn').classList.contains('on');
    const times = `<span>${mmss(pPos)}</span><span>${looping ? svg('loop') + 'Looping ' : ''}${secName(looping ? pLoop : k).toLowerCase()}</span><span>${mmss(D)}</span>`;
    if (times !== timesShown) $('.pbar .times').innerHTML = timesShown = times;
  }
  function seekTime(x) {
    const segs = $$('#seek .sgm');
    for (let n = 0; n < segs.length; n++) {
      const r = segs[n].getBoundingClientRect(), nx = segs[n + 1]?.getBoundingClientRect().left ?? Infinity;
      if (x < (r.right + nx) / 2 || n === segs.length - 1) return secStart(n) + Math.max(0, Math.min(1, (x - r.left) / r.width)) * PSEC[n][2];
    }
  }
  function seekTo(t, loopHere = true) {
    pPos = Math.max(0, Math.min(D, t));
    if (loopHere) pLoop = secAt(pPos);        // the loop is the section you are in, so a seek never lands outside it
    if (pPlaying) startSources(pPos);
    seekUpdate(); pepUI(); playIcon();
  }
  const sk = $('#seek');
  let drag = false;
  sk.addEventListener('pointerdown', (e) => { if (!e.target.classList.contains('knob')) return; drag = true; e.preventDefault(); sk.setPointerCapture(e.pointerId); sk.classList.add('drag'); });
  sk.addEventListener('pointermove', (e) => { if (!drag) return; pPos = Math.max(0, Math.min(D, seekTime(e.clientX))); seekUpdate(); });
  const up = () => { if (!drag) return; drag = false; sk.classList.remove('drag'); sk.dataset.dragged = '1'; setTimeout(() => { sk.dataset.dragged = ''; }, 0); seekTo(pPos); };
  sk.addEventListener('pointerup', up); sk.addEventListener('pointercancel', up);
  sk.addEventListener('click', (e) => { if (sk.dataset.dragged) return; const b = e.target.closest('.sgm'); if (!b) return; seekTo(secStart(+b.dataset.k)); });

  // ---- count-in: a bar of clicks at the song's tempo (and the chosen speed) before it starts -------------
  const BEATS = parseInt(cfg.time, 10) || 4;
  let countTimer = 0;
  const countOn = () => $('#pCount').classList.contains('on');
  function click(at, accent) {
    const o = E.ctx.createOscillator(), g = E.ctx.createGain();
    o.frequency.value = accent ? 1500 : 1000;
    g.gain.setValueAtTime(0.0001, at); g.gain.exponentialRampToValueAtTime(0.3, at + 0.002); g.gain.exponentialRampToValueAtTime(0.001, at + 0.05);
    o.connect(g).connect(E.ctx.destination); o.start(at); o.stop(at + 0.06);
  }
  function countIn(then) {
    const spb = 60 / (BPM * pSpeed / 100), t0 = E.ctx.currentTime + 0.08;
    for (let b = 0; b < BEATS; b++) click(t0 + b * spb, b === 0);
    countTimer = setTimeout(() => { countTimer = 0; then(); }, (0.08 + BEATS * spb) * 1000);
  }
  $('#pCount').onclick = (e) => {
    if (!BPM) return toast('This track has no tempo yet, so there is nothing to count in.');
    const on = e.currentTarget.classList.toggle('on');
    e.currentTarget.setAttribute('aria-pressed', on);
    try { localStorage.setItem('count-in', on ? '1' : '0'); } catch (_) {}
    toast(on ? `Count-in on: ${BEATS} clicks before it starts` : 'Count-in off');
  };
  try { if (BPM && localStorage.getItem('count-in') === '1') { $('#pCount').classList.add('on'); $('#pCount').setAttribute('aria-pressed', 'true'); } } catch (_) {}

  // ---- transport ---------------------------------------------------------------------------------------
  // the play button shows Replay once the song has run to its end
  const atEnd = () => D > 0 && pPos >= D - 0.3;
  function playIcon(on = pPlaying || !!countTimer) {
    const id = on ? 'pause' : atEnd() ? 'replay' : 'play';
    $('#pPlay use').setAttribute('href', '#' + id);
    $('#pPlay').setAttribute('aria-label', on ? 'Pause' : atEnd() ? 'Replay' : 'Play');
    $('#pepPlay use').setAttribute('href', '#' + id);
  }
  function setPlay(on) {
    if (on && !ready) return;
    clearTimeout(countTimer); countTimer = 0;
    if (on && !pPlaying && atEnd()) { pPos = 0; pLoop = secAt(0); seekUpdate(); }
    if (on) {
      E.ctx.resume();
      if (countOn() && BPM && !pEdOpen()) {
        countIn(() => { pPlaying = true; startSources(pPos); pepUI(); });   // not playing yet: the button already shows pause so a tap cancels
      } else { pPlaying = true; startSources(pPos); }
    } else {
      if (pPlaying) pPos = position();
      pPlaying = false; stopSources();
    }
    playIcon(on);
    pepUI();
  }
  $('#pPlay').onclick = () => setPlay(!pPlaying && !countTimer);
  $('#pLoopBtn').onclick = (e) => { e.currentTarget.classList.toggle('on'); rebase(); seekUpdate(); };
  $('#pPrev').onclick = () => seekTo(pPos - 15);
  $('#pNext').onclick = () => seekTo(pPos + 15);
  $$('[data-spd]').forEach((b) => b.onclick = () => {
    pPos = position(); pSpeed = Math.max(50, Math.min(150, pSpeed + +b.dataset.spd)); $('#pSpd').textContent = pSpeed + '%';
    rebase();
  });
  $('#kDown').onclick = () => keyStep(-1);
  $('#kUp').onclick = () => keyStep(1);
  function keyStep(n) {
    if (!E.st) return toast("Key change isn't available on this browser");
    semis = Math.max(-6, Math.min(6, semis + n));
    $('#pKey').textContent = shiftKey(cfg.key, semis);
    applySoundTouch();
    if (ready) { lyrBuild(); lyrUpdate(true); }   // the chords in the lyrics move with the key
  }

  function frame() {
    if (pPlaying) { pPos = position(); seekUpdate(); pepUI(); }
    requestAnimationFrame(frame);
  }

  // ---- practice lyrics: the timeline; the current line follows playback ---------------------------------------
  // pieces are grouped into words (as App\Services\Chords::words), so a line never wraps inside a word
  const words = (segs) => {
    const out = []; let w = [];
    segs.forEach(([c, t]) => t.split(/(?<= )(?=[^ ])/).forEach((p, k) => { w.push([k === 0 ? c : '', p]); if (p.endsWith(' ')) { out.push(w); w = []; } }));
    if (w.length) out.push(w);
    return out;
  };
  const sgs = (l) => words(parse(l)).map((w) => `<span class="wd">${w.map(([c, t]) => `<span class="sg"><span class="ch">${c ? shiftChord(c, semis) : '&nbsp;'}</span><span>${t || '&nbsp;'}</span></span>`).join('')}</span>`).join('');
  let LYR = [], lyrCur = -1;
  // a line with no time (just added or copied) is left out until it is timed; a section with no timed line has no length
  const firstTimed = (k) => { const end = k < PMK.length - 1 ? PMK[k + 1].at : PLINE.length; for (let n = PMK[k].at; n < end; n++) if (PLINE[n].t != null) return n; return -1; };
  const pmStart = (k) => { const m = PMK[k], end = k < PMK.length - 1 ? PMK[k + 1].at : PLINE.length; if (m.at >= end) return m.t ?? 0; const n = firstTimed(k); return n < 0 ? null : PLINE[n].t; };
  function psecFromLyrics() {
    PSEC.length = 0;
    const st = PMK.map((m, k) => (k === 0 ? 0 : pmStart(k)));
    for (let k = st.length - 1; k >= 0; k--) if (st[k] == null) st[k] = k < st.length - 1 ? st[k + 1] : D;
    PMK.forEach((m, k) => { const len = (k < PMK.length - 1 ? st[k + 1] : D) - st[k]; PSEC.push([m.ty, m.short, pmStart(k) == null && k > 0 ? 0.001 : Math.max(0.5, len)]); });
  }
  function lyrBuild() {
    LYR = [];
    PMK.forEach((m, k) => {
      const end = k < PMK.length - 1 ? PMK[k + 1].at : PLINE.length;
      if (m.at === end) LYR.push({ t0: pmStart(k), k, head: m.name, text: null });
      else { const f = firstTimed(k); for (let n = m.at; n < end; n++) if (PLINE[n].t != null) LYR.push({ t0: PLINE[n].t, k, head: n === f ? m.name : null, text: PLINE[n].text }); }
    });
    $('#lyrs').innerHTML = LYR.map((L, n) => (L.head ? `<div class="lyh">${L.head}</div>` : '') + (L.text ? `<div class="ll" data-n="${n}">${sgs(L.text)}</div>` : `<div class="ll inst" data-n="${n}">Instrumental</div>`)).join('');
    lyrCur = -1;
  }
  function lyrUpdate(force) {
    if (!LYR.length) return;
    let n = 0; for (let i = 0; i < LYR.length; i++) if (LYR[i].t0 <= pPos + 0.05) n = i;
    if (n === lyrCur && !force) return;
    lyrCur = n;
    $$('#lyrs .ll').forEach((el) => { const i = +el.dataset.n; el.classList.toggle('cur', i === n); el.classList.toggle('past', i < n); });
    const box = $('#lyrs'), el = $(`#lyrs .ll[data-n="${n}"]`);
    box.scrollTo({ top: el.offsetTop + el.offsetHeight / 2 - box.clientHeight * 0.32, behavior: force ? 'auto' : 'smooth' });
  }
  $('#lyrs').addEventListener('click', (e) => { const el = e.target.closest('.ll'); if (!el) return; seekTo(LYR[+el.dataset.n].t0, false); });

  // Verse numbering and names come from the marker types, the same way the chart numbers them.
  function nameMarkers() {
    let v = 0;
    PMK.forEach((m) => {
      if (m.ty === 'v') { v++; m.name = 'Verse ' + v; m.short = 'V' + v; } else { m.name = HEAD[m.ty]; m.short = SHORT[m.ty]; }
      m.c = COL[m.ty];
    });
  }
  // Times the author never set are spread over the recording, so the lyrics and the seek line work from day one.
  function spread() {
    if (PLINE.some((l) => l.t != null)) { PMK.forEach((m) => { if (m.t == null) m.t = 0; }); return; }   // some lines may be untimed on purpose
    const w = []; PMK.forEach((m, k) => { const end = k < PMK.length - 1 ? PMK[k + 1].at : PLINE.length; w.push(...Array(Math.max(0, end - m.at)).fill(1)); if (m.at === end) w.push(2); });
    const tot = w.reduce((a, b) => a + b, 0), lead = Math.min(8, D * 0.04), span = D - lead * 1.5;
    let acc = 0, li = 0;
    PMK.forEach((m, k) => {
      const end = k < PMK.length - 1 ? PMK[k + 1].at : PLINE.length;
      if (m.at === end) { m.t = lead + acc / tot * span; acc += 2; }
      for (let n = m.at; n < end; n++) { PLINE[n].t = Math.round((lead + acc / tot * span) * 10) / 10; acc += 1; li++; }
    });
  }
  // Puts the chords the splitter heard over the words, the way ICVault does. The lyrics are timed by line, not word, so
  // each word's time is a guess spread evenly over how long the line is likely sung for; the chords can be a little
  // off, and the lyric editor fixes them. Only for lyrics that have no chords yet, and only on screen: they are kept
  // when someone saves the practice lyrics.
  const HAS_CHORDS = /\[[A-G][#b]?[^\]]*\]/;
  function placeChords() {
    if (!CHORDS.length || PLINE.some((l) => HAS_CHORDS.test(l.text))) return;
    PLINE.forEach((l, n) => {
      const words = l.text.match(/\S+\s*/g) || [];
      if (!words.length) return;
      if (l.t == null) return;
      const nx = PLINE.slice(n + 1).find((x) => x.t != null);
      const s = l.t, e = nx ? Math.max(nx.t, s + 0.5) : Math.max(D, s + 5);
      const chars = words.reduce((a, w) => a + w.length, 0) || 1, sungEnd = Math.min(e, s + Math.max(1.2, chars * 0.075));
      const startOf = [];
      for (let k = 0, c = 0; k < words.length; c += words[k].length, k++) startOf.push(s + (sungEnd - s) * c / chars);
      const marks = [];   // [word index, chord]
      for (const g of CHORDS.filter((x) => x.e > s + 0.05 && x.s < e - 0.05)) {
        const at = Math.max(g.s, s);
        let w = 0;
        while (w + 1 < words.length && startOf[w + 1] <= at + 0.15) w++;
        const trailing = at >= sungEnd && marks.length;                 // after the last word: it rings out at the end of the line
        const mark = [trailing ? words.length : w, g.c];
        if (marks.length && marks[marks.length - 1][0] === mark[0] && !trailing) marks[marks.length - 1] = mark; else marks.push(mark);
      }
      const at = new Map(marks);
      l.text = words.map((w, k) => (at.has(k) ? `[${at.get(k)}]` : '') + w).join('') + (at.has(words.length) ? `[${at.get(words.length)}]` : '');
    });
  }
  function buildFromCfg() {
    PMK.length = 0; PLINE.length = 0;
    cfg.marks.forEach((m) => PMK.push({ ty: TY[m.type], at: m.at, t: m.t }));
    cfg.lines.forEach((l) => PLINE.push({ text: l.text, t: l.t }));
    if (!PMK.length) PMK.push({ ty: 'x', at: 0, t: 0 });   // a song with no chart yet: one section, the whole recording
    nameMarkers(); if (!cfg.saved) spread(); else PMK.forEach((m) => { if (m.t == null && m.at >= PLINE.length) m.t = 0; }); placeChords(); psecFromLyrics();
  }

  // ---- the lyric editor: the same chord editor as the chart, plus tap-along timing ---------------------------
  const pEdOpen = () => $('#pEdit').classList.contains('open');
  const pEd = ChordEditor.makeEditor($('#pEdit'), {
    timing: true, sections: true, now: () => pPos,
    onSave: (lines, MK, TM) => {
      PLINE.length = 0; lines.forEach((x, i) => PLINE.push({ text: x, t: TM[i] }));
      // sections can be added, moved and removed here, so the list is rebuilt from the editor's
      PMK.length = 0; MK.forEach((m) => PMK.push({ ty: TY[m.type] ?? 'v', at: m.at, t: m.t ?? null }));
      if (!PMK.length) PMK.push({ ty: 'v', at: 0, t: 0 });
      nameMarkers();
      psecFromLyrics(); seekDraw(); lyrBuild(); lyrUpdate(true);
      persist();
    },
  });
  function persist() {
    if (!cfg.save) return;
    const body = { lines: PLINE.map((l) => ({ text: l.text, t: l.t })), marks: PMK.map((m) => ({ type: Object.keys(TY).find((k) => TY[k] === m.ty) ?? 'verse', at: m.at, t: m.t })) };
    fetch(cfg.save, { method: 'PUT', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: JSON.stringify(body) })
      .then((r) => { if (!r.ok) throw new Error(r.status); toast('Practice lyrics saved'); })
      .catch(() => toast("Couldn't save the practice lyrics. Try again."));
  }
  // the Lyrics tab: edit the words, the chords follow them and every line keeps its time
  const pLy = makeLyricsEditor($('#pEdit'));
  let pTab = 'chords';
  const lySet = (on, pane = 'lyrics') => {
    pTab = on ? pane : 'chords';
    $('#pEdit').classList.toggle('ly', on); $('#pEdit').classList.toggle('mode-timing', false);
    $('#pEdit .edList').hidden = on; $('#pEdit .lxList').hidden = !on || pane !== 'lyrics'; $('#pPaste').hidden = !on || pane !== 'paste';
    $('#pEdit .edScroll').scrollTo({ top: 0 });
  };
  const lyBack = () => {                       // words changed in the Lyrics tab go back into the chord editor and are saved
    if (!pLy.isDirty()) return;
    const o = pLy.lines(); pLy.clean();
    pEd.load(o.lines, o.marks, o.times); pEd.save();
  };
  $('#pEdMode').addEventListener('click', (e) => {
    const b = e.target.closest('[data-mode]'); if (!b) return;
    $$('#pEdMode button').forEach((x) => x.classList.toggle('on', x === b));
    if (b.dataset.mode === 'lyrics') {
      if (pTab !== 'lyrics') pLy.load(pEd.EL.map(ChordEditor.fromEL), pEd.MK, pEd.TM);
      lySet(true); return;
    }
    if (b.dataset.mode === 'paste') {
      if (pTab === 'lyrics') lyBack();
      lySet(true, 'paste'); return;
    }
    if (pTab === 'lyrics') lyBack();
    if (pTab !== 'chords') lySet(false);
    pEd.setMode(b.dataset.mode);
    if (b.dataset.mode === 'timing') { pEd.playing(pPos); const el = $('#pEdit .etm.now'); el && el.scrollIntoView({ block: 'center' }); }
    pepUI();
  });
  function lyEdOpen() {
    $('#pEdit').classList.add('open');
    if (pTab !== 'chords') { pLy.clean(); lySet(false); }
    $$('#pEdMode button').forEach((x, i) => x.classList.toggle('on', i === 0)); pEd.mode = 'chords'; $('#pEdit').classList.remove('mode-timing');
    pEd.load(PLINE.map((x) => x.text), PMK.map((m) => ({ type: Object.keys(TY).find((k) => TY[k] === m.ty) ?? 'verse', at: m.at, t: m.t })), PLINE.map((x) => x.t));
    const k = LYR[lyrCur]?.k ?? 0, mk = $(`#pEdit .emk[data-m="${k}"]`);
    if (mk) $('#pEdit .edScroll').scrollTop = mk.offsetTop - 200;
    if (pPlaying) startSources(pPos);            // no section loop while editing
    pepUI();
  }
  function pepUI() {
    if (!pEdOpen()) return;
    const sk2 = $('#pepSeek'); sk2.max = D; sk2.value = pPos; fill(sk2);
    $('#pepT').textContent = Math.floor(pPos / 60) + ':' + (pPos % 60).toFixed(1).padStart(4, '0');
    $('#pepD').textContent = mmss(D);
    playIcon();
    pEd.playing(pPos);
  }
  $('#pepPlay').onclick = () => setPlay(!pPlaying);
  $('#pepSeek').addEventListener('input', (e) => seekTo(+e.target.value, false));
  const lyEdit = $('#lyEdit'); if (lyEdit) lyEdit.onclick = lyEdOpen;
  const closeEd = () => { $('#pEdit').classList.remove('open'); if (pPlaying) startSources(pPos); };
  $('#pEdCancel').onclick = closeEd;
  $('#pEdDone').onclick = () => { if (pTab === 'lyrics') lyBack(); else if (pEd.isDirty()) pEd.save(); closeEd(); };
  // Paste: a whole song replaces the practice lyrics; every line starts with no time
  $('#pPasteGo').addEventListener('click', () => {
    const { lines, marks } = parsePaste($('#pPasteText').value);
    if (!lines.length) { toast('Nothing to paste yet.'); return; }
    pEd.load(lines, marks.map((m) => ({ type: m.type, at: m.at, t: null })), lines.map(() => null));
    pEd.save();
    $('#pPasteText').value = '';
    $$('#pEdMode button').forEach((x) => x.classList.toggle('on', x.dataset.mode === 'timing'));
    lySet(false); pEd.setMode('timing');
    toast(`Pasted ${lines.length} lines. Set their times in Timing.`);
    pepUI();
  });

  // ---- the mixer ----------------------------------------------------------------------------------------------
  $('#mixer').innerHTML = cfg.stems.map((s, i) => `<div class="stem" style="--c:${s.color}"><span class="ic">${svg(s.icon)}</span><span class="nm">${s.name}</span><input class="rng" data-i="${i}" type="range" min="0" max="100" value="${vols[i]}" style="--c:${s.color}" aria-label="${s.name} volume"><button class="ms m" data-i="${i}" aria-label="Mute ${s.name}">M</button><button class="ms s" data-i="${i}" aria-label="Solo ${s.name}">S</button></div>`).join('');
  const mixPaint = () => $$('#mixer .stem').forEach((r, i) => r.classList.toggle('off', gainFor(i) === 0));
  $('#mixer').addEventListener('input', (e) => { const r = e.target.closest('.rng'); if (!r) return; vols[+r.dataset.i] = +r.value; fill(r); if (ready) applyGains(); mixPaint(); });
  $('#mixer').addEventListener('click', (e) => {
    const b = e.target.closest('.ms'); if (!b) return;
    const i = +b.dataset.i, on = b.classList.toggle('on');
    if (b.classList.contains('s')) {          // one solo at a time: turning one on turns the others off
      solo.fill(false); $$('#mixer .ms.s').forEach((x) => x.classList.toggle('on', false));
      solo[i] = on; b.classList.toggle('on', on);
    } else muted[i] = on;
    if (ready) applyGains(); mixPaint();
  });
  $$('#mixer .rng').forEach(fill);
  $('#pReset').onclick = () => {
    vols.fill(80); muted.fill(false); solo.fill(false);
    $$('#mixer .rng').forEach((r) => { r.value = 80; fill(r); }); $$('#mixer .ms').forEach((b) => b.classList.remove('on'));
    semis = 0; $('#pKey').textContent = cfg.key; pSpeed = 100; $('#pSpd').textContent = '100%';
    if (ready) { applyGains(); pPos = position(); rebase(); } mixPaint();
  };

  // ---- go ------------------------------------------------------------------------------------------------------
  $('#pPlay').disabled = true;
  load().then(() => {
    ready = true;
    buildFromCfg(); seekDraw(); lyrBuild();
    $('#pPlay').disabled = false;
    $('#pLoad').classList.add('done');
    // The lyrics card fills the room down to the player bar, never shorter than the stems panel.
    // Side by side (wide screens) it takes the whole height; stacked, the stems stay in view below it.
    const wide = matchMedia('(min-width: 1040px)');
    const size = () => {
      const pr = $('.pr'), lyr = $('#lyr'), mix = $('.pr .mix');
      const top = lyr.getBoundingClientRect().top + pr.scrollTop - pr.getBoundingClientRect().top;
      const bottom = $('.pbar').getBoundingClientRect().top - pr.getBoundingClientRect().top - 16;
      const below = wide.matches ? 0 : parseFloat(getComputedStyle(mix).marginTop) + mix.offsetHeight;
      lyr.style.height = Math.max(mix.offsetHeight, Math.floor(bottom - top - below)) + 'px';
      lyrUpdate(true);
    };
    let sizeRaf = 0;
    const resize = () => { cancelAnimationFrame(sizeRaf); sizeRaf = requestAnimationFrame(size); };
    addEventListener('resize', resize);
    size(); requestAnimationFrame(frame);
    window.practiceDebug = { state: () => ({ pos: position(), playing: pPlaying, D, semis, speed: pSpeed, sections: PSEC.map((s) => [s[1], +s[2].toFixed(1)]), loop: pLoop }), engine: E };
  }).catch((e) => {
    console.error(e);
    $('#pLoad').classList.add('err');
    $('#pLoad b').textContent = "Couldn't load the tracks";
    $('#pLoadN').textContent = String(e.message || e);
  });
}
