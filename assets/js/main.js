
// ---- motion spec: every ported value lives here once, read by the effects below and by verify/motion.mjs
var MOTION = {
  tilt:   { k:150, c:18,  m:1 },        // hero photo card
  spot:   { k:420, c:36,  m:0.6 },      // about feature cards
  skill:  { fine:{ k:1000, c:100, m:1 }, touch:{ k:420, c:36, m:0.6 } }, // skill card follows the pointer
  card:   { k:180, c:20,  m:1, amp:4 }, // project cards
  tab:    { k:380, c:34,  m:1 },        // project tracker fill
  url:    { dur:0.25, y:6 },            // preview address chip
  tl:     { k:120, c:30,  m:1, rest:0.001 }, // timeline progress fill
  content:{ opRange:0.7, y:-120 },      // hero foreground on scroll
  decor:  { opMin:0.2, opRange:0.8, y:-120 }, // hero background layer on scroll
  guest:  { dur:0.3, stagger:0.02, scale:0.9, rot:-3 },
  badge:  { rot:-12, from:-60, delay:1.4 },
  yearDur:'0.5s'
};
// Semi-implicit Euler spring. step(dt) advances toward the target and returns true once settled,
// in which case it snaps the residual away. dt is the caller's job to clamp.
function spring(k, c, m, rest) {
  m = m || 1; rest = rest === undefined ? 0.01 : rest;
  return {
    x: 0, v: 0, t: 0,
    to:  function (t) { this.t = t; return this; },
    snap:function () { this.x = this.t; this.v = 0; return this; },
    step: function (dt) {
      this.v += ((-k * (this.x - this.t) - c * this.v) / m) * dt;
      this.x += this.v * dt;
      if (Math.abs(this.v) < rest && Math.abs(this.x - this.t) < rest) { this.x = this.t; this.v = 0; return true; }
      return false;
    }
  };
}

// smooth scrolling (Lenis, vendored) — same duration/easing/multipliers as the reference build.
// skipped on touch pointers, low-end devices and when reduced motion is requested.
(function(){
  if(!window.Lenis)return;
  if(matchMedia('(prefers-reduced-motion: reduce)').matches)return;
  const coarse=matchMedia('(pointer: coarse)').matches||navigator.maxTouchPoints>0;
  if(coarse||(window.__perf&&window.__perf.lowEnd))return;
  let raf=0;
  const lenis=new Lenis({
    duration:.7,
    easing:function(t){return 1-Math.pow(1-t,3)},
    orientation:'vertical',
    gestureOrientation:'vertical',
    smoothWheel:true,
    wheelMultiplier:1.2,
    touchMultiplier:1.5,
    infinite:false
  });
  window.lenis=lenis;
  function loop(time){
    // keep the rAF loop running; only pause lenis.raf while the tab is hidden
    if(!document.hidden)lenis.raf(time);
    raf=requestAnimationFrame(loop);
  }
  raf=requestAnimationFrame(loop);
  addEventListener('pagehide',function(){cancelAnimationFrame(raf);lenis.destroy();window.lenis=null},{once:true});
})();
// ==========================================================================
// anchor clicks → lenis.scrollTo:
// 'top' → scrollTo(0,{duration:1.1}); targets → pos - 80px header offset, {duration:1.1}
// native jump fallback if Lenis hasn't loaded yet
// ==========================================================================
document.addEventListener('click',function(e){
  const a=e.target.closest&&e.target.closest('a[href^="#"]');
  if(!a)return;
  const href=a.getAttribute('href');
  if(!href||href==='#')return;
  const target=document.getElementById(href.slice(1));
  if(!target)return;
  e.preventDefault();
  const l=window.lenis;
  if(l&&l.scrollTo){
    if(href==='#top')l.scrollTo(0,{duration:1.1});
    else l.scrollTo(target,{duration:1.1,offset:-80});
  }else{
    const y=href==='#top'?0:target.getBoundingClientRect().top+window.scrollY-80;
    window.scrollTo({top:y,behavior:'smooth'});
  }
});
// reveal on scroll: viewport {once:true, margin:-60px};
// stagger delay read from data-rvd → painted as the --rvd CSS var (transition-delay)
(function(){
  document.querySelectorAll('.rv[data-rvd],.rv-pop[data-rvd]').forEach(el=>{el.style.setProperty('--rvd',el.dataset.rvd+'s')});
  const io=new IntersectionObserver(es=>{es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('vis');io.unobserve(e.target)}})},{rootMargin:'-60px 0px -60px 0px'});
  document.querySelectorAll('.rv,.rv-pop').forEach(el=>io.observe(el));
})();
// guestbook rows: drag lifts them (scale + raised z while held); release drops them back
(function(){
  document.querySelectorAll('.rv-pop').forEach(el=>{
    let sx=0,sy=0,drag=false;
    el.addEventListener('pointerdown',e=>{
      if(e.button)return;
      if(e.target.closest('a,button,input,textarea'))return;
      drag=true;sx=e.clientX;sy=e.clientY;
      el.classList.add('dragging');
      try{el.setPointerCapture(e.pointerId)}catch(_){}
    });
    el.addEventListener('pointermove',e=>{
      if(!drag)return;
      el.style.translate=(e.clientX-sx)+'px '+(e.clientY-sy)+'px';
    });
    function end(){if(!drag)return;drag=false;el.classList.remove('dragging');el.style.translate=''}
    el.addEventListener('pointerup',end);
    el.addEventListener('pointercancel',end);
  });
})();
// floating pill nav on scroll (transparent at top, pill once scrolled) — rAF-throttled,
// elements resolved once instead of per scroll event
(function(){
  const nav=document.querySelector('.nav-in'),hdr=document.querySelector('.site-header');
  let tick=false;
  function apply(){
    tick=false;
    const y=window.scrollY||window.pageYOffset||0;
    // nav starts fully transparent, becomes the pill only after scrolling >24px
    if(nav&&!nav.classList.contains('force-pill'))nav.classList.toggle('scrolled',y>24);
    if(hdr)hdr.classList.toggle('scrolled',y>40);
  }
  addEventListener('scroll',()=>{if(!tick){tick=true;requestAnimationFrame(apply)}},{passive:true});
  apply();   // mid-page reloads skip the scroll event, so paint the state immediately
})();
function fetchTimeout(url,opts,ms){
  const o=Object.assign({},opts||{});
  if(typeof AbortController==='undefined')return fetch(url,o);
  const ctrl=new AbortController();o.signal=ctrl.signal;
  const t=setTimeout(()=>ctrl.abort(),ms||10000);
  return fetch(url,o).finally(()=>clearTimeout(t));
}
async function copyText(text){
  if(!text)return false;
  try{
    if(navigator.clipboard&&window.isSecureContext){await navigator.clipboard.writeText(text);return true;}
  }catch(e){}
  try{
    const ta=document.createElement('textarea');
    ta.value=text;ta.setAttribute('readonly','');ta.style.position='fixed';ta.style.opacity='0';
    document.body.append(ta);ta.select();
    const ok=document.execCommand('copy');ta.remove();
    return !!ok;
  }catch(e){return false;}
}
const ACCENTS=[['Lime','#d4fd73'],['Mint','#6ee7b7'],['Sky','#7dd3fc'],['Violet','#c4b5fd'],['Pink','#f9a8d4'],['Peach','#fdba74'],['Sun','#fde047']];
function paintSwatches(){
  const box=document.getElementById('swatches');if(!box||box.children.length)return;
  let cur='#d4fd73';
  try{cur=(localStorage.getItem('acc')||'#d4fd73').toLowerCase()}catch(e){}
  if(!ACCENTS.some(a=>a[1].toLowerCase()===cur)){cur='#d4fd73';try{localStorage.setItem('acc',cur)}catch(e){}}
  ACCENTS.forEach(([n,h])=>{
    const b=document.createElement('button');
    b.className='sw'+(cur.toLowerCase()===h?' on':'');b.style.background=h;b.title=n;
    b.innerHTML=cur.toLowerCase()===h?'<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#141205" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12.5l5 5L20 6.5"/></svg>':'';
    b.onclick=e=>{e.stopPropagation();setAccent(n,h)};
    box.appendChild(b);
  });
  const saved=ACCENTS.find(a=>a[1].toLowerCase()===cur);
  const tn=document.getElementById('themeName');
  if(saved&&tn){tn.textContent=saved[0]}
}
function setAccent(n,h){
  h=(h||'#d4fd73').toLowerCase();
  document.documentElement.style.setProperty('--acc',h);
  try{localStorage.setItem('acc',h)}catch(e){}
  document.dispatchEvent(new CustomEvent('accentchange',{detail:h}));
  const tn=document.getElementById('themeName');if(tn)tn.textContent=n;
  paintSwatchesRefresh(h);
}
function paintSwatchesRefresh(h){
  h=(h||'').toLowerCase();
  document.querySelectorAll('#swatches .sw').forEach(s=>{
    const sh=s.style.background,match=sh.toLowerCase()===h||rgb2hex(sh).toLowerCase()===h;
    s.classList.toggle('on',match);
    s.innerHTML=match?'<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#141205" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12.5l5 5L20 6.5"/></svg>':'';
  });
}
function rgb2hex(v){const m=v.match(/\d+/g);if(!m||m.length<3)return v;return'#'+m.slice(0,3).map(x=>(+x).toString(16).padStart(2,'0')).join('')}
function toggleTheme(e){if(e)e.stopPropagation();const p=document.getElementById('themePop');if(!p)return;paintSwatches();p.classList.toggle('open')}
document.addEventListener('click',e=>{const p=document.getElementById('themePop');if(p&&p.classList.contains('open')&&!e.target.closest('.theme-wrap'))p.classList.remove('open')});
// On load apply the saved color immediately —
// validate, apply, and update the picker label (no waiting for the picker to open)
(function(){
  try{
    let h=(localStorage.getItem('acc')||'#d4fd73').toLowerCase();
    if(!ACCENTS.some(a=>a[1].toLowerCase()===h)){h='#d4fd73';try{localStorage.setItem('acc',h)}catch(e){}}
    document.documentElement.style.setProperty('--acc',h);
    const found=ACCENTS.find(a=>a[1].toLowerCase()===h);
    if(found){const tn=document.getElementById('themeName');if(tn)tn.textContent=found[0]}
  }catch(e){}
})();
// nav mobile: pill also shows when the menu opens (e||a)
function toggleNav(){
  const l=document.getElementById('navLinks');if(!l)return;
  l.classList.toggle('open');
  const nav=document.querySelector('.nav-in');if(!nav)return;
  if(l.classList.contains('open')){nav.classList.add('scrolled');nav.classList.add('force-pill')}
  else{nav.classList.remove('force-pill');nav.classList.toggle('scrolled',(window.scrollY||0)>24)}
}
// ---- active-section nav pill ----
// IO rootMargin "-45% 0px -50% 0px" (center band of viewport) over #top + every nav target;
// sliding pill bg-white/[.07] behind the active link (spring feel via the same ease curve on left/width)
(function(){
  const list=document.querySelector('.links');
  if(!list)return;
  const links=[].slice.call(list.querySelectorAll('a[href^="#"]'));
  if(!links.length)return;
  // sliding pill element (behind the link text)
  const pill=document.createElement('span');
  pill.className='nav-pill';
  list.appendChild(pill);
  // map href -> link el, and section ids from href (About->about, Work->projects, ...)
  const byId={};
  links.forEach(a=>{byId[a.getAttribute('href').slice(1)]=a});
  const setId=Object.keys(byId);
  let active=null;
  function place(a){
    active=a;
    const r=a.getBoundingClientRect(),lr=list.getBoundingClientRect();
    pill.style.left=(r.left-lr.left)+'px';
    pill.style.width=r.width+'px';
    pill.classList.add('show');
  }
  function clear(){
    active=null;
    links.forEach(a=>a.classList.remove('on'));
    pill.classList.remove('show');
  }
  function paint(){
    // "top" is observed too — active top means no link matches, so the pill is hidden
    if(!active||active.getAttribute('href')==='#top'){clear();return}
    links.forEach(a=>a.classList.toggle('on',a===active));
    place(active);
  }
  const io=new IntersectionObserver(es=>{
    es.forEach(e=>{if(e.isIntersecting)active=byId[e.target.id]||null});
    paint();
  },{rootMargin:'-45% 0px -50% 0px'});              // center viewport band
  // top hero + every section (["top", ...sections])
  ['top'].concat(setId).forEach(id=>{const el=document.getElementById(id);if(el)io.observe(el)});
  // reposition on resize (pill is pixel-positioned); also re-place after fonts/layout settle
  addEventListener('resize',()=>{if(active)place(active)},{passive:true});
  addEventListener('load',()=>{if(active)place(active)});
  paint();
})();
// skills: accordion (one row at a time) + hover a word for its card, click to pin it.
// Reference hover states: only the hovered/pinned word stays accent; every sibling dims to
// stone-700 and the separators go stone-800. The card enters at .92 scale / -2deg, follows the
// pointer on a 1000/100 spring (420/36/.6 on touch), and swaps its body with a .15s y-shift.
(function(){
  const rows=[...document.querySelectorAll('#about .sk-row')];
  const words=[...document.querySelectorAll('#about .sk-word')];
  const wordBoxes=[...document.querySelectorAll('#about .sk-words')];
  rows.forEach(r=>{
    const b=r.querySelector('.sk-head-btn');if(!b)return;
    b.addEventListener('click',()=>{
      const was=r.classList.contains('open');
      rows.forEach(o=>{o.classList.remove('open');o.querySelector('.sk-head-btn')?.setAttribute('aria-expanded','false')});
      if(!was){r.classList.add('open');b.setAttribute('aria-expanded','true')}
      guard();
    });
  });
  const card=document.getElementById('skCard'), src=document.getElementById('skCardData');
  if(!card||!src)return;
  let data=null;
  try{data=JSON.parse(src.textContent)}catch(e){return}
  if(!data)return;
  // .sk-body clips (overflow:hidden + max-height) and the reveal writes a transform, so the
  // card cannot live under the word. It is portalled to <body> and positioned from the pointer.
  document.body.appendChild(card);
  const body=card.querySelector('.sk-card-body');
  if(!body)return;
  const title=card.querySelector('.sk-card-title'), note=card.querySelector('.sk-card-note'), shots=card.querySelector('.sk-card-shots');
  const OFF=22, EDGE=12;
  const fine=matchMedia('(hover: hover) and (pointer: fine)').matches;
  const SP=fine?MOTION.skill.fine:MOTION.skill.touch;
  const reduce=matchMedia('(prefers-reduced-motion: reduce)').matches;
  const sx=spring(SP.k,SP.c,SP.m), sy=spring(SP.k,SP.c,SP.m);
  let pinned=null, hovered=null, shown=null, hideT=0, closeT=0, bodySeq=0;
  let raf=0,last=0,px=-999,py=-999;

  function active(){ return hovered||pinned }
  function sync(){
    const a=active();
    wordBoxes.forEach(b=>b.classList.toggle('is-active',!!a));
    words.forEach(w=>{
      const on=w===pinned;
      w.classList.toggle('on',on);
      w.setAttribute('aria-expanded',on?'true':'false');
    });
  }
  function render(word){
    const d=data[word]; if(!d)return false;
    title.textContent=word; note.textContent=d.note||'';
    shots.textContent='';
    (d.shots||[]).forEach(s=>{
      const box=document.createElement('div'); box.className='sk-card-shot';
      const live=typeof s.u==='string'&&/^https?:/i.test(s.u);
      const frame=document.createElement(live?'a':'div');
      frame.className='sk-card-frame';
      if(live){frame.href=s.u;frame.target='_blank';frame.rel='noopener'}
      const img=document.createElement('img'); img.src=s.i; img.alt=s.t+' screenshot'; img.loading='lazy'; img.decoding='async';
      frame.append(img);
      const lab=document.createElement('p'); lab.className='sk-card-label'; lab.textContent=s.t;
      box.append(frame,lab); shots.append(box);
    });
    return true;
  }
  function write(){ card.style.translate=sx.x.toFixed(2)+'px '+sy.x.toFixed(2)+'px' }
  function frame(now){
    if(!last)last=now;
    const dt=Math.min((now-last)/1000,.033); last=now;
    const dx=sx.step(dt), dy=sy.step(dt);
    write();
    if(dx&&dy){last=0;raf=0;write();return}
    raf=requestAnimationFrame(frame);
  }
  function target(x,y){
    const w=card.offsetWidth||288, h=card.offsetHeight||190;
    const tx=x+OFF+w>innerWidth?x-OFF-w:x+OFF;
    const ty=y+OFF+h>innerHeight?y-OFF-h:y+OFF;
    return {
      x:Math.max(EDGE,Math.min(tx,innerWidth-w-EDGE)),
      y:Math.max(EDGE,Math.min(ty,innerHeight-h-EDGE))
    };
  }
  function moveTo(x,y,jump){
    const t=target(x,y);
    if(jump||px===-999){
      sx.to(t.x);sy.to(t.y);sx.snap();sy.snap();write();
    }else{
      sx.to(t.x);sy.to(t.y);
      if(!raf){last=0;raf=requestAnimationFrame(frame)}
    }
    px=x;py=y;
  }
  function placeWord(w,jump){ const r=w.getBoundingClientRect(); moveTo(r.left+r.width/2,r.top+r.height/2,jump) }
  function openCard(){
    if(closeT){clearTimeout(closeT);closeT=0}
    card.classList.remove('closing');
    card.classList.add('open');
    card.setAttribute('aria-hidden','false');
  }
  function closeCard(){
    if(closeT){clearTimeout(closeT);closeT=0}
    card.classList.remove('open');
    card.classList.add('closing');
    card.setAttribute('aria-hidden','true');
    body.getAnimations().forEach(a=>a.cancel());
    bodySeq++;
    if(reduce){card.classList.remove('closing');return}
    closeT=setTimeout(()=>{closeT=0;if(!card.classList.contains('open'))card.classList.remove('closing')},230);
  }
  function swapBody(word){
    const seq=++bodySeq;
    if(reduce||!card.classList.contains('open')){render(word);return}
    body.getAnimations().forEach(a=>a.cancel());
    const out=body.animate([
      {opacity:1,transform:'translateY(0)'},
      {opacity:0,transform:'translateY(-4px)'}
    ],{duration:150,easing:'cubic-bezier(.22,1,.36,1)',fill:'forwards'});
    out.onfinish=()=>{
      if(seq!==bodySeq)return;
      out.cancel();
      render(word);
      const inn=body.animate([
        {opacity:0,transform:'translateY(4px)'},
        {opacity:1,transform:'translateY(0)'}
      ],{duration:150,easing:'cubic-bezier(.22,1,.36,1)'});
      inn.onfinish=()=>{if(seq===bodySeq)inn.cancel()};
    };
  }
  function show(w,e){
    const word=w.dataset.tech;
    hovered=w; sync();
    if(!data[word])return;
    const isOpen=card.classList.contains('open');
    if(!isOpen){
      if(!render(word))return;
      shown=w; openCard();
    }else if(shown!==w){
      shown=w; swapBody(word);
    }
    w.setAttribute('aria-describedby','skCard');
    if(e&&e.pointerType==='mouse')moveTo(e.clientX,e.clientY,!isOpen||px===-999);
    else placeWord(w,!isOpen||px===-999);
  }
  function hide(){
    if(!card.classList.contains('open')&&!card.classList.contains('closing'))return;
    if(shown)shown.removeAttribute('aria-describedby');
    shown=null;
    closeCard();
  }
  function leave(){ if(hideT)clearTimeout(hideT); hideT=setTimeout(()=>{hideT=0;if(!pinned)hide()},120) }
  // a pinned word whose row just closed is gone; drop the pin with it
  function guard(){
    if(shown&&!shown.getClientRects().length){pinned=null;hovered=null;sync();hide()}
    else if(pinned&&!pinned.getClientRects().length){pinned=null;sync()}
  }
  addEventListener('scroll',guard,{passive:true});
  addEventListener('resize',guard);

  words.forEach(w=>{
    w.addEventListener('pointerenter',e=>{
      if(e.pointerType!=='mouse')return;
      if(hideT){clearTimeout(hideT);hideT=0}
      show(w,e);
    });
    w.addEventListener('focus',()=>{if(hideT){clearTimeout(hideT);hideT=0}show(w)});
    w.addEventListener('blur',()=>{
      if(hovered===w)hovered=null;
      sync();
      if(w!==pinned)leave();
    });
    w.addEventListener('click',()=>{
      const t=w.dataset.tech;
      if(!data[t])return;
      const wasPinned=pinned===w;
      pinned=wasPinned?null:w;
      hovered=w; sync();
      if(pinned){
        const isOpen=card.classList.contains('open');
        if(!isOpen){render(t);shown=w;openCard();placeWord(w,!isOpen||px===-999)}
        else if(shown!==w){shown=w;swapBody(t)}
        w.setAttribute('aria-describedby','skCard');
      }
    });
  });
  const region=document.querySelector('#about .sk');
  if(region)region.addEventListener('pointermove',e=>{
    if(e.pointerType!=='mouse'||!shown)return;
    moveTo(e.clientX,e.clientY,false);
  });
  const rowsWrap=document.querySelector('#about .sk-rows');
  if(rowsWrap)rowsWrap.addEventListener('pointerleave',e=>{
    if(card.contains(e.relatedTarget))return;
    if(hovered){hovered=null;sync()}
    if(pinned){
      if(shown!==pinned){
        shown=pinned;
        if(card.classList.contains('open'))swapBody(pinned.dataset.tech);
        else{render(pinned.dataset.tech);openCard()}
      }
    }else leave();
  });
  // hover-intent: crossing from the word onto the card keeps it open so the shot is clickable
  card.addEventListener('pointerenter',()=>{if(hideT){clearTimeout(hideT);hideT=0}});
  card.addEventListener('pointerleave',e=>{
    if(e.relatedTarget&&e.relatedTarget.closest&&e.relatedTarget.closest('.sk-word'))return;
    if(hovered){hovered=null;sync()}
    if(pinned){
      if(shown!==pinned){
        shown=pinned;
        if(card.classList.contains('open'))swapBody(pinned.dataset.tech);
      }
    }else leave();
  });
})();
// feature cards: spotlight glow follows the cursor; tilt is a spring, and only on a wide fine pointer
(function(){
  const tilt=4, P=MOTION.spot, reduce=matchMedia('(prefers-reduced-motion: reduce)').matches;
  const MQ_LG=matchMedia('(min-width: 1024px)'), MQ_FINE=matchMedia('(pointer: fine)');
  const canTilt=()=>!reduce&&MQ_LG.matches&&MQ_FINE.matches&&!(window.__perf&&window.__perf.lowEnd);
  document.querySelectorAll('.spot').forEach(el=>{
    const sx=spring(P.k,P.c,P.m), sy=spring(P.k,P.c,P.m);
    let raf=0,last=0;
    function frame(now){
      if(!last)last=now;
      const dt=Math.min((now-last)/1000,.033);last=now;
      const done=sx.step(dt)&&sy.step(dt);
      el.style.transform='perspective(1000px) rotateX('+sy.x.toFixed(3)+'deg) rotateY('+sx.x.toFixed(3)+'deg)';
      if(!done){raf=requestAnimationFrame(frame);return}
      last=0;raf=0;
      el.style.transform='perspective(1000px) rotateX('+sy.x+'deg) rotateY('+sx.x+'deg)';
    }
    function start(){if(!raf){last=0;raf=requestAnimationFrame(frame)}}
    el.addEventListener('pointermove',e=>{
      const r=el.getBoundingClientRect();
      const x=e.clientX-r.left,y=e.clientY-r.top;
      el.style.setProperty('--mx',x+'px');
      el.style.setProperty('--my',y+'px');
      if(!canTilt()||e.pointerType!=='mouse')return;
      sy.to(-(y/r.height-.5)*tilt*2);
      sx.to((x/r.width-.5)*tilt*2);
      start();
    });
    el.addEventListener('pointerleave',()=>{
      el.style.setProperty('--mx','-1000px');
      el.style.setProperty('--my','-1000px');
      if(!canTilt())return;
      sy.to(0);sx.to(0);start();
    });
  });
})();
// chips select
document.querySelectorAll('[data-chips]').forEach(box=>{
  const single=box.hasAttribute('data-single');
  box.addEventListener('click',e=>{
    const chip=e.target.closest('.chip');
    if(!chip||!box.contains(chip))return;
    if(single){
      [...box.querySelectorAll('.chip')].forEach(c=>{
        const on=c===chip;
        c.classList.toggle('on',on);
        c.setAttribute('aria-checked',on?'true':'false');
      });
    }else{
      chip.classList.toggle('on');
      chip.setAttribute('aria-pressed',chip.classList.contains('on')?'true':'false');
    }
    syncChips(box);
  });
});
function syncChips(box){
  const v=[...box.querySelectorAll('.chip.on')].map(c=>(c.dataset.value||c.textContent).trim()).filter(Boolean).join(', ');
  const input=document.getElementById(box.dataset.chips);
  if(input)input.value=v;
}
document.querySelectorAll('[data-copy]').forEach(btn=>{
  let t=0;
  btn.addEventListener('click',async()=>{
    const text=btn.dataset.copy||'';
    if(!text)return;
    const ok=await copyText(text);
    if(!ok){
      if(text.indexOf('@')>-1)window.location.href='mailto:'+text;
      else toast('Could not copy — please copy it manually.');
      return;
    }
    btn.classList.add('copied');
    clearTimeout(t);
    t=setTimeout(()=>btn.classList.remove('copied'),1600);
  });
});
(function(){
  const form=document.getElementById('contactForm');
  if(!form)return;
  form.addEventListener('submit',e=>{
    e.preventDefault();
    const data=new FormData(form);
    const get=k=>(data.get(k)||'').toString().trim();
    let subject='Project inquiry'+(get('name')?' \u2014 '+get('name'):'');
    let body=[
      ['Name',get('name')],['Email',get('email')],['Company',get('company')],
      ['Need',get('need')],['Budget',get('budget')],['Project',get('message')]
    ].filter(([,v])=>v).map(([k,v])=>k+': '+v).join('\n');
    let truncated=false;
    if(subject.length>150){subject=subject.slice(0,149)+'\u2026';truncated=true}
    if(body.length>1500){body=body.slice(0,1500)+'\n\u2026';truncated=true}
    const href='mailto:'+(form.dataset.mailto||'')+
      '?subject='+encodeURIComponent(subject)+
      '&body='+encodeURIComponent(body);
    if(truncated){
      toast('Your message was shortened to fit the email link.');
      setTimeout(()=>{window.location.href=href},400);
    }else{
      window.location.href=href;
    }
  });
})();
// toolkit: free pointer drag; "Tidy up" drops every chip back into place
function tidyUp(){
  const box=document.getElementById('toolkit');if(!box)return;
  const ul=box.querySelector('.kit-chips')||box;
  [...ul.children].forEach(n=>{
    if(n._kitRaf){cancelAnimationFrame(n._kitRaf);n._kitRaf=0}
    n.classList.remove('dragging');
    n.style.setProperty('--tx','0px');
    n.style.setProperty('--ty','0px');
    n.style.animation='none';
    void n.offsetWidth;
    n.style.removeProperty('animation');
  });
  const btn=document.querySelector('.kit-tidy');
  if(btn){btn.classList.remove('on');btn.setAttribute('aria-hidden','true');btn.tabIndex=-1}
}
(function(){
  const box=document.getElementById('toolkit');if(!box)return;
  const ul=box.querySelector('.kit-chips')||box;
  const btn=document.querySelector('.kit-tidy');
  const reduce=matchMedia('(prefers-reduced-motion: reduce)').matches;
  box.querySelectorAll('.tool').forEach(chip=>{
    let sx=0,sy=0,ox=0,oy=0,active=false,moved=false,minX=0,maxX=0,minY=0,maxY=0;
    let tx=0,ty=0,vx=0,vy=0,last=0;
    function setXY(x,y){tx=x;ty=y;chip.style.setProperty('--tx',x+'px');chip.style.setProperty('--ty',y+'px')}
    function frame(now){
      if(!last)last=now;
      const dt=Math.min((now-last)/1000,.033);last=now;
      vx+=(-300*(tx-ox)-18*vx)*dt;tx+=vx*dt;
      vy+=(-300*(ty-oy)-18*vy)*dt;ty+=vy*dt;
      setXY(tx,ty);
      if(Math.abs(vx)>.05||Math.abs(tx-ox)>.05||Math.abs(vy)>.05||Math.abs(ty-oy)>.05){chip._kitRaf=requestAnimationFrame(frame);return}
      tx=ox;ty=oy;vx=vy=0;last=0;chip._kitRaf=0;setXY(tx,ty);
    }
    chip.addEventListener('pointerdown',e=>{
      if(e.button!==0)return;
      active=true;moved=false;sx=e.clientX;sy=e.clientY;
      if(chip._kitRaf){cancelAnimationFrame(chip._kitRaf);chip._kitRaf=0}
      const r=chip.getBoundingClientRect(),a=box.getBoundingClientRect();
      minX=a.left-r.left;maxX=a.right-r.right;
      minY=a.top-r.top;maxY=a.bottom-r.bottom;
      ox=parseFloat(getComputedStyle(chip).getPropertyValue('--tx'))||0;
      oy=parseFloat(getComputedStyle(chip).getPropertyValue('--ty'))||0;
      tx=ox;ty=oy;
      chip.setPointerCapture(e.pointerId);
      chip.classList.add('dragging');
    });
    chip.addEventListener('pointermove',e=>{
      if(!active)return;
      const dx=e.clientX-sx,dy=e.clientY-sy;
      if(!moved&&(Math.abs(dx)>3||Math.abs(dy)>3)){moved=true;if(btn){btn.classList.add('on');btn.setAttribute('aria-hidden','false');btn.tabIndex=0}}
      const el=.15;
      let ax=dx,ay=dy;
      if(ax<minX)ax=minX+(ax-minX)*el;else if(ax>maxX)ax=maxX+(ax-maxX)*el;
      if(ay<minY)ay=minY+(ay-minY)*el;else if(ay>maxY)ay=maxY+(ay-maxY)*el;
      setXY(ox+ax,oy+ay);
    });
    const end=()=>{
      if(!active)return;
      active=false;
      chip.classList.remove('dragging');
      const cx=Math.max(minX,Math.min(maxX,tx-ox));
      const cy=Math.max(minY,Math.min(maxY,ty-oy));
      if(reduce){setXY(ox+cx,oy+cy);return}
      ox+=cx;oy+=cy;last=0;
      if(!chip._kitRaf)chip._kitRaf=requestAnimationFrame(frame);
    };
    chip.addEventListener('pointerup',end);
    chip.addEventListener('pointercancel',end);
  });
})();
// terminal: quick commands or free typing, output appended like a shell
(function(){
  const term=document.getElementById('term');if(!term)return;
  const body=document.getElementById('termBody');
  const bar=term.querySelector('.term-bar');
  let data={};try{data=JSON.parse(term.dataset.term||'{}')}catch(e){}
  const out=data.out||{};
  const prompt=String(data.prompt||'~')+' ';
  const reduce=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const esc=s=>String(s).replace(/[&<>]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]));
  const push=(cls,html)=>{const n=document.createElement('div');n.className=cls;n.innerHTML=html;if(row)body.insertBefore(n,row);else body.appendChild(n);body.scrollTop=body.scrollHeight;return n};
  const outLines=ls=>(Array.isArray(ls)?ls:[ls]).forEach((l,i)=>{
    const n=push('term-line term-out',esc(l));
    if(!reduce&&n.animate)n.animate([{opacity:0,transform:'translateY(4px)'},{opacity:1,transform:'none'}],{duration:320,delay:Math.min(i*60,600),easing:'cubic-bezier(.22,1,.36,1)',fill:'backwards'});
  });
  let row=null,input=null;
  function ensureInput(){
    if(row)return input;
    row=document.createElement('div');row.className='term-line term-inrow';
    row.innerHTML='<span class="term-prompt">'+esc(prompt)+'</span>';
    input=document.createElement('input');input.className='term-input';input.type='text';input.spellcheck=false;input.autocomplete='off';input.setAttribute('aria-label','Terminal input');
    input.addEventListener('keydown',e=>{if(e.key==='Enter'){const v=input.value;input.value='';if(v.trim())run(v.trim())}});
    row.appendChild(input);body.appendChild(row);body.scrollTop=body.scrollHeight;
    return input;
  }
  function execute(cmd){
    const c=cmd.toLowerCase().trim();
    if(c==='clear'){body.innerHTML='';row=null;input=null;ensureInput();input.focus();return}
    if(Object.prototype.hasOwnProperty.call(out,c))outLines(out[c]);else outLines('zsh: command not found: '+c);
    ensureInput();input.focus();
  }
  function run(cmd){
    push('term-line','<span class="term-prompt">'+esc(prompt)+'</span><span class="term-cmd">'+esc(cmd)+'</span>');
    execute(cmd);
  }
  // Command buttons type the command out, then reveal the output line by line.
  function runAnimated(cmd){
    const line=push('term-line','<span class="term-prompt">'+esc(prompt)+'</span><span class="term-cmd"></span>');
    const span=line.querySelector('.term-cmd');
    if(reduce||!span){if(span)span.textContent=cmd;execute(cmd);return}
    let k=0;
    const t=setInterval(()=>{
      span.textContent=cmd.slice(0,++k);body.scrollTop=body.scrollHeight;
      if(k>=cmd.length){clearInterval(t);setTimeout(()=>execute(cmd),140)}
    },45);
  }
  bar&&bar.querySelectorAll('.term-btn').forEach(b=>b.addEventListener('click',()=>runAnimated(b.dataset.cmd||'')));
  body.addEventListener('click',()=>{ensureInput();input&&input.focus()});
  // Stay empty until the visitor clicks a command — nothing auto-runs.
})();
// projects scrollytelling: the article in view drives the sticky preview + tracker
(function(){
  const list=document.querySelector('.work-list');if(!list)return;
  const items=[].slice.call(list.querySelectorAll('.work-item'));
  if(!items.length)return;
  const shots=[].slice.call(document.querySelectorAll('.work-preview .shot'));
  const phones=[].slice.call(document.querySelectorAll('.work-preview .phone-shot'));
  const tabs=[].slice.call(document.querySelectorAll('.work-preview .tab'));
  const urlEl=document.querySelector('.work-preview .url-text');
  const domains=shots.map(s=>s.dataset.domain||'');
  const reduce=matchMedia('(prefers-reduced-motion: reduce)').matches;
  // cards fade in .06s apart, in list order
  items.forEach((el,k)=>el.style.setProperty('--rvd',(k*0.06).toFixed(2)+'s'));
  // tracker fill is a spring, not a CSS transition — one rAF drives every bar
  const P=MOTION.tab,fills=tabs.map(t=>t.querySelector('.fill'));
  const at=Math.max(0,tabs.findIndex(t=>t.classList.contains('on')));
  const sp=fills.map((f,k)=>{const s=spring(P.k,P.c,P.m);s.to(k===at?1:0);s.snap();if(f)f.style.transform='scaleX('+s.x+')';return s});
  let tabRaf=0,tabLast=0;
  function tabFrame(now){
    const dt=Math.min((now-tabLast)/1000,.033);tabLast=now;
    let done=true;
    fills.forEach((f,k)=>{if(!sp[k].step(dt))done=false;if(f)f.style.transform='scaleX('+sp[k].x.toFixed(4)+')';});
    if(done){tabRaf=0;return}
    tabRaf=requestAnimationFrame(tabFrame);
  }
  function chaseTab(i){
    if(!fills.length)return;
    sp.forEach((s,k)=>{s.to(k===i?1:0);if(reduce)s.snap();});
    if(reduce){fills.forEach((f,k)=>{if(f)f.style.transform='scaleX('+(k===i?1:0)+')'});return}
    if(!tabRaf){tabLast=performance.now();tabRaf=requestAnimationFrame(tabFrame)}
  }
  // the address chip arrives from below and leaves upward, .25s end to end
  const U=MOTION.url,half=U.dur*500;
  function swapUrl(txt){
    if(!urlEl||!txt||txt===urlEl.textContent)return;
    if(reduce||!urlEl.animate){urlEl.textContent=txt;return}
    urlEl.animate([{transform:'translateY(0)',opacity:1},{transform:'translateY(-'+U.y+'px)',opacity:0}],{duration:half,easing:'cubic-bezier(.22,1,.36,1)'})
      .finished.then(()=>{urlEl.textContent=txt;
        urlEl.animate([{transform:'translateY('+U.y+'px)',opacity:0},{transform:'translateY(0)',opacity:1}],{duration:half,easing:'cubic-bezier(.22,1,.36,1)'});},()=>{});
  }
  let cur=-1;
  function go(i){
    if(i===cur||i<0||i>=items.length)return;
    cur=i;
    items.forEach((el,k)=>el.classList.toggle('on',k===i));
    shots.forEach((el,k)=>el.classList.toggle('on',k===i));
    phones.forEach((el,k)=>el.classList.toggle('on',k===i));
    tabs.forEach((el,k)=>{el.classList.toggle('on',k===i);el.setAttribute('aria-current',k===i?'true':'false')});
    chaseTab(i);swapUrl(domains[i]);
  }
  const io=new IntersectionObserver(es=>{
    es.forEach(e=>{if(e.isIntersecting)go(items.indexOf(e.target))});
  },{rootMargin:'-45% 0px -50% 0px'});
  items.forEach(el=>io.observe(el));
  tabs.forEach(t=>t.addEventListener('click',()=>{
    const el=items[+t.dataset.index];if(!el)return;
    const y=el.getBoundingClientRect().top+window.scrollY-80;
    const l=window.lenis;
    l&&l.scrollTo?l.scrollTo(y,{duration:0.6}):window.scrollTo({top:y,behavior:'smooth'});
  }));
})();
// work marquee — pause on hover (same pattern as hero marquee)
(function(){
  const mq=document.getElementById('workMarquee');
  if(!mq)return;
  const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
  if(reduced)return;
  mq.addEventListener('mouseenter',()=>{mq.style.animationPlayState='paused'});
  mq.addEventListener('mouseleave',()=>{mq.style.animationPlayState='running'});
})();
// command palette:
// groups Navigate/Projects/Actions/Accent color/Elsewhere (a group shows only when it has a match),
// query filter over label+keywords+group, ↑↓ + hover index + scrollIntoView{block:'nearest'},
// Enter/Escape, pick = close then run after 120ms, toast 1800ms,
// open = focus input + lenis.stop + body lock, Ctrl/Cmd+K toggle, "/" open, window "open-command-palette" event.
const OPEN_PAL_EVENT='open-command-palette';
let palIdx=0, palToastT=0;
function palOpts(){return [...document.querySelectorAll('#palList a')].filter(a=>a.style.display!=='none');}
function palPaint(){
  const items=palOpts();
  if(palIdx>=items.length)palIdx=Math.max(0,items.length-1);
  if(palIdx<0)palIdx=0;
  items.forEach((a,i)=>a.classList.toggle('act',i===palIdx));
  const act=items[palIdx];
  if(act)act.scrollIntoView({block:'nearest'});
}
function palToast(msg){
  const t=document.getElementById('palToast');if(!t)return;
  t.textContent=msg;t.classList.add('show');
  clearTimeout(palToastT);palToastT=setTimeout(()=>t.classList.remove('show'),1800);   // toast 1800ms
}
function foundSecrets(){
  const all=(window.PAL&&window.PAL.secrets)||[];
  try{const g=JSON.parse(localStorage.getItem('edsiel-secrets')||'[]');return Array.isArray(g)?g.filter(x=>all.indexOf(x)>-1).length:0}catch(e){return 0}
}
function runPalAct(it){
  if(it.act==='copy-email'){
    const email=(window.PAL&&window.PAL.email)||'';
    copyText(email).then(ok=>{if(ok)palToast('Email copied');else window.location.href='mailto:'+email});
  }else if(it.act==='send-email'){
    window.location.href='mailto:'+((window.PAL&&window.PAL.email)||'');
  }else if(it.act==='sound'){
    toggleSound();palToast(soundOn?'Sounds on \uD83D\uDD0A':'Sounds off');
  }else if(it.act==='confetti'){
    canvasBurst(innerWidth/2,innerHeight/3,150);
  }else if(it.act==='secrets'){
    const total=((window.PAL&&window.PAL.secrets)||[]).length||5, found=foundSecrets();
    palToast(found===total?'All secrets found \uD83C\uDFC6':found+'/'+total+' secrets found. Try `secrets` in the terminal for hints');
  }else if(it.act==='accent'){
    setAccent(it.accent,it.hex);palToast('Accent set to '+it.accent);
  }
}
function buildPalette(){
  const view=document.getElementById('palList');if(!view)return;
  const D=window.PAL||{},IC=window.PAL_ICONS||{};
  const svg=n=>IC[n]||'';
  const groups=['Navigate','Projects','Actions','Accent color','Elsewhere'];
  let raw=[];
  (D.nav||[]).forEach(s=>raw.push({group:'Navigate',label:s.label,icon:'hash',keys:s.keys||s.id,href:(D.home||'')+'#'+s.id}));
  (D.projects||[]).forEach(p=>raw.push({group:'Projects',label:p.title,hint:p.year,icon:'filetext',keys:((p.tags||'')+' '+(p.year||'')).toLowerCase(),href:p.case||((D.home||'')+'#projects')}));
  raw.push({group:'Actions',label:'Copy email address',hint:D.email||'',icon:'copy',keys:'mail contact',act:'copy-email'});
  raw.push({group:'Actions',label:'Send an email',icon:'send',keys:'mail contact hire',act:'send-email'});
  raw.push({group:'Actions',label:'Toggle sound effects',icon:'volume',keys:'audio sfx mute unmute sounds',act:'sound'});
  raw.push({group:'Actions',label:'Throw confetti',icon:'spark',keys:'party celebrate fun surprise',act:'confetti'});
  raw.push({group:'Actions',label:'Secret hunt progress',hint:((D.secrets||[]).length||5)+' hidden',icon:'award',keys:'easter egg secret hidden konami',act:'secrets'});
  ACCENTS.forEach(([n,h])=>raw.push({group:'Accent color',label:n+' accent',icon:'palette',keys:'theme color colour accent personalize',act:'accent',accent:n,hex:h}));
  (D.socials||[]).forEach(s=>raw.push({group:'Elsewhere',label:s.name,icon:s.icon||'arrow',keys:'social link',href:s.href,ext:true}));
  view.innerHTML='';
  const empty=document.createElement('p');empty.className='pal-empty';empty.hidden=true;empty.innerHTML='Nothing matches \u201C<span></span>\u201D.';view.appendChild(empty);
  groups.forEach(g=>{
    const list=raw.filter(x=>x.group===g);if(!list.length)return;
    const head=document.createElement('p');head.className='pal-group';head.textContent=g;view.appendChild(head);
    list.forEach(it=>{
      const a=document.createElement('a');a.className='pal-item';a.setAttribute('role','option');
      if(it.href){a.href=it.href;if(it.ext){a.target='_blank';a.rel='noopener noreferrer'}}
      else a.href='#';
      a.innerHTML=svg(it.icon)+'<span></span>'+(it.hint?'<em></em>':'')+svg('corner');
      a.querySelector('span').textContent=it.label;
      if(it.hint)a.querySelector('em').textContent=it.hint;
      a.dataset.t=(it.label+' '+(it.keys||'')+' '+it.group).toLowerCase();
      if(it.act)a.dataset.act=it.act;
      a.addEventListener('mousemove',()=>{palIdx=palOpts().indexOf(a);palPaint()});   // hover follows the cursor
      a.addEventListener('click',e=>{
        if(it.act){e.preventDefault();palClose();setTimeout(()=>runPalAct(it),120)}
        else palClose();
      });
      view.appendChild(a);
    });
  });
}
buildPalette();
function palLock(on){try{if(on){if(window.lenis&&window.lenis.stop)window.lenis.stop();document.body.style.overflow='hidden';}else{if(window.lenis&&window.lenis.start)window.lenis.start();document.body.style.overflow='';}}catch(e){}}
function palOpen(){const p=document.getElementById('pal');p.classList.remove('closing');p.classList.add('open');palLock(true);const i=document.getElementById('palInput');i.value='';palFilter('');i.focus();requestAnimationFrame(()=>i.focus());setTimeout(()=>{if(document.getElementById('pal').classList.contains('open'))i.focus();},60);}
function palClose(){const p=document.getElementById('pal');if(!p.classList.contains('open')||p.classList.contains('closing'))return;p.classList.add('closing');palLock(false);setTimeout(()=>{p.classList.remove('open','closing');},150);}
function palPick(){
  const a=palOpts()[palIdx];if(!a)return;
  palClose();setTimeout(()=>a.click(),120);   // close then run after 120ms
}
function palKey(e){
  if(e.key==='Escape'){e.preventDefault();palClose();}
  else if(e.key==='ArrowDown'){e.preventDefault();const n=palOpts().length;palIdx=n?(palIdx+1)%n:0;palPaint();}
  else if(e.key==='ArrowUp'){e.preventDefault();const n=palOpts().length;palIdx=n?(palIdx-1+n)%n:0;palPaint();}
  else if(e.key==='Enter'){e.preventDefault();palPick();}
}
addEventListener('keydown',e=>{
  const typing=e.target.matches&&e.target.matches('input,textarea,[contenteditable]');
  if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){e.preventDefault();document.getElementById('pal').classList.contains('open')?palClose():palOpen();}
  else if(e.key==='/'&&!typing&&!document.getElementById('pal').classList.contains('open')){e.preventDefault();palOpen();}
});
addEventListener(OPEN_PAL_EVENT,palOpen);
// like: heart spring (keyed remount), count roll y ±100% .3s,
// canvas confetti count 40 from the button center on like,
// liked = border accent/40 + bg accent/10 + text accent, busy = opacity .6
function paintLiked(liked){
  const b=document.getElementById('likePillTop');
  const labOn=(b&&b.dataset.on)||'You liked this';
  const labOff=(b&&b.dataset.off)||'Like this portfolio';
  if(b){b.classList.toggle('liked',liked);b.setAttribute('aria-pressed',liked?'true':'false');b.setAttribute('aria-label',liked?'Unlike':labOff)}
  const lt=document.getElementById('likeLabelTop');if(lt)lt.textContent=liked?labOn:labOff;
  const gb=document.getElementById('likePillGb');
  if(gb){gb.classList.toggle('liked',liked);gb.setAttribute('aria-pressed',liked?'true':'false');gb.setAttribute('aria-label',liked?'Unlike':labOff)}
  const gl=document.getElementById('likeLabelGb');if(gl)gl.textContent=liked?labOn:labOff;
  const ft=document.getElementById('likePillFoot');
  if(ft){ft.classList.toggle('liked',liked);ft.setAttribute('aria-pressed',liked?'true':'false');ft.setAttribute('aria-label',liked?'Unlike':labOff)}
  const fl=document.getElementById('likeLabelFoot');if(fl)fl.textContent=liked?labOn:labOff;
  try{liked?localStorage.setItem('liked','1'):localStorage.removeItem('liked')}catch(e){}
}
function paintTotal(total){
  const n=document.getElementById('likeNumTop');if(n)n.textContent=total;
  const g=document.getElementById('likeNumGb');if(g)g.textContent=total;
}
// count roll — old value slides up-out, new slides up-in (.3s, tabular-nums)
function rollTotal(wrap,id,to){
  if(!wrap)return;
  const cur=wrap.querySelector('span');if(!cur)return;
  const from=parseInt(cur.textContent||'0',10)||0;
  if(from===to){cur.textContent=to;return}
  if(matchMedia('(prefers-reduced-motion: reduce)').matches){cur.textContent=to;return}
  const nxt=document.createElement('span');nxt.id=id;nxt.textContent=to;nxt.className='roll-new';
  cur.removeAttribute('id');cur.className='roll-old';wrap.append(nxt);
  setTimeout(()=>{cur.remove();nxt.className=''},320);
}
function animTotal(to){
  rollTotal(document.getElementById('likeNumWrap'),'likeNumTop',to);
  rollTotal(document.getElementById('likeNumWrapGb'),'likeNumGb',to);
}
// heart spring retrigger (scale .4 → 1, spring 500/15)
function heartSpring(){
  ['likePillTop','likePillGb','likePillFoot'].forEach(id=>{
    const b=document.getElementById(id);if(!b)return;
    b.classList.remove('pop');void b.offsetWidth;b.classList.add('pop');
    setTimeout(()=>b.classList.remove('pop'),550);
  });
}
// canvas confetti from the button center (speed 4+9r, gravity .28, count param)
function canvasBurst(x,y,count){
  sfx('pop');                                       // play "pop" first, before the reduced-motion guard
  if(matchMedia('(prefers-reduced-motion: reduce)').matches)return;
  let hex=(getComputedStyle(document.documentElement).getPropertyValue('--acc').trim()||'#d4fd73').replace('#','');
  if(hex.length===3)hex=hex.split('').map(c=>c+c).join('');
  const base=[parseInt(hex.slice(0,2),16),parseInt(hex.slice(2,4),16),parseInt(hex.slice(4,6),16)];
  const mix=(k,to)=>'rgb('+base.map(v=>Math.round(v+(to-v)*k)).join(',')+')';
  const pal=['rgb('+base.join(',')+')',mix(.2,0),mix(.4,255),'#f5f5f4','#a8a29e'];
  const cv=document.createElement('canvas');
  cv.setAttribute('aria-hidden','true');
  Object.assign(cv.style,{position:'fixed',inset:'0',width:'100vw',height:'100vh',pointerEvents:'none',zIndex:'10000'});
  document.body.appendChild(cv);
  const ctx=cv.getContext('2d');
  if(!ctx){cv.remove();return}
  const dpr=Math.min(window.devicePixelRatio||1,2),W=window.innerWidth,H=window.innerHeight;
  cv.width=W*dpr;cv.height=H*dpr;ctx.scale(dpr,dpr);
  const n=count||40;
  const parts=Array.from({length:n},()=>{
    const ang=Math.random()*Math.PI*2,sp=4+9*Math.random();
    return{x,y,vx:Math.cos(ang)*sp,vy:Math.sin(ang)*sp-6,size:5+6*Math.random(),rot:Math.random()*Math.PI,vr:(Math.random()-.5)*.4,color:pal[Math.random()*pal.length|0],round:Math.random()<.3};
  });
  let raf=0;
  const g=()=>{
    ctx.clearRect(0,0,W,H);
    let alive=0;
    for(const p of parts){
      p.vy+=.28;p.vx*=.985;p.x+=p.vx;p.y+=p.vy;p.rot+=p.vr;
      if(p.y<H+20)alive++;
      ctx.save();ctx.translate(p.x,p.y);ctx.rotate(p.rot);ctx.fillStyle=p.color;
      if(p.round){ctx.beginPath();ctx.arc(0,0,p.size/2.4,0,2*Math.PI);ctx.fill()}
      else ctx.fillRect(-p.size/2,-p.size/4,p.size,p.size/2);
      ctx.restore();
    }
    if(alive)raf=requestAnimationFrame(g);else cv.remove();
  };
  raf=requestAnimationFrame(g);
  setTimeout(()=>{cancelAnimationFrame(raf);cv.remove()},6000);
}
let liking=false;
async function like(ev){
  if(liking)return;liking=true;
  const btn=(ev&&ev.currentTarget)||document.getElementById('likePillTop');
  if(btn)btn.classList.add('busy');
  try{
    const r=await fetchTimeout('api_like.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'toggle'})},10000);
    let j=null;try{j=await r.json()}catch(e){}
    if(!r.ok||!j||typeof j.total!=='number')throw new Error((j&&j.error)||'Could not like right now — try again shortly.');
    paintLiked(!!j.liked);
    animTotal(j.total);
    heartSpring();
    if(j.liked){sfx('pop');if(btn){const t=btn.getBoundingClientRect();canvasBurst(t.left+t.width/2,t.top+t.height/2,40)}}
  }catch(e){
    toast((e instanceof Error&&e.message)?e.message:'Could not like right now — try again shortly.');
  }finally{liking=false;if(btn)btn.classList.remove('busy')}
}
// sync liked state on load + mount the heart spring (.4 → 1)
(async()=>{try{const r=await fetchTimeout('api_like.php',{},8000);if(!r.ok)throw new Error('status');const j=await r.json();if(typeof j.total!=='number')throw new Error('status');paintTotal(j.total);paintLiked(!!j.liked);heartSpring()}catch{try{paintLiked(localStorage.getItem('liked')==='1')}catch(e){}heartSpring()}})();
// duty flip — automatic on hover only: no click, the badge just swaps its text
function setDuty(on){
  const badge=document.getElementById('dutyBadge'),card=document.getElementById('photoCard');
  if(!badge||!card)return;
  badge.textContent=on?(badge.dataset.on||'ON DUTY'):(badge.dataset.off||'OFF DUTY');
  card.classList.toggle('off',!on);
}
(function(){
  const c=document.getElementById('clock'),cc=document.getElementById('contactClock');
  function tick(){try{const t=new Date().toLocaleTimeString('en-US',{hour:'numeric',minute:'2-digit',timeZone:'Asia/Manila'});if(c)c.textContent=t;if(cc)cc.textContent=t}catch(e){}}
  tick();setInterval(tick,30000);
  const sl=document.getElementById('statusLine');
  if(sl){let L=[];try{L=JSON.parse(sl.dataset.lines||'[]')}catch(e){}
    if(L.length){
      const h=()=>{try{return +new Intl.DateTimeFormat('en-US',{hour:'numeric',hourCycle:'h23',timeZone:'Asia/Manila'}).format(new Date())}catch(e){return new Date().getHours()}};
      const paintSL=()=>{
        const t=L[Math.floor(h()/6)%L.length];
        if(sl.textContent!==t){
          sl.style.transition="opacity 0.3s";
          sl.style.opacity=0;
          setTimeout(()=>{sl.textContent=t;sl.style.opacity=1}, 300);
        }
      };
      paintSL();setInterval(paintSL,60000);
    }
  }
  const pc=document.getElementById('photoCard');
  // 3D tilt on pointer (±7°, spring 150/18) + duty flip on hover/unhover; the glow stays a plain lerp
  if(pc){
    const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches, P=MOTION.tilt;
    const sx=spring(P.k,P.c,P.m), sy=spring(P.k,P.c,P.m);
    let gx=50,gy=50,gcx=50,gcy=50,raf=0,last=0;
    function frame(now){
      if(!last)last=now;
      const dt=Math.min((now-last)/1000,.033);last=now;
      const done=sx.step(dt)&&sy.step(dt);
      gcx+=(gx-gcx)*.25;gcy+=(gy-gcy)*.25;
      pc.style.transform='rotate(3deg) perspective(1000px) rotateX('+sy.x.toFixed(3)+'deg) rotateY('+sx.x.toFixed(3)+'deg)';
      const g=document.getElementById('photoGlow');
      if(g)g.style.background='radial-gradient(60% 50% at '+gcx.toFixed(1)+'% '+gcy.toFixed(1)+'%, rgba(255,255,255,0.18), transparent 70%)';
      if(done){raf=0;last=0;return}   // run until the spring settles; a new pointermove restarts it
      raf=requestAnimationFrame(frame);
    }
    function run(){if(!raf){last=0;raf=requestAnimationFrame(frame)}}
    pc.addEventListener('pointermove',e=>{
      if(reduced||e.pointerType!=='mouse')return;
      const r=pc.getBoundingClientRect();
      const nx=(e.clientX-r.left)/r.width,ny=(e.clientY-r.top)/r.height;
      sx.to((nx-.5)*14);sy.to((.5-ny)*14);gx=nx*100;gy=ny*100;
      run();
    });
    pc.addEventListener('mouseenter',()=>{setDuty(false)});
    pc.addEventListener('mouseleave',()=>{sx.to(0);sy.to(0);run();setDuty(true)});
  }
})();
// ---- hero scroll-fade: two layers, matching the reference's split
// progress = scrollY / hero height (offset ["start start","end start"]);
// content: opacity 1→0 over [0,.7], y 0→−120. decor: opacity 1→.2 over [0,.8], y 0→−120.
// desktop-only; reduced-motion = static.
(function(){
  if(matchMedia('(prefers-reduced-motion: reduce)').matches)return;
  const hero=document.getElementById('top'),inner=hero&&hero.querySelector('.hero-inner');
  const decor=hero&&hero.querySelector('.hero-decor');
  if(!hero||!inner||!decor)return;
  // matchMedia(min-width:1024px): mobile keeps static opacity 1
  const mq=matchMedia('(min-width: 1024px)');
  let active=mq.matches,ticking=false,h=0,last='';
  function measure(){h=hero.offsetHeight||inner.offsetHeight||0}
  function apply(){
    ticking=false;
    if(!active){if(last!==''){[inner,decor].forEach(el=>{el.style.opacity='';el.style.transform=''});last=''}return}
    if(h<=0)return;
    const p=Math.min(1,Math.max(0,(window.scrollY||window.pageYOffset||0)/h));   // progress 0..1 toward the hero end
    const C=MOTION.content,D=MOTION.decor;
    const op=Math.max(0,1-p/C.opRange);                       // content fully gone at .7
    const dop=Math.max(D.opMin,1-(1-D.opMin)*Math.min(1,p/D.opRange));
    const sig=op.toFixed(4)+'|'+dop.toFixed(4);
    if(sig===last)return;                                  // skip redundant writes while scrolling elsewhere
    last=sig;
    inner.style.opacity=op.toFixed(4);
    inner.style.transform='translate3d(0,'+(p*C.y).toFixed(2)+'px,0)';
    decor.style.opacity=dop.toFixed(4);
    decor.style.transform='translate3d(0,'+(p*D.y).toFixed(2)+'px,0)';
  }
  function onScroll(){if(!ticking){ticking=true;requestAnimationFrame(apply)}}
  measure();
  addEventListener('scroll',onScroll,{passive:true});
  addEventListener('resize',function(){measure();last='';onScroll()});
  mq.addEventListener&&mq.addEventListener('change',e=>{active=e.matches;measure();last='';onScroll()});
  apply();
})();
function toast(m,action){const t=document.getElementById('toast');if(!t)return;t.innerHTML='';t.append(document.createTextNode(m));if(action&&action.label){const b=document.createElement('button');b.type='button';b.className='toast-act';b.textContent=action.label;b.onclick=()=>{t.classList.remove('show');if(action.fn)action.fn()};t.append(b)}t.classList.add('show');clearTimeout(t._h);t._h=setTimeout(()=>t.classList.remove('show'),2600)}
// ---- sound effects toggle:
// single speaker button, default OFF (volume-x), click = ON (volume) / OFF.
// No external mp3 — WebAudio blips for UI clicks, saved in localStorage.
let soundOn=false;
try{soundOn=localStorage.getItem('snd')==='1'}catch(e){}
let _ac=null,_lastTap=0;
function _ctx(){
  try{
    const AC=window.AudioContext||window.webkitAudioContext;
    if(!AC)return null;
    if(!_ac)_ac=new AC();
    if(_ac.state==='suspended')_ac.resume();
    return _ac;
  }catch(e){return null}
}
// one oscillator + gain envelope: soft attack (8ms), glide to the target, release over the duration
function tone(o){
  const ctx=_ctx();if(!ctx)return;
  const t0=ctx.currentTime+(o.start||0);
  const osc=ctx.createOscillator(),g=ctx.createGain();
  osc.type=o.type||'sine';
  osc.frequency.setValueAtTime(o.freq,t0);
  if(o.to)osc.frequency.exponentialRampToValueAtTime(o.to,t0+o.dur);
  g.gain.setValueAtTime(0.0001,t0);
  g.gain.exponentialRampToValueAtTime(o.vol||0.05,t0+0.008);
  g.gain.exponentialRampToValueAtTime(0.0001,t0+o.dur);
  osc.connect(g);g.connect(ctx.destination);
  osc.start(t0);osc.stop(t0+o.dur+0.02);
}
// Hand tracking (and other non-gesture code) needs a running AudioContext —
// call this inside the REAL click handler (before any awaits) so autoplay policy allows it
window.warmAudio=function(){try{_ctx()}catch(e){}};
// click feedback: tap on buttons, pop on like, two-note jingle on toggle
function sfx(name){
  if(name!=='on'&&name!=='off'&&!soundOn)return;
  try{
    if(name==='tap'||name==='click'){
      const now=performance.now();
      if(now-_lastTap<45)return;
      _lastTap=now;
    }
    if(name==='tap')tone({freq:1100,to:700,dur:.05,vol:.035});
    else if(name==='click')tone({freq:520,to:340,dur:.04,type:'triangle',vol:.03});
    else if(name==='pop'){tone({freq:260,to:900,dur:.12,type:'triangle',vol:.07});[.06,.11,.17].forEach(function(s,i){tone({freq:1500+350*i+200*Math.random(),start:s,dur:.09,vol:.025})});}
    else if(name==='chime'){tone({freq:1318.5,dur:.5,vol:.05});tone({freq:1975.5,start:.09,dur:.6,vol:.04});}
    else if(name==='on'){tone({freq:660,dur:.08,vol:.05});tone({freq:990,start:.07,dur:.12,vol:.05});}
    else if(name==='off'){tone({freq:990,dur:.08,vol:.04});tone({freq:560,start:.07,dur:.12,vol:.04});}
  }catch(e){}
}
const _SVG_MUTE='<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 4.7a.7.7 0 0 0-1.2-.5L6.4 7.6A1.4 1.4 0 0 1 5.4 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.4a1.4 1.4 0 0 1 1 .4l3.4 3.4a.7.7 0 0 0 1.2-.5z"/><path d="M22 9l-6 6M16 9l6 6"/></svg>';
const _SVG_VOL='<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 4.7a.7.7 0 0 0-1.2-.5L6.4 7.6A1.4 1.4 0 0 1 5.4 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.4a1.4 1.4 0 0 1 1 .4l3.4 3.4a.7.7 0 0 0 1.2-.5z"/><path d="M16 9a5 5 0 0 1 0 6"/><path d="M19.4 18.4a9 9 0 0 0 0-12.7"/></svg>';
function paintSound(){
  const b=document.getElementById('soundBtn');if(!b)return;
  b.classList.toggle('on',soundOn);
  b.setAttribute('aria-pressed',soundOn?'true':'false');
  b.setAttribute('title',soundOn?'Sound on':'Sound off');
  b.setAttribute('aria-label',soundOn?'Turn sound effects off':'Turn sound effects on');
  b.innerHTML=soundOn?_SVG_VOL:_SVG_MUTE;
}
function toggleSound(ev){
  if(ev)ev.stopPropagation();
  soundOn=!soundOn;
  try{soundOn?localStorage.setItem('snd','1'):localStorage.removeItem('snd')}catch(e){}
  paintSound();
  sfx(soundOn?'on':'off');
}
paintSound();
// warm up the AudioContext on the first gesture so the browser doesn't block async sounds (e.g. pop on like)
(function(){
  let warmed=false;
  function warm(){if(warmed)return;warmed=true;_ctx();}
  addEventListener('pointerdown',warm,{once:true,passive:true});
  addEventListener('keydown',warm,{once:true});
})();
// soft tap on every press while ON:
// elements with data-sound="none" (sound toggle, like) are excluded — they have their own pop/on/off.
// pointerdown (capture) so it fires even when opening a new tab (GitHub/FB/LinkedIn);
// click fallback for keyboard (Enter), which has no pointerdown.
function tapEl(e){
  if(!e.target||!e.target.closest)return null;
  if(e.target.closest('[data-sound="none"]'))return 'none';
  const n=e.target.closest('button, a[href], [role="button"], [role="radio"], input[type="checkbox"], label, .chip');
  if(n&&n.disabled)return 'none';
  return n?'tap':'click';
}
// left-button pointerdown: interactive → tap, background → click
document.addEventListener('pointerdown',function(e){
  if(!soundOn||e.button!==0)return;
  const s=tapEl(e);
  if(s&&s!=='none')sfx(s);
},true);
document.addEventListener('click',function(e){
  if(!soundOn||e.detail!==0)return;
  const s=tapEl(e);
  if(s&&s!=='none')sfx(s);
});
// ---- command palette filter — group-aware (hide groups with no match) + empty state ----
function palFilter(q){
  q=(q||'').toLowerCase();
  let visible=0;
  document.querySelectorAll('#palList a').forEach(a=>{
    const t=(a.textContent+' '+(a.dataset.t||'')).toLowerCase();
    const show=!q||t.includes(q);
    a.style.display=show?'':'none';
    if(show)visible++;
  });
  document.querySelectorAll('#palList .pal-group').forEach(g=>{
    let el=g.nextElementSibling,vis=false;
    while(el&&!el.classList.contains('pal-group')){
      if(el.tagName==='A'&&el.style.display!=='none')vis=true;
      el=el.nextElementSibling;
    }
    g.style.display=vis?'':'none';
  });
  const e=document.querySelector('#palList .pal-empty');
  if(e){e.hidden=visible>0;const s=e.querySelector('span');if(s)s.textContent=q}
  palIdx=0;palPaint();
}
(function(){
  // rotating word (sync mode): word top .2em inside an overflow mask (-top .2em / -bottom .25em);
  // initial y 110% opacity 0 blur(6px) -> animate y 0 opacity 1 blur(0); exit y -110% opacity 0 blur(6px);
  // transition duration .7s ease [.22,1,.36,1]. (first change 2200ms, then 2600ms interval)
  const view=document.querySelector('#rotHolder .rot-view');
  const first=document.getElementById('rotWord');
  if(!view||!first)return;
  let words=['Scale.','Inspire.','Evolve.'];
  try{const w=JSON.parse(first.dataset.words||'null');if(Array.isArray(w)&&w.length)words=w}catch(e){}
  if(!words.length)return;
  const sr=document.getElementById('rotSr');
  const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
  const FIRST=2200, HOLD=2600, DUR=700;     // first change 2200ms, then 2600ms interval, 0.7s transition
  let i=words.indexOf((first.textContent||'').trim());
  if(i<0)i=0;
  let cur=first, wait=FIRST;
  first.classList.add('in');                // first word: static, no entry animation
  (function cycle(){
    setTimeout(()=>{
      wait=HOLD;
      i=(i+1)%words.length;
      if(sr)sr.textContent=words[i];
      if(reduced){cur.textContent=words[i];cycle();return;}
      const old=cur;                        // old word moves up and out (exit y -110%)
      old.classList.remove('in');
      old.classList.add('out');
      const nw=document.createElement('span');   // new word comes in from below (initial y 110%)
      nw.className='rot-word';
      nw.textContent=words[i];
      view.appendChild(nw);
      void nw.offsetWidth;                  // force reflow so the start state takes effect
      nw.classList.add('in');
      cur=nw;
      setTimeout(()=>old.remove(),DUR+40);
      cycle();
    },wait);
  })();
})();
// ---- hero dot grid ----
// spacing 28 (1.6x on low-end devices), repel radius 180, base dot = 1.2px rect @ rgba(255,255,255,.11),
// lit dots: alpha .12+.8*e, radius .7+1.9*e, e=(1-d/180)^2, push 14*e along the cursor->dot vector,
// cursor lerp .1/frame, idle drift tx=m*(.5+.32*sin(.35t)) ty=p*(.45+.25*sin(.5t+1.2)), 4s idle re-arm,
// accent re-read on accent change, rAF throttle 33ms on low-end, full cleanup handlers
(function(){
  const cv=document.getElementById('heroDots'), hero=document.getElementById('top');
  if(!cv||!hero||!cv.getContext)return;
  const ctx=cv.getContext('2d');
  const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
  const SPACING=28, RADIUS=180;                          // spacing=28, radius=180
  // low-end heuristic: spacing 1.6x + 33ms throttle + dpr 1
  const lowEnd=window.__perf&&window.__perf.veryLowEnd;   // density/DPR throttle, stricter than the Lenis gate
  const spacing=lowEnd?Math.round(1.6*SPACING):SPACING;   // low-end 1.6x spacing rule
  let W=0,H=0,dpr=1,running=false,visible=true,lastT=0,accRgb='212,253,115',bg=null,dots=null;
  // cursor + idle float state — lerp/inertia constants
  const cur={x:0,y:0,tx:0,ty:0};
  let hasMouse=false,idleUntil=0,startT=performance.now();
  function readAcc(){
    try{
      let hex=(getComputedStyle(document.documentElement).getPropertyValue('--acc').trim()||'#d4fd73').replace('#','');
      if(hex.length===3)hex=hex.split('').map(c=>c+c).join('');
      const n=parseInt(hex.slice(0,6),16);
      accRgb=(n>>16&255)+','+(n>>8&255)+','+(n&255);
    }catch(e){}
  }
  function size(){
    const r=hero.getBoundingClientRect();
    dpr=lowEnd?1:Math.min(2,devicePixelRatio||1);         // low-end dpr 1, else capped 2
    W=r.width;H=r.height;
    cv.width=Math.round(W*dpr);cv.height=Math.round(H*dpr);
    ctx.setTransform(dpr,0,0,dpr,0,0);
    // static lattice rasterized once per resize into an offscreen canvas; dots cached as x/y pairs
    const cols=Math.ceil(W/spacing)+1, rows=Math.ceil(H/spacing)+1;
    const ox=(W-(cols-1)*spacing)/2, oy=(H-(rows-1)*spacing)/2;
    bg=document.createElement('canvas');
    bg.width=cv.width;bg.height=cv.height;
    const bx=bg.getContext('2d');
    bx.setTransform(dpr,0,0,dpr,0,0);
    bx.fillStyle='rgba(255,255,255,0.11)';
    bx.beginPath();
    dots=new Float32Array(rows*cols*2);
    let k=0;
    for(let gy=0;gy<rows;gy++)for(let gx=0;gx<cols;gx++){
      const x=ox+gx*spacing,y=oy+gy*spacing;
      bx.rect(x-.6,y-.6,1.2,1.2);                          // crisp 1.2px rects @ alpha .11
      dots[k++]=x;dots[k++]=y;
    }
    bx.fill();
    // seed the idle float point at 62%/42% of the hero
    if(!cur.x){cur.x=cur.tx=.62*W;cur.y=cur.ty=.42*H}
  }
  function draw(now){
    // idle after 4s: gentle sine float — tx=.5+.32sin(.35t), ty=.45+.25sin(.5t+1.2)
    if(!hasMouse||now-idleUntil>4000){
      const t=(now-startT)/1000;
      cur.tx=W*(.5+.32*Math.sin(.35*t));
      cur.ty=H*(.45+.25*Math.sin(.5*t+1.2));
    }
    cur.x+=(cur.tx-cur.x)*.1;                             // frame lerp 0.1
    cur.y+=(cur.ty-cur.y)*.1;
    ctx.clearRect(0,0,W,H);
    if(bg)ctx.drawImage(bg,0,0,W,H);                      // static lattice, blitted not rebuilt
    // erase a circular clearing at the cursor, then paint the lit/repelled dots over it
    ctx.save();
    ctx.globalCompositeOperation='destination-out';
    ctx.fillStyle='#000';
    ctx.beginPath();ctx.arc(cur.x,cur.y,RADIUS,0,6.2832);ctx.fill();
    ctx.restore();
    if(dots)for(let i=0;i<dots.length;i+=2){
      const x=dots[i],y=dots[i+1];
      const dx=x-cur.x,dy=y-cur.y;
      if(dx>RADIUS||dx<-RADIUS||dy>RADIUS||dy<-RADIUS)continue;
      const d=Math.hypot(dx,dy);
      if(d>=RADIUS)continue;
      const e=(1-d/RADIUS)**2;
      const push=d>0?14*e/d:0;                            // push 14*e away from the cursor
      ctx.beginPath();
      ctx.fillStyle='rgba('+accRgb+','+(.12+.8*e).toFixed(3)+')';
      ctx.arc(x+dx*push,y+dy*push,.7+1.9*e,0,6.2832);     // radius .7 + 1.9*e, alpha .12 + .8*e
      ctx.fill();
    }
  }
  function loop(now){
    if(!visible){running=false;return}
    if(!lowEnd||now-lastT>=33){draw(now);lastT=now}       // low-end: ~30fps cap; desktop: full rAF
    requestAnimationFrame(loop);
  }
  function kick(){
    if(running||!visible||reduced||document.hidden)return;
    running=true;requestAnimationFrame(loop);
  }
  // pointermove listener is global; the canvas only covers the hero
  addEventListener('pointermove',e=>{
    if('mouse'!==e.pointerType)return;
    const r=cv.getBoundingClientRect();
    cur.tx=e.clientX-r.left;cur.ty=e.clientY-r.top;
    if(!hasMouse){cur.x=cur.tx;cur.y=cur.ty}               // first move: no fly-in
    hasMouse=true;idleUntil=performance.now();kick();
  },{passive:true});
  document.documentElement.addEventListener('pointerleave',()=>{hasMouse=false});
  // live accent sync via event (not setInterval polling) — instant, zero lag;
  // the next rAF frame redraws with the new color (smooth, per-frame render)
  document.addEventListener('accentchange',()=>{
    readAcc();
    if(reduced)draw(performance.now());else kick();
  });
  new IntersectionObserver(es=>{visible=es[0].isIntersecting;if(visible)kick()},{threshold:0}).observe(hero);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)kick()});
  addEventListener('resize',size);
  readAcc();size();
  if(reduced)draw(performance.now());else kick();          // reduced: one static render, no loop
})();
function burstConfetti(x,y,n){
  n=n||80;
  const colors=['#d4fd73','#d4fd73','#ffffff','#e7e5e4','#a3e635'];
  for(let k=0;k<n;k++){
    const p=document.createElement('span');
    p.className='confetti';
    const sz=4+Math.random()*6;
    p.style.left=x+'px';p.style.top=y+'px';
    p.style.width=(sz*0.6)+'px';p.style.height=sz+'px';
    p.style.background=colors[k%colors.length];
    const ang=Math.random()*Math.PI*2, dist=90+Math.random()*(n>100?380:220);
    p.style.setProperty('--dx',(Math.cos(ang)*dist).toFixed(1)+'px');
    p.style.setProperty('--dy',((Math.sin(ang)*dist)-160).toFixed(1)+'px');
    p.style.setProperty('--rot',((Math.random()*720)-360).toFixed(0)+'deg');
    p.style.animationDuration=(0.9+Math.random()*0.9)+'s';
    document.body.append(p);setTimeout(()=>p.remove(),2000);
  }
}
// ---- copy email button:
// clipboard.writeText → 1800ms "Copied to clipboard" + icon swap; catch → mailto fallback
(async function(){
  const btn=document.getElementById('copyEmail');
  if(!btn)return;
  const txt=btn.querySelector('.copy-txt');
  const email=btn.getAttribute('data-email')||((txt&&txt.textContent)||'').trim();
  let t=0;
  btn.addEventListener('click',async()=>{
    const ok=await copyText(email);
    if(!ok){
      window.location.href='mailto:'+email;
      return;
    }
    btn.classList.add('copied');
    if(txt){
      txt.textContent='Copied to clipboard';
      clearTimeout(t);
      t=setTimeout(()=>{btn.classList.remove('copied');txt.textContent=email},1800);
    }
  });
})();
// ---- open-to-work sticker easter egg (1/5) + dark pop-toast like the video ----
function showPop(title,sub,ms){
  const t=document.getElementById('popToast');if(!t)return;
  t.innerHTML='<span class="pop-ic">✦</span><span class="pop-tx"><b>'+title+'</b><small>'+sub+'</small></span>';
  t.classList.add('show');clearTimeout(t._h);t._h=setTimeout(()=>t.classList.remove('show'),ms||2800);
}
function secretMuted(){try{return localStorage.getItem('edsiel-secrets-complete-muted')==='1'}catch(e){return false}}
function muteSecretComplete(on){try{on?localStorage.setItem('edsiel-secrets-complete-muted','1'):localStorage.removeItem('edsiel-secrets-complete-muted')}catch(e){}}
// secret hunt — texts: "Secret found" / "Already found this one" /
// complete "You found every secret 🏆", body "<label> · <n>/5", chime + confetti 220 on complete
function secret(id){
  const LABELS={sticker:'Popped the open-to-work sticker',konami:'Entered the Konami code',name:'Typed my name',sudo:'Tried to get root',wordmark:'Poked every letter'};
  let got=[];try{got=JSON.parse(localStorage.getItem('edsiel-secrets')||'[]');if(!Array.isArray(got))got=[]}catch(e){got=[]}
  got=got.filter(g=>LABELS[g]);
  const isNew=got.indexOf(id)<0;
  if(isNew){got.push(id);try{localStorage.setItem('edsiel-secrets',JSON.stringify(got))}catch(e){}}
  const done=got.length>=5;
  if(isNew&&typeof sfx==='function')sfx('chime');
  if(done&&isNew&&typeof canvasBurst==='function')canvasBurst(innerWidth/2,innerHeight/3,220);
  if(done&&secretMuted())return isNew;
  const title=done?'You found every secret 🏆':isNew?'Secret found':'Already found this one';
  const body=done?"Seriously impressive. Say hi through the contact form, I'd love to meet you.":LABELS[id]+' · '+got.length+'/5';
  showPop(title,body+(done?'<label class="pop-mute"><input type="checkbox" onchange="muteSecretComplete(this.checked)"> Don\'t show this again</label>':''),done?5000:2800);
  return isNew;
}
function popSticker(ev){
  if(ev)ev.stopPropagation();
  let n=0;try{n=parseInt(localStorage.getItem('sticker_pops')||'0',10)||0}catch(e){}
  const x=ev&&ev.clientX!==undefined?ev.clientX:innerWidth*0.75;
  const y=ev&&ev.clientY!==undefined?ev.clientY:200;
  canvasBurst(x,y,70);                            // the "pop" sound plays inside the burst
  const badge=document.getElementById('stickerBadge');
  // WAAPI, not a class: toggling a class that rewrites the `animation` shorthand would restart
  // badgeIn, whose 1.4s backwards fill blanks the badge on every click.
  if(badge&&badge.animate)badge.animate(
    [{scale:'1',rotate:MOTION.badge.rot+'deg'},{scale:'1.18',rotate:(MOTION.badge.rot-6)+'deg',offset:.4},{scale:'1',rotate:MOTION.badge.rot+'deg'}],
    {duration:550,easing:'cubic-bezier(.3,1.6,.5,1)'});
  if(!n){try{localStorage.setItem('sticker_pops','1')}catch(e){}}
  secret('sticker');
}
(function(){
  const lp=document.getElementById('likePillTop');
  if(lp)lp.addEventListener('click',like);
  const sb=document.getElementById('stickerBadge');
  if(sb)sb.addEventListener('click',popSticker);
  document.querySelectorAll('.photo-card img').forEach(function(img){
    img.addEventListener('error',function(){img.remove();});
    if(img.complete&&!img.naturalWidth)img.remove();
  });
})();
// ============================================================
// ticklish wordmark letters + canvas confetti.
//   letter: y:[0,-28%,0] rotate:[0,±12° rand,0] scaleY:[1,1.08,.94,1],
//           duration .6s, ease cubic-bezier(.22,1,.36,1), on pointerenter+down
//   all letters poked → confetti({count:140}) + secret once
// ============================================================
(function(){
  const box=document.getElementById('bigName');
  if(!box||box.dataset.ticklish)return;
  box.dataset.ticklish='1';
  const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* --- canvas confetti ----------------- */
  function canvasConfetti(opts){
    opts=opts||{};
    sfx('pop');                                     // play "pop"
    if(matchMedia('(prefers-reduced-motion: reduce)').matches)return;
    // palette: accent base → [accent, +20% black, +40% white, stone-100, stone-400]
    let hex=(getComputedStyle(document.documentElement).getPropertyValue('--acc').trim()||'#d4fd73').replace('#','');
    if(hex.length===3)hex=hex.split('').map(c=>c+c).join('');
    const base=[parseInt(hex.slice(0,2),16),parseInt(hex.slice(2,4),16),parseInt(hex.slice(4,6),16)];
    const mix=(k,to)=>'rgb('+base.map(v=>Math.round(v+(to-v)*k)).join(',')+')';
    const pal=['rgb('+base.join(',')+')',mix(.2,0),mix(.4,255),'#f5f5f4','#a8a29e'];

    const cv=document.createElement('canvas');
    cv.setAttribute('aria-hidden','true');
    Object.assign(cv.style,{position:'fixed',inset:'0',width:'100vw',height:'100vh',pointerEvents:'none',zIndex:'10000'});
    document.body.appendChild(cv);
    const ctx=cv.getContext('2d');
    if(!ctx){cv.remove();return}
    const dpr=Math.min(window.devicePixelRatio||1,2),W=window.innerWidth,H=window.innerHeight;
    cv.width=W*dpr;cv.height=H*dpr;ctx.scale(dpr,dpr);
    const x=null!=opts.x?opts.x:W/2,y=null!=opts.y?opts.y:H/2;
    const count=null!=opts.count?opts.count:120;
    // spawn: angle 2π rand, speed 4+9r, vy starts lifted by 6, size 5+6r,
    // rot π rand, vr ±.2, 30% of pieces are round
    const parts=Array.from({length:count},()=>{
      const ang=Math.random()*Math.PI*2,sp=4+9*Math.random();
      return{x,y,vx:Math.cos(ang)*sp,vy:Math.sin(ang)*sp-6,size:5+6*Math.random(),rot:Math.random()*Math.PI,vr:(Math.random()-.5)*.4,color:pal[Math.random()*pal.length|0],round:Math.random()<.3};
    });
    let raf=0;
    const g=()=>{
      ctx.clearRect(0,0,W,H);
      let alive=0;
      for(const p of parts){
        p.vy+=.28;p.vx*=.985;p.x+=p.vx;p.y+=p.vy;p.rot+=p.vr;
        if(p.y<H+20)alive++;
        ctx.save();ctx.translate(p.x,p.y);ctx.rotate(p.rot);ctx.fillStyle=p.color;
        if(p.round){ctx.beginPath();ctx.arc(0,0,p.size/2.4,0,2*Math.PI);ctx.fill()}
        else ctx.fillRect(-p.size/2,-p.size/4,p.size,p.size/2);
        ctx.restore();
      }
      if(alive)raf=requestAnimationFrame(g);else cv.remove();
    };
    raf=requestAnimationFrame(g);
    setTimeout(()=>{cancelAnimationFrame(raf);cv.remove()},6000);
  }

  /* --- per-property keyframe sampler ------------------------- */
  // y:[...], rotate:[...], scaleY:[...] are sampled as one eased timeline;
  // cubic-bezier(.22,1,.36,1) is baked into ~30 sampled WAAPI keyframes
  // (Newton-Raphson solve of x(u)=u, standard cubic-bezier solver).
  function bezier(m1x,m1y,m2x,m2y){
    return function(u){
      if(u<=0)return 0;if(u>=1)return 1;
      let lo=0,hi=1,t=u;
      for(let k=0;k<8;k++){
        const x=3*m1x*t*(1-t)*(1-t)+3*m2x*t*t*(1-t)+t*t*t;
        if(Math.abs(x-u)<1e-5)break;
        x<u?lo=t:hi=t;
        t=(lo+hi)/2;
      }
      return 3*m1y*t*(1-t)*(1-t)+3*m2y*t*t*(1-t)+t*t*t;
    };
  }
  const EASE=bezier(.22,1,.36,1);
  const sample=(k,t)=>{const p=t*(k.length-1),i=Math.min(k.length-2,Math.floor(p));return k[i]+(k[i+1]-k[i])*(p-i)};

  /* --- letters ------------------------------------------------ */
  const letters=[].slice.call(box.querySelectorAll('span')).filter(s=>s.textContent.trim());
  const poked=new Set();
  let announced=false;
  // already-found visitors keep the full color on reload; new visitors stay idle
  try{
    const got=JSON.parse(localStorage.getItem('edsiel-secrets')||'[]');
    if(Array.isArray(got)&&got.indexOf('wordmark')>-1){
      announced=true;
      letters.forEach((s,i)=>{poked.add(i);s.classList.add('poked');});
    }
  }catch(e){}
  function poke(el){
    // the poke fires before the reduced-motion guard, so the
    // secret still unlocks even without motion — only the animation is skipped
    poked.add(el.index);el.classList.add('poked');
    if(!announced&&poked.size>=letters.length){
      announced=true;
      canvasConfetti({count:140});
      secret('wordmark');
    }
    if(reduced||!el.animate)return;
    const tilt=(Math.random()-.5)*24;   // ±12° random snap
    const kf=[];
    for(let i=0;i<=30;i++){
      const t=EASE(i/30);
      const y=sample([0,-28,0],t),r=sample([0,tilt,0],t),s=sample([1,1.08,.94,1],t);
      kf.push({transform:'translate3d(0,'+y.toFixed(3)+'%,0) rotate('+r.toFixed(3)+'deg) scaleY('+s.toFixed(4)+')'});
    }
    el.animate(kf,{duration:600,easing:'linear'});
  }
  letters.forEach((s,i)=>{
    s.index=i;
    // pointerenter + pointerdown
    s.addEventListener('pointerenter',()=>poke(s));
    s.addEventListener('pointerdown',()=>poke(s));
  });
})();
// ---- typing secrets: lowercase key match, skipped inside inputs,
// konami → confetti 160, name → confetti 100
(function(){
  const KON=['arrowup','arrowup','arrowdown','arrowdown','arrowleft','arrowright','arrowleft','arrowright','b','a'];
  const seq=[];let nameBuf='',sudoBuf='';
  addEventListener('keydown',e=>{
    const t=e.target;
    if(t&&(t.tagName==='INPUT'||t.tagName==='TEXTAREA'||t.isContentEditable))return;
    if(e.metaKey||e.ctrlKey||e.altKey)return;
    const k=e.key.toLowerCase();
    seq.push(k);if(seq.length>KON.length)seq.shift();
    if(seq.length===KON.length&&KON.every((v,i)=>seq[i]===v)){
      seq.length=0;
      canvasBurst(innerWidth/2,innerHeight/3,160);
      secret('konami');
    }
    if(k.length===1){
      nameBuf=(nameBuf+k).slice(-6);sudoBuf=(sudoBuf+k).slice(-4);
      if(nameBuf==='edsiel'){nameBuf='';canvasBurst(innerWidth/2,innerHeight/3,100);secret('name');}
      if(sudoBuf==='sudo'){sudoBuf='';secret('sudo');}
    }
  });
})();
// ---- AI chat ----
// Streams from assistant.php (Google Gemini / Groq). Fab peeks to an inline input on scroll,
// overlay click closes, body locks while open, markdown + typing dots + error bubble.
(function(){
  const W=document.getElementById('aiWidget');if(!W)return;
  const fab=document.getElementById('aiFab'), fabBtn=document.getElementById('aiFabBtn'), fabIc=document.getElementById('aiFabIc');
  const inline=document.getElementById('aiInline'), inlineInput=document.getElementById('aiInlineInput');
  const ov=document.getElementById('aiOv'), panel=document.getElementById('aiPanel');
  const closeBtn=document.getElementById('aiClose'), msgs=document.getElementById('aiMsgs');
  const ta=document.getElementById('aiInput'), sendBtn=document.getElementById('aiSend');
  const IC=window.AI_ICONS||{}, OWNER=W.getAttribute('data-owner')||'me';
  let open=false, busy=false, error=null, messages=[], streamingEl=null;
  const mq=matchMedia('(max-width: 767px)');let mobile=mq.matches;
  mq.addEventListener('change',e=>{mobile=e.matches;syncFab()});

  const esc=s=>String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
  const bold=s=>esc(s).replace(/\*\*(.+?)\*\*/g,'<strong>$1</strong>');
  // inline markdown renderer
  function md(src){
    return String(src).split(/(```[\s\S]*?```|`[^`]+`)/g).map(p=>{
      if(p.slice(0,3)==='```'&&p.slice(-3)==='```'){
        const inner=p.slice(3,-3);
        let lang='', code=inner;
        const nl=inner.indexOf('\n');
        if(nl>=0){
          const first=inner.slice(0,nl).trim();
          if(first&&!/\s/.test(first)){lang=first;code=inner.slice(nl+1);}
        }
        code=code.replace(/^\r?\n/,'').replace(/\s+$/,'');
        return '<pre>'+(lang?'<div class="ai-lang">'+esc(lang)+'</div>':'')+'<code>'+esc(code)+'</code></pre>';
      }
      if(p[0]==='`'&&p.slice(-1)==='`') return '<code class="inline">'+esc(p.slice(1,-1))+'</code>';
      return p.split('\n').map(line=>{
        const t=line.trim();
        if(t==='---'||t==='***'||t==='___') return '<hr>';
        if(t.slice(0,4)==='### ') return '<h3>'+bold(t.slice(4))+'</h3>';
        if(t.slice(0,3)==='## ') return '<h2>'+bold(t.slice(3))+'</h2>';
        if(t.slice(0,2)==='# ') return '<h1>'+bold(t.slice(2))+'</h1>';
        let m=line.match(/^(\s*)([-•*])\s(.+)$/);
        if(m) return '<div class="ai-li" style="margin-left:'+(8*m[1].length)+'px"><span class="b">•</span><span>'+bold(m[3])+'</span></div>';
        m=line.match(/^(\s*)(\d+)\.\s(.+)$/);
        if(m) return '<div class="ai-li" style="margin-left:'+(8*m[1].length)+'px"><span class="n">'+m[2]+'.</span><span>'+bold(m[3])+'</span></div>';
        if(t==='') return '<div class="ai-sp"></div>';
        return '<div>'+bold(line)+'</div>';
      }).join('');
    }).join('');
  }
  const DOTS='<span class="ai-dots"><span class="typing-dot"></span><span class="typing-dot"></span><span class="typing-dot"></span></span>';
  function render(){
    let html=messages.map(m=>{
      if(m.role==='user') return '<div class="ai-msg user"><div class="ai-bubble"><p>'+esc(m.content)+'</p></div></div>';
      const body=m.content===''?DOTS:'<div class="ai-md">'+md(m.content)+'</div>';
      return '<div class="ai-msg bot"><div class="ai-bubble">'+body+'</div></div>';
    }).join('');
    const last=messages[messages.length-1];
    if(busy&&last&&last.content!=='') html+='<div class="ai-typing"><div class="ai-bubble">'+DOTS+'</div></div>';
    if(error) html+='<div class="ai-err"><div>'+esc(error)+'</div></div>';
    msgs.innerHTML=html;
    const bots=msgs.querySelectorAll('.ai-msg.bot .ai-bubble');
    streamingEl=bots.length?bots[bots.length-1]:null;
    msgs.scrollTop=msgs.scrollHeight;
  }
  function updateStreaming(text){
    if(!streamingEl||!streamingEl.isConnected){render();return;}
    streamingEl.innerHTML='<div class="ai-md">'+md(text)+'</div>';
    msgs.scrollTop=msgs.scrollHeight;
  }

  // Streams SSE deltas from local assistant.php on localhost, or Vercel serverless in prod.
  const MAX_TURNS=20, MAX_STORED=60;
  const IS_LOCAL_HOST=/^(localhost|127\.0\.0\.1)$/i.test(location.hostname);
  const AI_ENDPOINT=IS_LOCAL_HOST?'assistant.php':(window.PORTFOLIO_AI_URL||'https://portfolio-ai-chatbot-three.vercel.app/api/assistant');
  async function askAI(payload,onDelta){
    const ctrl=new AbortController();
    let timer=0;
    const arm=()=>{clearTimeout(timer);timer=setTimeout(()=>ctrl.abort(),60000)};
    arm();
    try{
      const r=await fetch(AI_ENDPOINT,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({messages:payload}),signal:ctrl.signal});
      if(!r.ok){
        let msg='The AI assistant is unavailable right now.';
        try{const j=await r.json();if(j&&j.error)msg=j.error;}catch(e){}
        throw new Error(msg);
      }
      const ct=(r.headers.get('Content-Type')||'');
      if(ct.indexOf('text/event-stream')<0){
        let msg='The AI assistant is unavailable right now.';
        try{const j=await r.json();if(j&&j.error)msg=j.error;}catch(e){}
        throw new Error(msg);
      }
      const reader=r.body.getReader(),dec=new TextDecoder();let buf='',sawText=false,sawDone=false;
      const handleLine=line=>{
        line=String(line).trim();
        if(line.indexOf('data:')!==0)return;
        const d=line.slice(5).trim();
        if(!d)return;
        if(d==='[DONE]'){sawDone=true;return;}
        let j;try{j=JSON.parse(d);}catch(e){return;}
        if(j.error)throw new Error(j.error);
        if(j.t){sawText=true;onDelta(j.t);}
      };
      while(true){
        arm();
        const {value,done}=await reader.read();if(done)break;
        buf+=dec.decode(value,{stream:true});
        let i;
        while((i=buf.indexOf('\n'))>=0){
          const line=buf.slice(0,i);buf=buf.slice(i+1);handleLine(line);
        }
      }
      buf+=dec.decode();
      if(buf.trim())handleLine(buf);
      if(!sawDone)throw new Error('The assistant response was interrupted. Please try again.');
      if(!sawText)throw new Error('The AI assistant returned an empty response.');
    }catch(e){
      if(e&&e.name==='AbortError')throw new Error('The assistant took too long to respond. Please try again.');
      throw e;
    }finally{clearTimeout(timer)}
  }
  function payloadFor(text){
    const history=messages
      .filter(m=>m.id!=='welcome'&&typeof m.content==='string'&&m.content.trim()!=='')
      .slice(-(MAX_TURNS-1))
      .map(m=>({role:m.role,content:m.content}));
    return [{role:'system',content:''}].concat(history,[{role:'user',content:text}]);
  }
  function trimStored(){
    if(messages.length<=MAX_STORED)return;
    const welcome=messages.find(m=>m.id==='welcome');
    const rest=messages.filter(m=>m.id!=='welcome').slice(-(MAX_STORED-1));
    messages=welcome?[welcome].concat(rest):rest;
  }
  // --------------------------------------------------------------------------

  async function send(text,fromInline){
    const body=(text===undefined?ta.value:text).trim();
    if(!body||busy)return;
    const payload=payloadFor(body);
    messages.push({id:Date.now().toString(),role:'user',content:body,timestamp:new Date});
    if(fromInline&&!open)openChat();
    ta.value='';inlineInput.value='';syncSend();
    busy=true;error=null;syncSend();
    const aid=(Date.now()+1).toString();
    const asst={id:aid,role:'assistant',content:'',timestamp:new Date};
    messages.push(asst);render();
    try{
      await askAI(payload,chunk=>{asst.content+=chunk;updateStreaming(asst.content);});
    }catch(e){
      console.error('Chat error:',e);
      error=(e instanceof Error?e.message:'Failed to send message');
      if(asst.content.trim()==='')messages=messages.filter(m=>m.id!==aid);
    }finally{busy=false;trimStored();syncSend();render();}
  }
  function syncSend(){
    sendBtn.disabled=!ta.value.trim()||busy;
    sendBtn.setAttribute('aria-busy',busy?'true':'false');
    ta.disabled=busy;
    inlineInput.disabled=busy;
    syncFab();
  }
  let fabState=null, fabT=0;
  // icon morph (wait mode) — old icon exits (.2s), then the new one enters (.2s)
  function setFabIcon(state){
    if(state===fabState)return;
    const prev=fabState; fabState=state;
    const svg=IC[state]||IC.open||'';
    const nm=c=>c==='close'?'Close':c==='send'?'Send':'Open';
    const swap=()=>{
      fabIc.innerHTML=svg;
      fabIc.style.animation='none';void fabIc.offsetWidth;
      fabIc.style.animation='aiIcIn'+nm(state)+' .2s ease-out forwards';
    };
    clearTimeout(fabT);
    if(prev==null){swap();return;}
    fabIc.style.animation='aiIcOut'+nm(prev)+' .2s ease-out forwards';
    fabT=setTimeout(swap,200);
  }
  function syncFab(){
    const scrolled=window.scrollY>100;
    const canPeek=scrolled&&!open&&!mobile;
    fab.classList.toggle('peek',canPeek);
    inline.classList.toggle('show',canPeek);
    const state=open?'close':(canPeek&&inlineInput.value.trim()?'send':'open');
    setFabIcon(state);
    fabBtn.setAttribute('aria-label',state==='close'?'Close AI chat':state==='send'?'Send message':'Toggle AI chat');
  }
  function openChat(){
    if(open)return;
    open=true;error=null;
    panel.classList.add('show');ov.classList.add('show');
    syncFab();
    if(messages.length===0)messages.push({id:'welcome',role:'assistant',content:"Hi! I'm "+OWNER+"'s AI assistant. I can answer questions about his work, skills, and availability. How can I help you today?",timestamp:new Date});
    render();
    const y=window.scrollY;
    document.body.style.position='fixed';document.body.style.top='-'+y+'px';document.body.style.width='100%';document.body.style.overflowY='scroll';
    document.body.setAttribute('data-chat-open','true');
    inlineInput.blur();ta.focus();
  }
  function closeChat(){
    if(!open)return;
    open=false;
    panel.classList.remove('show');ov.classList.remove('show');
    syncFab();
    const top=document.body.style.top;
    document.body.style.position='';document.body.style.top='';document.body.style.width='';document.body.style.overflowY='';
    document.body.removeAttribute('data-chat-open');
    window.scrollTo(0,-1*parseInt(top||'0',10));
  }
  fabBtn.addEventListener('click',()=>{
    if(fab.classList.contains('peek')&&inlineInput.value.trim()&&!busy) send(inlineInput.value,true);
    else (open?closeChat():openChat());
  });
  ov.addEventListener('click',closeChat);
  ov.addEventListener('wheel',e=>e.preventDefault(),{passive:false});
  ov.addEventListener('touchmove',e=>e.preventDefault(),{passive:false});
  panel.addEventListener('wheel',e=>e.stopPropagation());
  panel.addEventListener('touchmove',e=>e.stopPropagation());
  closeBtn.addEventListener('click',closeChat);
  inlineInput.addEventListener('input',syncFab);
  inlineInput.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();if(inlineInput.value.trim()&&!busy)send(inlineInput.value,true);}});
  ta.addEventListener('input',syncSend);
  ta.addEventListener('keydown',e=>{
    if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();if(ta.value.trim()&&!busy)send();}
  });
  sendBtn.addEventListener('click',()=>send());
  addEventListener('scroll',syncFab,{passive:true});
  addEventListener('open-ai-chat',openChat);
  syncFab();
})();
// ---- emoji reaction bar + presence badge:
// same behaviour as the reference build, but its PartyKit socket is replaced by
// polling api_react.php — own reactions are spawned locally, other visitors'
// come back as events, and the badge counts sessions seen in the last 20s.
(function(){
  const bar=document.getElementById('reactBar');
  const panel=document.getElementById('reactPanel');
  const toggle=document.getElementById('reactToggle');
  const toggleTxt=document.getElementById('reactToggleTxt');
  const floats=document.getElementById('reactFloats');
  const badge=document.getElementById('presenceTxt');
  if(!bar||!panel||!toggle||!floats)return;
  const API='api_react.php';
  const POLL=6000, POLL_MAX=30000;
  const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
  let session='';
  try{
    session=sessionStorage.getItem('pf-react-session')||'';
    if(!session){
      session=window.crypto&&crypto.randomUUID?crypto.randomUUID():('s'+Date.now()+Math.random().toString(36).slice(2));
      sessionStorage.setItem('pf-react-session',session);
    }
  }catch(e){session='s'+Date.now()+Math.random().toString(36).slice(2)}
  session=session.replace(/[^A-Za-z0-9_-]/g,'').slice(0,64);

  // hero gate: hidden while the hero fills the viewport, same rootMargin as the reference
  const hero=document.getElementById('top');
  if(hero&&'IntersectionObserver' in window){
    new IntersectionObserver(function(es){
      if(es[0].isIntersecting)document.body.setAttribute('data-hero-active','');
      else document.body.removeAttribute('data-hero-active');
    },{rootMargin:'0px 0px -30% 0px'}).observe(hero);
  }else{
    document.body.removeAttribute('data-hero-active');
  }

  function srcFor(emoji){
    const b=panel.querySelector('.react-btn[data-emoji="'+emoji+'"]');
    const im=b&&b.querySelector('img');
    return im?im.getAttribute('src'):'';
  }
  // float: initial {y:0,scale:.5,x,rotate} → {y:-130,scale:1.4,x±40,rotate×2} over 1.8s
  function spawn(emoji,id){
    if(reduced)return;
    const src=srcFor(emoji);if(!src)return;
    const x=(Math.random()-.5)*140, r=(Math.random()-.5)*40;
    const el=document.createElement('img');
    el.className='react-float';el.src=src;el.alt=emoji;
    el.width=32;el.height=32;el.draggable=false;el.dataset.id=id;
    el.style.setProperty('--x',x.toFixed(1)+'px');
    el.style.setProperty('--x2',(x+(Math.random()-.5)*40).toFixed(1)+'px');
    el.style.setProperty('--r',r.toFixed(1)+'deg');
    el.style.setProperty('--r2',(2*r).toFixed(1)+'deg');
    floats.appendChild(el);
    setTimeout(function(){el.remove()},2000);
  }
  function ring(btn){
    const s=document.createElement('span');
    s.className='react-ring';
    btn.appendChild(s);
    setTimeout(function(){s.remove()},500);
  }
  function send(emoji){
    const id=Date.now()+'-'+Math.random().toString(36).slice(2);
    spawn(emoji,id);
    fetchTimeout(API,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'react',emoji:emoji,session:session})},8000)
      .then(function(r){
        if(!r.ok)throw new Error('react');
        return r.json();
      })
      .then(function(j){
        if(!j||j.ok===false)throw new Error('react');
      })
      .catch(function(){
        const floatsEl=document.getElementById('reactFloats');
        if(floatsEl){
          floatsEl.querySelectorAll('.react-float').forEach(function(el){if(el.dataset.id===id)el.remove()});
        }
        toast('Could not send reaction. Please try again.');
      });
  }

  let since=0,polling=false,timer=0,delay=POLL;
  function schedule(){
    if(document.hidden)return;
    clearTimeout(timer);
    timer=setTimeout(poll,delay);
  }
  function poll(){
    if(polling||document.hidden)return;
    polling=true;
    fetchTimeout(API,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'poll',since:since,session:session})},8000)
      .then(function(r){if(!r.ok)throw new Error('poll');return r.json()})
      .then(function(j){
        polling=false;
        if(!j||j.ok===false){delay=Math.min(POLL_MAX,delay*2);schedule();return;}
        delay=POLL;
        if(badge&&typeof j.present==='number')badge.textContent=j.present<=1?'Just you here':j.present+' people here';
        // replay other visitors' reactions; our own are already on screen locally
        if(j.events)j.events.forEach(function(ev){if(!ev.own)spawn(ev.emoji,ev.id)});
        if(typeof j.last==='number')since=j.last;
        schedule();
      })
      .catch(function(){polling=false;delay=Math.min(POLL_MAX,delay*2);schedule()});
  }

  function openPanel(){
    panel.classList.remove('closing');
    panel.classList.add('open');
    bar.classList.add('open');
    toggle.setAttribute('aria-expanded','true');
    toggle.setAttribute('aria-label','Close reactions');
    if(toggleTxt)toggleTxt.textContent='Close';
  }
  function closePanel(){
    if(!panel.classList.contains('open'))return;
    bar.classList.remove('open');
    toggle.setAttribute('aria-expanded','false');
    toggle.setAttribute('aria-label','Send a reaction');
    if(toggleTxt)toggleTxt.textContent='React';
    panel.classList.remove('open');
    if(reduced)return;
    panel.classList.add('closing');
    setTimeout(function(){panel.classList.remove('closing')},200);
  }
  toggle.addEventListener('click',function(){panel.classList.contains('open')?closePanel():openPanel()});
  panel.querySelectorAll('.react-btn').forEach(function(btn){
    btn.addEventListener('click',function(){
      ring(btn);
      const box=btn.querySelector('.react-btn-box');
      if(box){box.classList.add('on');setTimeout(function(){box.classList.remove('on')},300)}
      send(btn.getAttribute('data-emoji')||'');
    });
  });
  document.addEventListener('keydown',function(e){if(e.key==='Escape'&&panel.classList.contains('open'))closePanel()});

  poll();
  document.addEventListener('visibilitychange',function(){
    if(document.hidden){clearTimeout(timer);timer=0}
    else if(!timer){delay=POLL;poll()}
  });
})();
// journey scroll-spy + progress rail
(function(){
  const wrap=document.getElementById('tlWrap');
  const list=document.getElementById('tlList');
  if(!wrap||!list)return;
  const items=[...list.querySelectorAll('.tl-item')];
  if(!items.length)return;
  const years=items.map(el=>el.querySelector('.tl-year')).filter(Boolean);
  const fill=document.getElementById('tlFill');
  const knob=document.getElementById('tlKnob');
  const now=document.getElementById('journeyNow');
  const stage=now?now.parentElement:null;
  const dots=[...document.querySelectorAll('#journeyDots span')];
  const reduce=matchMedia('(prefers-reduced-motion: reduce)').matches;
  let active=-1,ticking=false;
  // Reference year swap: outgoing slides up while the incoming slides in from below,
  // both 500ms on cubic-bezier(.22,1,.36,1). The clone lets both run at once.
  function swapYear(y){
    if(!stage)return;
    stage.querySelectorAll('.journey-now-year.swap-out').forEach(el=>el.remove());
    const old=now.cloneNode(true);
    old.removeAttribute('id');
    old.classList.remove('swap');
    old.classList.add('swap-out');
    old.setAttribute('aria-hidden','true');
    stage.appendChild(old);
    now.textContent=y;
    now.classList.remove('swap','swap-out');
    void now.offsetWidth;
    now.classList.add('swap');
    old.addEventListener('animationend',()=>old.remove(),{once:true});
  }
  function setActive(i,instant){
    if(i===active)return;
    active=i;
    items.forEach((el,n)=>{
      const on=n===i;
      el.classList.toggle('on',on);
      if(on)el.setAttribute('aria-current','step');else el.removeAttribute('aria-current');
    });
    dots.forEach((d,n)=>d.classList.toggle('on',n===i));
    if(!now)return;
    const y=(years[i]?.textContent||'').trim();
    if(y===''||now.textContent===y)return;
    if(reduce||instant){now.textContent=y;return}
    swapYear(y);
  }
  setActive(0,true);
  // Reference uses IntersectionObserver with a 5%-tall viewport band at 45–50%.
  if('IntersectionObserver' in window){
    const io=new IntersectionObserver(es=>{
      es.forEach(en=>{
        if(!en.isIntersecting)return;
        const i=Number(en.target.dataset.entry);
        if(Number.isInteger(i))setActive(i);
      });
    },{rootMargin:'-45% 0px -50% 0px'});
    years.forEach(y=>io.observe(y));
  }
  // Progress runs from the list start hitting viewport center to its end hitting viewport center;
  // raw progress feeds the reference spring (120/30/.001). Snap on first paint so the rail never
  // lands short, then settle exactly on the true value.
  const P=MOTION.tl, sp=spring(P.k,P.c,P.m,P.rest);
  let sraf=0,stime=0,primed=false;
  function write(v){
    fill.style.transform='scaleY('+v.toFixed(4)+')';
    if(knob)knob.style.top=(v*100).toFixed(2)+'%';
  }
  function draw(){
    const now=performance.now(), dt=Math.min((now-stime)/1000,.033); stime=now;
    const done=sp.step(dt);
    write(Math.max(0,Math.min(1,done?sp.t:sp.x)));
    if(done){sraf=0;return}
    sraf=requestAnimationFrame(draw);
  }
  function chase(p,instant){
    if(instant||reduce){sp.to(p);sp.snap();write(p);return}
    sp.to(p);
    if(!sraf){stime=performance.now();sraf=requestAnimationFrame(draw)}
  }
  function paint(){
    ticking=false;
    if(!fill)return;
    const vh=innerHeight||document.documentElement.clientHeight;
    const r=list.getBoundingClientRect();
    const p=Math.max(0,Math.min(1,((vh*.5)-r.top)/Math.max(r.height,1)));
    chase(p,!primed);
    primed=true;
  }
  function onScroll(){if(!ticking){ticking=true;requestAnimationFrame(paint)}}
  addEventListener('scroll',onScroll,{passive:true});
  addEventListener('resize',onScroll);
  paint();
})();
// certificate preview modal
(function(){
  const modal=document.getElementById('certModal');
  if(!modal)return;
  const preview=document.getElementById('certModalPreview');
  const title=document.getElementById('certModalTitle');
  const org=document.getElementById('certModalOrg');
  const date=document.getElementById('certModalDate');
  const link=document.getElementById('certModalLink');
  let last=null;
  function lock(on){
    document.body.classList.toggle('cert-open',on);
    try{
      if(on&&window.lenis&&window.lenis.stop)window.lenis.stop();
      else if(!on&&window.lenis&&window.lenis.start)window.lenis.start();
    }catch(e){}
  }
  function open(btn){
    const media=btn.querySelector('.cert-paper, img');
    preview.innerHTML='';
    if(media){
      const clone=media.cloneNode(true);
      if(clone.tagName==='IMG'){
        clone.style.position='absolute';clone.style.inset='0';
        clone.style.width='100%';clone.style.height='100%';
        clone.style.objectFit='contain';
      }
      preview.appendChild(clone);
    }
    title.textContent=btn.dataset.certTitle||'';
    org.textContent=btn.dataset.certOrg||'';
    date.textContent=btn.dataset.certDate||'';
    const verifyUrl=btn.dataset.certUrl||'';
    link.href=verifyUrl||'#';
    link.style.display=verifyUrl?'':'none';
    modal.classList.add('open');
    modal.setAttribute('aria-hidden','false');
    lock(true);
    last=btn;
    setTimeout(function(){const x=modal.querySelector('.cert-modal-x');if(x)x.focus()},30);
  }
  function close(){
    if(!modal.classList.contains('open'))return;
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden','true');
    lock(false);
    if(last&&document.contains(last))last.focus();
    last=null;
  }
  document.querySelectorAll('[data-cert-open]').forEach(function(btn){btn.addEventListener('click',function(){open(btn)})});
  modal.querySelectorAll('[data-cert-close]').forEach(function(el){el.addEventListener('click',close)});
  document.addEventListener('keydown',function(e){if(e.key==='Escape')close()});
  modal.addEventListener('keydown',function(e){
    if(e.key!=='Tab')return;
    const f=[...modal.querySelectorAll('button,a[href]')].filter(function(el){return !el.disabled&&el.offsetParent!==null});
    if(!f.length)return;
    const first=f[0],lastEl=f[f.length-1];
    if(e.shiftKey&&document.activeElement===first){e.preventDefault();lastEl.focus()}
    else if(!e.shiftKey&&document.activeElement===lastEl){e.preventDefault();first.focus()}
  });
})();

// guestbook - mikedev paper form, paper chips and the column note wall
(function(){
  const form=document.querySelector('.gb-form');
  if(!form)return;
  const ta=form.querySelector('textarea[name="gmsg"]');
  const count=form.querySelector('.gb-count');
  const chips=[...form.querySelectorAll('.gb-chip')];
  const color=form.querySelector('input[name="gcolor"]');
  const pin=form.querySelector('.gb-pin');
  const MAX=ta?(parseInt(ta.getAttribute('maxlength'),10)||160):160;
  function glyphs(v){return Array.from(String(v||''));}
  function syncCount(){
    const len=ta?glyphs(ta.value).length:0;
    if(count)count.textContent=len+'/'+MAX;
    if(pin)pin.disabled=len<2||len>MAX;
  }
  if(ta){
    ta.addEventListener('input',function(){
      const chars=glyphs(ta.value);
      if(chars.length>MAX)ta.value=chars.slice(0,MAX).join('');
      syncCount();
    });
    syncCount();
  }
  function paintPaper(chip){
    chips.forEach(function(c){c.setAttribute('aria-checked',c===chip?'true':'false')});
    if(color)color.value=chip.dataset.color||'';
    form.style.setProperty('--paper',chip.dataset.bg||'');
  }
  chips.forEach(function(chip){chip.addEventListener('click',function(){paintPaper(chip)})});
  const checked=chips.find(function(c){return c.getAttribute('aria-checked')==='true'})||chips[0];
  if(checked)paintPaper(checked);
  form.addEventListener('submit',function(e){
    if(!ta||glyphs(ta.value.trim()).length<2){e.preventDefault();return}
    if(pin&&pin.dataset.busy){pin.textContent=pin.dataset.busy;pin.setAttribute('aria-busy','true')}
    if(typeof sfx==='function')sfx('click');
  });
  // show-more reveals one server-rendered page at a time
  const wall=document.querySelector('.gb-wall');
  const more=document.querySelector('.gb-more');
  if(wall&&more){
    const page=parseInt(wall.dataset.page,10)||12;
    const hiddenNotes=()=>[...wall.querySelectorAll('.guest[hidden]')];
    function syncMore(){
      const left=hiddenNotes().length;
      if(!left){more.remove();return}
      const label=(more.dataset.label||'Show more notes');
      more.dataset.label=label;
      more.textContent=label+' ('+left+')';
    }
    more.dataset.label=more.textContent.replace(/\s*\(\d+\)\s*$/,'');
    more.addEventListener('click',function(){
      hiddenNotes().slice(0,page).forEach(function(n){
        n.hidden=false;
        requestAnimationFrame(function(){n.classList.add('vis')});
      });
      syncMore();
    });
    syncMore();
  }
})();
