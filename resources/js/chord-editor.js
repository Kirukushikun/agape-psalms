// Chord editor, shared by the chart editor (Step 5) and the practice lyric editor (Step 11).
// Ported unchanged from the v2 mockup so behaviour matches what was approved; the pure helpers
// (toEL / fromEL / isChordLine) are exported so they can be unit tested.
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];

export const STYPES=[['intro','Intro','#8A8A95'],['verse','Verse','#C9F36A'],['pre','Pre-chorus','#FFC46B'],['chorus','Chorus','#7CC4FF'],['bridge','Bridge','#B49CFF'],['solo','Solo','#FF9CC8'],['tag','Tag','#6BF0C8'],['outro','Outro','#8A8A95']];
export const STYPE=Object.fromEntries(STYPES.map(([k,n,c])=>[k,{n,c}]));
const PALETTE=[['G','I'],['Am','ii'],['Bm','iii'],['C','IV'],['D','V'],['Em','vi'],['G7',''],['D/F#',''],['Cadd9',''],['Dsus4','']];
const edSheetHTML=secs=>`<div class="saved edToast"><svg class="i"><use href="#check"/></svg>Saved</div>
  <div class="sheet edSheet">
    <div class="grab"></div>
    <div class="row" style="justify-content:space-between">
      <div><div class="sub">Chords over</div><h4 class="edWord"></h4></div>
      <div class="row" style="gap:8px">
        <button class="ib sm" aria-label="Move left" data-nudge="-1"><svg class="i"><use href="#chl"/></svg></button>
        <button class="ib sm" aria-label="Move right" data-nudge="1"><svg class="i"><use href="#chr"/></svg></button>
        <button class="ib sm edClear" aria-label="Remove chords" style="color:var(--red)"><svg class="i"><use href="#trash"/></svg></button>
        <button class="ib sm edsave edSave" aria-label="Save"><svg class="i"><use href="#check"/></svg></button>
      </div>
    </div>
    ${secs?`<div class="skr">${STYPES.map(([k,n,c])=>`<button class="skb" data-st="${k}" style="--c:${c}"><i></i>${n}</button>`).join('')}</div>`:''}
    <div class="cg"></div>
    <div class="field" style="margin-top:12px"><input class="edCustom" placeholder="Other chord, like Gsus4"><button class="pill edUse">Use</button></div>
  </div>`;
export const isChordLine=l=>/\[/.test(l)&&l.replace(/\[[^\]]+\]/g,'').trim()==='';
export const toEL=l=>{if(isChordLine(l))return {text:'',ch:{},inst:true,seq:[...l.matchAll(/\[([^\]]+)\]/g)].map(m=>m[1].split(/\s+-\s+/))};
  let text='';const ch={};l.replace(/\[([^\]]+)\]|([^\[]+)/g,(m,c,t)=>{if(c)(ch[text.length]??=[]).push(...c.split(/\s+-\s+/));else text+=t;return ''});return {text,ch}};
export const fromEL=L=>L.inst?L.seq.map(c=>`[${c.join(' - ')}]`).join('   '):[...L.text].map((c,i)=>(L.ch[i]?`[${L.ch[i].join(' - ')}]`:'')+c).join('');
const wr=(t,i)=>{let a=i,b=i;while(a>0&&t[a-1]!==' ')a--;while(b<t.length&&t[b]!==' ')b++;return [a,b]};
const esc=c=>c==='<'?'&lt;':c==='&'?'&amp;':c;
export function makeEditor(root,{onSave,sections,timing,now}={}){
  const q=x=>$(x,root),qa=x=>$$(x,root);
  q('.edSheetSlot').outerHTML=edSheetHTML(sections);
  const E={EL:[],MK:[],TM:[],rows:[],arm:null,sel:{l:0,i:0},mode:'chords'};
  const timingOn=()=>timing&&E.mode==='timing';
  E.setMode=m=>{E.mode=m;root.classList.toggle('mode-timing',m==='timing');render()};
  const list=q('.edList'),scroller=q('.edScroll');
  {const sh=q('.edSheet'),gr=q('.edSheet .grab');let y0=null;
    gr.addEventListener('pointerdown',e=>{y0=e.clientY;gr.setPointerCapture(e.pointerId)});
    gr.addEventListener('pointerup',e=>{if(y0==null)return;const dy=e.clientY-y0;y0=null;
      sh.classList.toggle('min',Math.abs(dy)<8?!sh.classList.contains('min'):dy>0)});
    gr.addEventListener('pointercancel',()=>{y0=null})}
  E.load=(lines,marks,times)=>{E.EL=lines.map(toEL);E.MK=marks.map(m=>({...m}));E.TM=times?[...times]:[];E.sel={l:0,i:0};dirty(false);render()};
  // timing (practice): every line, and every empty section, has a start time; a section starts at its first line
  const fmt=t=>t==null?'Not timed':Math.floor(t/60)+':'+(t%60).toFixed(1).padStart(4,'0');
  const isEmpty=k=>E.MK[k].at===(k<E.MK.length-1?E.MK[k+1].at:E.EL.length);
  const rowT=key=>{const n=+key.slice(1);if(key[0]==='l')return E.TM[n];const m=E.MK[n];
    return m.t??(m.at<E.EL.length?E.TM[m.at]:(E.TM[E.EL.length-1]??0)+4)};
  const setRowT=(key,v)=>{v=Math.max(0,Math.round(v*10)/10);const n=+key.slice(1);if(key[0]==='l')E.TM[n]=v;else E.MK[n].t=v};
  // a row per line: the time as plain text, actions on the far right.
  // While the song plays, tap the line (or Start now) as it is sung to set its start to that moment.
  const tmRow=(key,inst)=>{E.rows.push(key);return `<div class="etm${rowT(key)==null?' none':''}" data-key="${key}">
    <span class="ttx">${fmt(rowT(key))}</span>${inst?'<span class="tin">Instrumental</span>':''}
    <span class="tact"><button class="tnd" data-d="-0.5" aria-label="Half a second earlier"><svg class="i"><use href="#minus"/></svg></button>
    <button class="tnd" data-d="0.5" aria-label="Half a second later"><svg class="i"><use href="#plus"/></svg></button>
    <button class="tnow" aria-label="Start this line now">Start now</button></span></div>`};
  const stamp=key=>{if(!now)return;setRowT(key,now());dirty(true);render();
    const el=$(`.etm[data-key="${key}"]`,list);if(el){el.classList.add('set');setTimeout(()=>el.classList.remove('set'),700)}};
  E.playing=pos=>{let key=null;for(const r of E.rows){const t=rowT(r);if(t!=null&&t<=pos+.05)key=r}
    qa('.etm').forEach(el=>el.classList.toggle('now',el.dataset.key===key))};
  const label=k=>{const m=E.MK[k];if(!m.type)return m.name;if(m.type!=='verse')return STYPE[m.type].n;
    return 'Verse '+(E.MK.slice(0,k+1).filter(x=>x.type==='verse').length)};
  const colr=m=>m.c||(m.type&&STYPE[m.type].c);
  const mkHTML=(m,k)=>`<div class="emk" data-m="${k}" style="${colr(m)?`--c:${colr(m)};--dd:block`:''}"><span class="gp"><svg class="i"><use href="#grip"/></svg></span><span class="dt"></span>${label(k)}</div>`;
  const marksAt=g=>E.MK.map((m,k)=>[m,k]).filter(([m])=>m.at===g).map(([m,k])=>mkHTML(m,k)+(isEmpty(k)?(timingOn()?tmRow('m'+k,true):`<div class="eph" data-m="${k}"><svg class="i"><use href="#plus"/></svg>Add chords<span>for an intro, solo or instrumental</span></div>`):'')).join('');
  // a chord line in an empty section: its section keeps it, later sections move down by one line
  E.addChordLine=(k,seq)=>{const g=E.MK[k].at,t=rowT('m'+k);E.EL.splice(g,0,{text:'',ch:{},inst:true,seq});if(timing)E.TM.splice(g,0,t);
    E.MK.forEach((m,n)=>{if(n>k&&m.at>=g)m.at++});E.sel={l:g,i:seq.length};dirty(true);render()};
  const dropLine=li=>{let k=0;E.MK.forEach((m,n)=>{if(m.at<=li)k=n});const t=E.TM[li];
    E.EL.splice(li,1);if(timing)E.TM.splice(li,1);E.MK.forEach(m=>{if(m.at>li)m.at--});if(timing&&isEmpty(k))E.MK[k].t=t;
    E.sel={l:Math.max(0,Math.min(li,E.EL.length-1)),i:0}};
  const instHTML=(L,li)=>`<div class="eln einst" data-l="${li}">${L.seq.map((c,j)=>`<span class="ic${li===E.sel.l&&j===E.sel.i?' sel':''}" data-j="${j}"><b class="cp2${li===E.sel.l&&j===E.sel.i?' on':''}">${c.map((x,k)=>`<i data-k="${k}">${x}</i>`).join(' - ')}</b></span>`).join('')}<span class="iadd${li===E.sel.l&&E.sel.i===L.seq.length?' sel':''}" data-j="${L.seq.length}" aria-label="Add a chord"><svg class="i"><use href="#plus"/></svg></span></div>`;
  function render(){const {EL,sel}=E;E.rows=[];
    list.innerHTML=EL.map((L,li)=>{const [a,b]=li===sel.l?wr(L.text,sel.i):[-1,-1];
      if(L.inst)return marksAt(li)+(timingOn()?tmRow('l'+li):'')+instHTML(L,li);
      return marksAt(li)+(timingOn()?tmRow('l'+li):'')+`<div class="eln" data-l="${li}">${[...L.text].map((c,i)=>`<span class="c${li===sel.l&&i===sel.i?' sel':''}${i>=a&&i<b?' wd':''}" data-i="${i}">${esc(c)}${L.ch[i]?`<b class="cp2${li===sel.l&&i===sel.i?' on':''}">${L.ch[i].map((c,k)=>`<i data-k="${k}">${c}</i>`).join(' - ')}</b>`:''}</span>`).join('')}</div>`}).join('')+marksAt(EL.length);
    qa('.eln:not(.einst)').forEach(ln=>{const ps=$$('.cp2',ln);for(let k=1;k<ps.length;k++){const A=ps[k-1].getBoundingClientRect(),B=ps[k].getBoundingClientRect();
        if(Math.abs(A.top-B.top)>4)continue;const over=A.right+6-B.left;if(over>0){const prev=ps[k].parentNode.previousElementSibling;if(prev)prev.style.paddingRight=over+'px'}}});
    const L=EL[sel.l];if(!L){q('.edWord').textContent='';return}
    if(L.inst){const n=L.seq.length;q('.edWord').textContent=sel.i>=n?'New chord at the end':`Chord ${sel.i+1} of ${n}`;
      const on=L.seq[sel.i]||[];qa('.cg .cb').forEach(x=>x.classList.toggle('on',on.includes(x.dataset.c)));return}
    const [a,b]=wr(L.text,sel.i),w=L.text.slice(a,b);
    q('.edWord').innerHTML='“'+(sel.i>a?w.slice(0,sel.i-a)+'<span class="crt"></span>'+w.slice(sel.i-a):w)+'”';
    const on=L.ch[sel.i]||[];qa('.cg .cb').forEach(x=>x.classList.toggle('on',on.includes(x.dataset.c)))}
  E.render=render;
  const dirty=v=>q('.edSave').classList.toggle('dirty',v);
  E.isDirty=()=>q('.edSave').classList.contains('dirty');
  function toggleChord(c){dirty(true);const L=E.EL[E.sel.l];
    if(L.inst){if(E.sel.i>=L.seq.length){L.seq.push([c]);E.sel.i=L.seq.length}
      else{const a=L.seq[E.sel.i],k=a.indexOf(c);if(k>=0)a.splice(k,1);else a.push(c);if(!a.length){L.seq.splice(E.sel.i,1);if(!L.seq.length)dropLine(E.sel.l)}}
      render();return}
    const arr=L.ch[E.sel.i]||[];const k=arr.indexOf(c);if(k>=0)arr.splice(k,1);else arr.push(c);
    if(arr.length)L.ch[E.sel.i]=arr;else delete L.ch[E.sel.i];render()}
  q('.cg').innerHTML=PALETTE.map(([c,r])=>`<button class="cb" data-c="${c}">${c}<small>${r||'&nbsp;'}</small></button>`).join('');
  let lastTap={};
  scroller.addEventListener('click',e=>{const tr=e.target.closest('.etm');
    if(tr){const key=tr.dataset.key,nd=e.target.closest('.tnd');
      if(nd){if(rowT(key)==null){stamp(key);return}setRowT(key,rowT(key)+ +nd.dataset.d);dirty(true);render();return}
      stamp(key);return} // Start now, or anywhere else on the row
    if(timingOn()){const ln=e.target.closest('.eln');if(ln)stamp('l'+ln.dataset.l);return} // tapping the lyric line also starts it now
    const ph=e.target.closest('.eph');if(ph){const k=+ph.dataset.m;E.addChordLine(k,[]);return}
    const il=e.target.closest('.einst');
    if(il){const li=+il.dataset.l,L=E.EL[li],ci=e.target.closest('.cp2 i'),slot=e.target.closest('[data-j]');
      if(ci){const now=Date.now(),j=+ci.closest('.ic').dataset.j,key='i'+li+':'+j+':'+ci.textContent;
        if(lastTap.key===key&&now-lastTap.t<350){lastTap={};ci.classList.add('gone');
          setTimeout(()=>{L.seq[j].splice(+ci.dataset.k,1);if(!L.seq[j].length)L.seq.splice(j,1);
            if(!L.seq.length)dropLine(li);else E.sel={l:li,i:Math.min(j,L.seq.length)};dirty(true);render()},170);return}
        lastTap={key,t:now}}
      E.sel={l:li,i:slot?+slot.dataset.j:L.seq.length};render();return}
    const ck=e.target.closest('.cp2 i');
    if(ck){const now=Date.now(),key=ck.closest('.eln').dataset.l+':'+ck.closest('.c').dataset.i+':'+ck.textContent;
      if(lastTap.key===key&&now-lastTap.t<350){lastTap={};const li=+ck.closest('.eln').dataset.l,i=+ck.closest('.c').dataset.i,L=E.EL[li];
        ck.classList.add('gone');setTimeout(()=>{L.ch[i].splice(+ck.dataset.k,1);if(!L.ch[i].length)delete L.ch[i];E.sel={l:li,i};dirty(true);render()},170);return}
      lastTap={key,t:now}}
    const c=e.target.closest('.eln .c');if(!c)return;const li=+c.parentNode.dataset.l,L=E.EL[li];
    let i=+c.dataset.i;if(L.text[i]===' ')i=Math.min(i+1,L.text.length-1);const [a,b]=wr(L.text,i);
    const spots=Object.keys(L.ch).map(Number).filter(k=>k>=a&&k<b);E.sel={l:li,i:spots.length?spots.sort((x,y)=>Math.abs(x-i)-Math.abs(y-i))[0]:a};render()});
  qa('[data-nudge]').forEach(bt=>bt.onclick=()=>{const L=E.EL[E.sel.l];
    if(L.inst){const j=E.sel.i,n=j+ +bt.dataset.nudge;if(j>=L.seq.length||n<0||n>=L.seq.length)return;[L.seq[j],L.seq[n]]=[L.seq[n],L.seq[j]];E.sel.i=n;dirty(true);render();return}
    const arr=L.ch[E.sel.i];const ni2=E.sel.i+ +bt.dataset.nudge;
    if(!arr||ni2<0||ni2>=L.text.length)return;delete L.ch[E.sel.i];L.ch[ni2]=[...new Set([...(L.ch[ni2]||[]),...arr])];E.sel.i=ni2;dirty(true);render()});
  q('.edClear').onclick=()=>{const L=E.EL[E.sel.l];
    if(L.inst){if(E.sel.i<L.seq.length){L.seq.splice(E.sel.i,1);if(!L.seq.length)dropLine(E.sel.l);dirty(true);render()}return}
    if(E.EL[E.sel.l].ch[E.sel.i])dirty(true);delete E.EL[E.sel.l].ch[E.sel.i];render()};
  E.save=()=>{onSave&&onSave(E.EL.map(fromEL),E.MK,E.TM);dirty(false)};
  q('.edSave').onclick=()=>{if(!E.isDirty())return;E.save();const t=q('.edToast');t.classList.add('show');clearTimeout(t._h);t._h=setTimeout(()=>t.classList.remove('show'),1400)};
  const cg=q('.cg'),cgFade=()=>{cg.classList.toggle('more',cg.scrollHeight>cg.clientHeight+1);cg.classList.toggle('end',cg.scrollTop+cg.clientHeight>=cg.scrollHeight-2)};
  cg.addEventListener('scroll',cgFade);
  q('.edUse').onclick=()=>{const v=q('.edCustom').value.trim();if(!v)return;
    if(!$(`.cb[data-c="${CSS.escape(v)}"]`,cg)){cg.insertAdjacentHTML('beforeend',`<button class="cb" data-c="${v}">${v}<small>&nbsp;</small></button>`);cgFade();cg.scrollTo({top:cg.scrollHeight,behavior:'smooth'})}
    const L=E.EL[E.sel.l];q('.edCustom').value='';if(L.inst){toggleChord(v);return}(L.ch[E.sel.i]??=[]).includes(v)||L.ch[E.sel.i].push(v);dirty(true);render()};
  // chords: drag from the palette (out of it upwards, or sideways in the side panel); a glowing vertical slice shows the exact gap between letters
  {let d=null;const ghost=document.createElement('div'),slice=document.createElement('div');ghost.className='ghost';slice.className='slice';ghost.style.display='none';
   document.body.append(ghost,slice);
   const hit=(x,y)=>{const el=document.elementFromPoint(x,y);if(!el||!root.contains(el))return null;
     const ph=el.closest('.eph');if(ph){const r=ph.getBoundingClientRect();return {ph:+ph.dataset.m,r:{left:r.left+14,right:r.left+14,top:r.top,height:r.height}}}
     const il=el.closest('.einst');
     if(il){const chips=$$('.ic',il);let j=chips.length,edge=null;
       for(let n=0;n<chips.length;n++){const r=chips[n].getBoundingClientRect();if(x<r.left+r.width/2){j=n;edge=r.left-3;break}}
       const lr=(chips[j-1]||$('.iadd',il)).getBoundingClientRect(),ar=$('.iadd',il).getBoundingClientRect();
       if(edge==null)edge=chips.length?chips[chips.length-1].getBoundingClientRect().right+3:ar.left;
       return {il:+il.dataset.l,j,r:{left:edge,right:edge,top:ar.top-4,height:ar.height+8}}}
     let c=el.closest('.eln .c');
     if(!c){const ln=el.closest('.eln');if(!ln)return null;let best=1e9;$$('.c',ln).forEach(k=>{const r=k.getBoundingClientRect(),dd=Math.abs(r.left+r.width/2-x)+Math.abs(r.top+r.height/2-y)*3;if(dd<best){best=dd;c=k}})}
     if(!c)return null;const r=c.getBoundingClientRect(),after=x>r.left+r.width/2;return {c,r,after}};
   cg.addEventListener('pointerdown',e=>{const b=e.target.closest('.cb');if(!b)return;d={b,x:e.clientX,y:e.clientY,on:false,t:null,sc:false,st:cg.scrollTop,box:cg.getBoundingClientRect()};b.setPointerCapture(e.pointerId)});
   cg.addEventListener('pointermove',e=>{if(!d)return;
     if(!d.on){const dy=e.clientY-d.y,dx=e.clientX-d.x;
       if(e.clientY<d.box.top-4||e.clientX<d.box.left-4||e.clientX>d.box.right+4){d.on=true;d.b.classList.add('drag');ghost.textContent=d.b.dataset.c;ghost.style.display='flex'}
       else{if(Math.abs(dy)>6||Math.abs(dx)>6)d.sc=true;if(d.sc){cg.scrollTop=d.st-dy;return}}}
     if(!d.on)return;ghost.style.left=e.clientX+'px';ghost.style.top=(e.clientY-62)+'px';
     d.t=hit(e.clientX,e.clientY-38);if(d.t){const {r,after}=d.t;slice.style.display='block';slice.style.left=(after?r.right:r.left)+'px';slice.style.top=(r.top+3)+'px';slice.style.height=(r.height-4)+'px'}else slice.style.display='none'});
   cg.addEventListener('pointerup',()=>{if(!d)return;const {b,on,t}=d,d_sc=d.sc;d=null;b.classList.remove('drag');ghost.style.display='none';slice.style.display='none';
     if(!on){if(!d_sc)toggleChord(b.dataset.c);return}
     if(!t)return;
     if(t.ph!=null){E.addChordLine(t.ph,[[b.dataset.c]]);return}
     if(t.il!=null){const L=E.EL[t.il];L.seq.splice(t.j,0,[b.dataset.c]);E.sel={l:t.il,i:t.j};dirty(true);render();return}
     const li=+t.c.parentNode.dataset.l,L=E.EL[li];let pos=+t.c.dataset.i+(t.after?1:0);
     if(pos>=L.text.length)pos=L.text.length-1;if(L.text[pos]===' '&&pos+1<L.text.length)pos++;
     (L.ch[pos]??=[]).includes(b.dataset.c)||L.ch[pos].push(b.dataset.c);E.sel={l:li,i:pos};dirty(true);render()})
   // placed chords: drag one off a lyric line onto any letter of any lyric line (taps and double-taps still work)
   let m=null,skipClick=false;
   list.addEventListener('pointerdown',e=>{if(timingOn())return;const ci=e.target.closest('.eln:not(.einst) .cp2 i');if(!ci)return;
     m={ci,x:e.clientX,y:e.clientY,on:false,t:null,id:e.pointerId}});
   list.addEventListener('pointermove',e=>{if(!m)return;
     if(!m.on){if(Math.hypot(e.clientX-m.x,e.clientY-m.y)<6)return;m.on=true;m.ci.setPointerCapture(m.id);m.ci.closest('.cp2').classList.add('drag');ghost.textContent=m.ci.textContent;ghost.style.display='flex'}
     e.preventDefault();ghost.style.left=e.clientX+'px';ghost.style.top=(e.clientY-62)+'px';
     const t=hit(e.clientX,e.clientY-38);m.t=t&&t.c?t:null;
     if(m.t){const {r,after}=m.t;slice.style.display='block';slice.style.left=(after?r.right:r.left)+'px';slice.style.top=(r.top+3)+'px';slice.style.height=(r.height-4)+'px'}else slice.style.display='none'});
   const mEnd=()=>{if(!m)return;const {ci,on,t}=m;m=null;ghost.style.display='none';slice.style.display='none';if(!on)return;
     skipClick=true;ci.closest('.cp2')?.classList.remove('drag');if(!t)return;
     const from=+ci.closest('.eln').dataset.l,fi=+ci.closest('.c').dataset.i,c=E.EL[from].ch[fi][+ci.dataset.k];
     const li=+t.c.parentNode.dataset.l,L=E.EL[li];let pos=+t.c.dataset.i+(t.after?1:0);
     if(pos>=L.text.length)pos=L.text.length-1;if(L.text[pos]===' '&&pos+1<L.text.length)pos++;
     if(li===from&&pos===fi){E.sel={l:li,i:pos};render();return}
     const src=E.EL[from].ch[fi];src.splice(+ci.dataset.k,1);if(!src.length)delete E.EL[from].ch[fi];
     (L.ch[pos]??=[]).includes(c)||L.ch[pos].push(c);E.sel={l:li,i:pos};dirty(true);render()};
   list.addEventListener('pointerup',mEnd);list.addEventListener('pointercancel',mEnd);
   list.addEventListener('click',e=>{if(skipClick){skipClick=false;e.stopPropagation()}},true)}
  // section markers: drag between lines; a horizontal slice shows where the section will start.
  // Existing markers keep their order (they move only between their neighbours). With sections on,
  // new ones drag in from the buttons in the sheet, and double-tapping a marker removes it.
  {let d=null;const ghost=document.createElement('div'),hs=document.createElement('div');ghost.className='mghost';hs.className='hslice';document.body.append(ghost,hs);
   const gapY=g=>{const lns=qa('.eln');if(!lns.length)return list.getBoundingClientRect().top;
     if(g>=lns.length){const r=lns[lns.length-1].getBoundingClientRect();return r.bottom+4}
     const r=lns[g].getBoundingClientRect();return r.top+1};
   const wide=()=>matchMedia('(min-width:1040px)').matches;
   const dotted=(c,t)=>(c?`<span style="width:8px;height:8px;border-radius:50%;background:${c}"></span>`:'')+t;
   const begin=()=>{d.on=true;if(d.el)d.el.classList.add('drag');
     ghost.innerHTML=d.k!=null?dotted(colr(E.MK[d.k]),label(d.k)):dotted(STYPE[d.type].c,STYPE[d.type].n);ghost.style.display='flex'};
   const move=e=>{ghost.style.left=e.clientX+'px';ghost.style.top=(e.clientY-46)+'px';
     const lr=list.getBoundingClientRect(),sr=scroller.getBoundingClientRect();
     if(d.k==null&&!wide()&&e.clientY>sr.bottom-330){d.g=null;hs.style.display='none';return}
     const lo=0,hi=E.EL.length;   // a section can go anywhere: an Intro between verses, a Verse before the Intro
     let best=lo,bd=1e9;for(let g=lo;g<=hi;g++){const dd=Math.abs(gapY(g)-e.clientY);if(dd<bd){bd=dd;best=g}}
     d.g=best;hs.style.display='block';hs.style.left=(lr.left+14)+'px';hs.style.width=(lr.width-28)+'px';hs.style.top=gapY(best)+'px';
     if(e.clientY<sr.top+130)scroller.scrollTop-=8;else if(d.k!=null&&e.clientY>sr.bottom-380)scroller.scrollTop+=8};
   const end=()=>{if(!d)return;const {on,g,k,type}=d;if(d.el)d.el.classList.remove('drag');d=null;ghost.style.display='none';hs.style.display='none';
     if(!on||g==null)return;
     if(k!=null){if(E.MK[k].at!==g){const m=E.MK.splice(k,1)[0];m.at=g;let pos=E.MK.findIndex(x=>x.at>=g);if(pos<0)pos=E.MK.length;E.MK.splice(pos,0,m);if(E.MK[0].at>0)E.MK[0].at=0;dirty(true);render()}return}
     let pos=E.MK.findIndex(m=>m.at>=g);if(pos<0)pos=E.MK.length;E.MK.splice(pos,0,{type,at:g});dirty(true);render()}; // goes above a section already starting there, so it starts empty
   let lastMk={};
   list.addEventListener('pointerdown',e=>{const m=e.target.closest('.emk');if(!m||timingOn())return;e.preventDefault();
     const k=+m.dataset.m,now=Date.now();
     if(sections&&lastMk.k===k&&now-lastMk.t<350){lastMk={};m.classList.add('gone');setTimeout(()=>{E.MK.splice(k,1);dirty(true);render()},170);return}
     lastMk={k,t:now};d={el:m,k,y:e.clientY,on:false,g:null};list.setPointerCapture(e.pointerId)});
   list.addEventListener('pointermove',e=>{if(!d||d.type)return;if(!d.on){if(Math.abs(e.clientY-d.y)<5)return;begin()}move(e)});
   list.addEventListener('pointerup',end);list.addEventListener('pointercancel',end);
   const skr=q('.skr');
   if(skr){skr.addEventListener('pointerdown',e=>{const b=e.target.closest('.skb');if(!b)return;
       d={el:b,k:null,type:b.dataset.st,x:e.clientX,y:e.clientY,on:false,g:null,sc:false,sl:skr.scrollLeft};b.setPointerCapture(e.pointerId)});
     skr.addEventListener('pointermove',e=>{if(!d||!d.type)return;const dx=e.clientX-d.x,dy=e.clientY-d.y;
       if(!d.on){
         if(wide()){if(Math.hypot(dx,dy)>8)begin();else return}   // side panel: the buttons wrap, so any direction pulls one out
         else{if(d.sc){skr.scrollLeft=d.sl-dx;return}
           if(Math.abs(dx)>6&&Math.abs(dx)>Math.abs(dy)){d.sc=true;return}
           if(dy<-8)begin();else return}}
       move(e)});
     skr.addEventListener('pointerup',end);skr.addEventListener('pointercancel',end)}}
  return E}
