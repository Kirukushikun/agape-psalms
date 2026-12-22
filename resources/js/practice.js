// Practice screen (Steps 9 to 11): seek line by section, simulated playback, metronome, stems,
// practice lyrics and their two-mode editor. Ported from the v2 mockup; the sample data comes from
// the page (SampleData::practice). Playback is simulated: there is no audio yet (Phase 6).
import * as ChordEditor from './chord-editor';
import { parse } from './chordpro';

const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const svg = (id, st = '') => `<svg class="i" ${st ? `style="${st}"` : ''}><use href="#${id}"/></svg>`;
const fill = (r) => r.style.setProperty('--p', ((r.value - r.min) / (r.max - r.min)) * 100 + '%');

export function initPractice(cfg) {
// practice: the seek line is split into the song's sections, coloured by type; tap one to loop it
const PSEC=cfg.sections.map(s=>[...s]);
const PCOL={i:'#8A8A95',o:'#8A8A95',v:'#C9F36A',c:'#7CC4FF',b:'#B49CFF'},PNAME={i:'intro',o:'outro',c:'chorus',b:'bridge'};
const PTOT=PSEC.reduce((a,x)=>a+x[2],0);let pPos=30,pLoop=1;
const mmss=t=>Math.floor(t/60)+':'+String(Math.round(t%60)).padStart(2,'0');
const secStart=k=>PSEC.slice(0,k).reduce((a,x)=>a+x[2],0);
const secAt=t=>{let st=0;for(let k=0;k<PSEC.length;k++){if(t<st+PSEC[k][2]||k===PSEC.length-1)return k;st+=PSEC[k][2]}};
function seekDraw(){
  $('#seek').innerHTML=PSEC.map(([t,l,d],k)=>`<button class="sgm" data-k="${k}" style="flex:${d};--c:${PCOL[t]}" aria-label="Loop ${PNAME[t]||'verse '+l.slice(1)}"><i></i><span>${l}</span></button>`).join('')
    +`<i class="knob" role="slider" aria-label="Position" aria-valuemin="0" aria-valuemax="${PTOT}"></i>`;
  seekUpdate()}
function seekUpdate(){const segs=$$('#seek .sgm'),k=secAt(pPos),[t,l]=PSEC[pLoop];let st=0;
  segs.forEach((b,n)=>{const d=PSEC[n][2];b.style.setProperty('--p',Math.max(0,Math.min(100,(pPos-st)/d*100))+'%');b.classList.toggle('on',n===pLoop);st+=d});
  const sg=segs[k],f=(pPos-secStart(k))/PSEC[k][2],kn=$('#seek .knob');
  kn.style.left=(sg.offsetLeft+f*sg.offsetWidth)+'px';kn.setAttribute('aria-valuenow',Math.round(pPos));
  if(window.lyrReady)lyrUpdate();
  $('.pbar .times').innerHTML=`<span>${mmss(pPos)}</span><span><svg class="i"><use href="#loop"/></svg>Looping ${PNAME[t]||'verse '+l.slice(1)}</span><span>${mmss(PTOT)}</span>`}
// a time from a pointer x: find the section under the finger, then how far into it
function seekTime(x){const segs=$$('#seek .sgm');
  for(let n=0;n<segs.length;n++){const r=segs[n].getBoundingClientRect(),nx=segs[n+1]?.getBoundingClientRect().left??Infinity;
    if(x<(r.right+nx)/2||n===segs.length-1)return secStart(n)+Math.max(0,Math.min(1,(x-r.left)/r.width))*PSEC[n][2]}}
{const sk=$('#seek');let drag=false;
 sk.addEventListener('pointerdown',e=>{if(!e.target.classList.contains('knob'))return;drag=true;e.preventDefault();sk.setPointerCapture(e.pointerId);sk.classList.add('drag')});
 sk.addEventListener('pointermove',e=>{if(!drag)return;pPos=Math.max(0,Math.min(PTOT,seekTime(e.clientX)));seekUpdate()});
 const up=()=>{if(!drag)return;drag=false;sk.classList.remove('drag');setTimeout(()=>sk.dataset.dragged='',0);sk.dataset.dragged='1'};
 sk.addEventListener('pointerup',up);sk.addEventListener('pointercancel',up);
 sk.addEventListener('click',e=>{if(sk.dataset.dragged)return;const b=e.target.closest('.sgm');if(!b)return;
   pLoop=+b.dataset.k;pPos=secStart(pLoop);seekUpdate()})}
seekDraw();
// practice playback (simulated) and the metronome. BPM and time signature come from the import.
const BPM=72,BEATS=4;let pPlaying=false,pSpeed=100,metOn=false,metFree0=0,lastBeat=-1,lastT=0,actx=null;
function click(acc){try{actx??=new (window.AudioContext||window.webkitAudioContext)();const o=actx.createOscillator(),g=actx.createGain(),t=actx.currentTime;
  o.frequency.value=acc?1500:1000;g.gain.setValueAtTime(.12,t);g.gain.exponentialRampToValueAtTime(.001,t+.05);o.connect(g).connect(actx.destination);o.start(t);o.stop(t+.06)}catch(e){}}
function metShow(){const m=$('#met');m.classList.toggle('on',metOn);m.classList.toggle('sync',metOn&&pPlaying);
  $('#metMode').textContent=pPlaying?'Following the song':'Free · press play to sync';
  $('#metBpm').textContent=Math.round(BPM*pSpeed/100);$('#pMet').classList.toggle('on',metOn);$('#pMet').setAttribute('aria-pressed',metOn);
  if(!metOn)$$('#metBars i').forEach(x=>x.classList.remove('hit'));lastBeat=-1}
function beat(n){if(n===lastBeat)return;lastBeat=n;const k=n%BEATS;$$('#metBars i').forEach((x,j)=>x.classList.toggle('hit',j===k));click(k===0)}
function pFrame(now){const dt=Math.min(.1,(now-(lastT||now))/1000);lastT=now;
  if(pPlaying){pPos+=dt*pSpeed/100;const ls=secStart(pLoop),le=ls+PSEC[pLoop][2];
    if(!pEdOpen()&&$('#pLoopBtn').classList.contains('on')&&pPos>=le&&pPos-dt*pSpeed/100<le+.01)pPos=ls;
    if(pPos>=PTOT){pPos=PTOT;pSetPlay(false)}
    seekUpdate();pepUI()}
  if(metOn){if(pPlaying)beat(Math.floor(pPos*BPM/60)); // locked to the song's beat grid
    else beat(Math.floor((now-metFree0)/1000*BPM*pSpeed/100/60))}
  requestAnimationFrame(pFrame)}
function pSetPlay(on){pPlaying=on;$('#pPlay use').setAttribute('href',on?'#pause':'#play');$('#pPlay').setAttribute('aria-label',on?'Pause':'Play');
  metOn=on; // playing brings the metronome in, locked to the song; pausing stops it (turn it back on from the side)
  metFree0=performance.now();
  metShow()}
$('#pPlay').onclick=()=>pSetPlay(!pPlaying);
$('#pMet').onclick=()=>{metOn=!metOn;metFree0=performance.now();metShow()};
$('#pLoopBtn').onclick=e=>e.currentTarget.classList.toggle('on');
$$('[data-spd]').forEach(b=>b.onclick=()=>{pSpeed=Math.max(50,Math.min(150,pSpeed+ +b.dataset.spd));$('#pSpd').textContent=pSpeed+'%';
  const keep=lastBeat;metShow();if(!pPlaying)metFree0=performance.now()});
// practice lyrics: the whole song as a timeline, the current line follows playback
const PLINES=cfg.lines,PHEAD={i:'Intro',o:'Outro',c:'Chorus',b:'Bridge'};
const secName=([t,l])=>PHEAD[t]||'Verse '+l.slice(1);
// practice lyrics are their own copy: lines with start times, plus the recording's sections in its order.
// A section starts where its first line starts (an empty one keeps its own time), so the seek line follows the lyrics.
const PMK=[],PLINE=[];{let st=0;PSEC.forEach((S,k)=>{const [t,l,d]=S,ls=t==='i'||t==='o'?[]:PLINES[l];
  PMK.push({name:secName(S),c:PCOL[t],at:PLINE.length,t:ls.length?null:st});ls.forEach((x,n)=>PLINE.push({text:x,t:Math.round((st+n*d/ls.length)*10)/10}));st+=d})}
const pmStart=k=>{const m=PMK[k],end=k<PMK.length-1?PMK[k+1].at:PLINE.length;return m.at<end?PLINE[m.at].t:(m.t??0)};
function psecFromLyrics(){const st=PMK.map((m,k)=>k===0?0:pmStart(k));
  PSEC.forEach((S,k)=>S[2]=Math.max(.5,(k<PSEC.length-1?st[k+1]:PTOT)-st[k]))}
let LYR=[];
const sgs=l=>parse(l).map(([c,t])=>`<span class="sg"><span class="ch">${c||'&nbsp;'}</span><span>${t||'&nbsp;'}</span></span>`).join('');
function lyrBuild(){LYR=[];
  PMK.forEach((m,k)=>{const end=k<PMK.length-1?PMK[k+1].at:PLINE.length;
    if(m.at===end)LYR.push({t0:pmStart(k),k,head:m.name,text:null});
    else for(let n=m.at;n<end;n++)LYR.push({t0:PLINE[n].t,k,head:n===m.at?m.name:null,text:PLINE[n].text})});
  $('#lyrs').innerHTML=LYR.map((L,n)=>(L.head?`<div class="lyh">${L.head}</div>`:'')+(L.text?`<div class="ll" data-n="${n}">${sgs(L.text)}</div>`:`<div class="ll inst" data-n="${n}">Instrumental</div>`)).join('');
  lyrCur=-1}
let lyrCur=-1;
// the current line always sits in the middle; the view itself can't be scrolled by hand
function lyrUpdate(force){if(!LYR.length)return;let n=0;for(let i=0;i<LYR.length;i++)if(LYR[i].t0<=pPos+.05)n=i;
  if(n===lyrCur&&!force)return;lyrCur=n;
  $$('#lyrs .ll').forEach(el=>{const i=+el.dataset.n;el.classList.toggle('cur',i===n);el.classList.toggle('past',i<n)});
  const box=$('#lyrs'),el=$(`#lyrs .ll[data-n="${n}"]`);
  box.scrollTo({top:el.offsetTop+el.offsetHeight/2-box.clientHeight/2,behavior:force?'auto':'smooth'})}
$('#lyrs').addEventListener('wheel',e=>e.preventDefault(),{passive:false});
$('#lyrs').addEventListener('click',e=>{const el=e.target.closest('.ll');if(!el)return;pPos=LYR[+el.dataset.n].t0;seekUpdate()});
// edit mode: the same chord editor as the chart, plus a player and tap-along timing.
// Play the track and tap as each line starts; − and + nudge a line by half a second.
const pEd=ChordEditor.makeEditor($('#pEdit'),{timing:true,now:()=>pPos,
  onSave:(lines,MK,TM)=>{PLINE.length=0;lines.forEach((x,i)=>PLINE.push({text:x,t:TM[i]}));
    MK.forEach((m,k)=>Object.assign(PMK[k],{at:m.at,t:m.t??null}));
    psecFromLyrics();seekDraw();lyrBuild();lyrUpdate(true)}});
const pEdOpen=()=>$('#pEdit').classList.contains('open');
$('#pEdMode').addEventListener('click',e=>{const b=e.target.closest('[data-mode]');if(!b)return;
  $$('#pEdMode button').forEach(x=>x.classList.toggle('on',x===b));pEd.setMode(b.dataset.mode);
  if(b.dataset.mode==='timing'){pEd.playing(pPos);const el=$('#pEdit .etm.now');el&&el.scrollIntoView({block:'center'})}pepUI()});
function lyEdOpen(){$('#pEdit').classList.add('open'); // visible first, so chord widths can be measured
  $$('#pEdMode button').forEach((x,i)=>x.classList.toggle('on',i===0));pEd.mode='chords';$('#pEdit').classList.remove('mode-timing');
  pEd.load(PLINE.map(x=>x.text),PMK.map(m=>({name:m.name,c:m.c,at:m.at,t:m.t})),PLINE.map(x=>x.t));
  const k=LYR[lyrCur]?.k??0,mk=$(`#pEdit .emk[data-m="${k}"]`);if(mk){$('#pEdit .edScroll').scrollTop=mk.offsetTop-200}pepUI()}
function pepUI(){if(!pEdOpen())return;const sk=$('#pepSeek');sk.value=pPos;fill(sk);
  $('#pepT').textContent=Math.floor(pPos/60)+':'+(pPos%60).toFixed(1).padStart(4,'0');
  $('#pepPlay use').setAttribute('href',pPlaying?'#pause':'#play');
  pEd.playing(pPos)}
$('#pepPlay').onclick=()=>{pSetPlay(!pPlaying);pepUI()};
$('#pepSeek').addEventListener('input',e=>{pPos=+e.target.value;seekUpdate();pepUI()});
$('#lyEdit').onclick=lyEdOpen;
$('#pEdCancel').onclick=()=>$('#pEdit').classList.remove('open');
$('#pEdDone').onclick=()=>{if(pEd.isDirty())pEd.save();$('#pEdit').classList.remove('open')};
lyrBuild();
// same height as the stems panel
function lyrSize(){$('#lyr').style.height=$('.pr .mix').offsetHeight+'px';lyrUpdate(true)}
window.lyrReady=true;setTimeout(lyrSize,0); // after the mixer below is built
// previous / next section: jump to its start and loop it (the mockup left these buttons inert)
$('#pPrev').onclick=()=>{pLoop=Math.max(0,secAt(pPos)===pLoop&&pPos-secStart(pLoop)>2?pLoop:pLoop-1);pPos=secStart(pLoop);seekUpdate()};
$('#pNext').onclick=()=>{pLoop=Math.min(PSEC.length-1,pLoop+1);pPos=secStart(pLoop);seekUpdate()};
metShow();requestAnimationFrame(pFrame);
$('#mixer').innerHTML=cfg.stems.map(([n,ic,c,v])=>`<div class="stem" style="--c:${c}"><span class="ic">${svg(ic)}</span><span class="nm">${n}</span><input class="rng" type="range" min="0" max="100" value="${v}" style="--c:${c}" aria-label="${n} volume"><button class="ms m" aria-label="Mute ${n}">M</button><button class="ms s" aria-label="Solo ${n}">S</button></div>`).join('');
$('#mixer').addEventListener('click',e=>{const b=e.target.closest('.ms');if(!b)return;b.classList.toggle('on');
  const solos=$$('#mixer .ms.s.on').map(x=>x.closest('.stem'));
  $$('#mixer .stem').forEach(r=>r.classList.toggle('off',$('.ms.m',r).classList.contains('on')||(solos.length&&!solos.includes(r))))});

}
