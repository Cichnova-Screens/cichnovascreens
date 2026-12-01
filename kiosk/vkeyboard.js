/* ============================================================
   Virtuální klávesnice pro kiosk (česká QWERTZ)
   - diakritika podržením písmene, vrstva symbolů ?123, číselník pro tel/number,
     klávesy @ a .cz pro e-mail, šipky kurzoru, náhled znaku
   - píše do aktivního <input> / <textarea>, vyvolává 'input' i Enter
   - pole s data-vkb="off" klávesnici nezobrazí; žádné vypnutí přes URL
   ============================================================ */
(function(){
'use strict';
var LOGO='data:image/webp;base64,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';
var CSS=[
'#vkb{position:fixed;left:0;right:0;bottom:0;z-index:120;display:none;justify-content:center;padding:10px 16px calc(14px + env(safe-area-inset-bottom,0px));background:rgba(12,12,34,.96);-webkit-backdrop-filter:blur(18px);backdrop-filter:blur(18px);border-top:1px solid rgba(255,255,255,.08);box-shadow:0 -20px 50px rgba(0,0,0,.35);-webkit-user-select:none;user-select:none;touch-action:manipulation;font-family:Inter,system-ui,sans-serif;color:#fff;--kh:52px}',
'html.compact #vkb{--kh:43px;padding-top:8px}',
'#vkb.open{display:flex;animation:vkbUp .2s ease-out}',
'@keyframes vkbUp{from{transform:translateY(20px);opacity:0}to{transform:none;opacity:1}}',
'#vkb .vk-in{width:100%;max-width:1060px;display:flex;flex-direction:column;gap:10px}',
'#vkb.num .vk-in{max-width:440px}',
'#vkb .vk-rows{display:flex;flex-direction:column;gap:6px}',
'#vkb .vk-row{display:flex;gap:6px}',
'#vkb .vk-sp{flex:0 0 auto}',
'#vkb .vk-k{position:relative;flex:1 1 0;min-width:0;height:var(--kh);display:flex;align-items:center;justify-content:center;border:0;border-radius:12px;background:rgba(255,255,255,.08);color:#fff;font:500 21px/1 Inter,system-ui,sans-serif;cursor:pointer;padding:0;outline:none;transition:background .1s,transform .1s}',
'html.compact #vkb .vk-k{font-size:18px;border-radius:10px}',
'#vkb .vk-k svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;pointer-events:none}',
'#vkb .vk-k.fn{background:rgba(255,255,255,.04);color:rgba(255,255,255,.78);font-size:14px;font-weight:600}',
'#vkb .vk-k.on{background:#fff;color:#0c0c22}',
'#vkb .vk-k.lock{background:#ED6B06;color:#fff}',
'#vkb .vk-k.go{background:#ED6B06;color:#fff}',
'#vkb .vk-k.down{background:rgba(255,255,255,.24);transform:scale(.96)}',
'#vkb .vk-k.go.down{background:#ff8c3d}',
'#vkb .vk-k.space{font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:rgba(255,255,255,.4)}',
'#vkb .vk-h{position:absolute;top:6px;right:8px;font:500 10px/1 Inter,system-ui,sans-serif;color:rgba(255,255,255,.35);pointer-events:none}',
'#vkb .vk-k.ch.down::after{content:attr(data-t);position:absolute;bottom:calc(100% + 6px);left:50%;transform:translateX(-50%);min-width:56px;height:62px;padding:0 6px;box-sizing:border-box;display:flex;align-items:center;justify-content:center;background:#fff;color:#0c0c22;border-radius:14px;font:600 30px/1 Inter,system-ui,sans-serif;box-shadow:0 8px 24px rgba(0,0,0,.4);z-index:2}',
'#vkb .vk-pop{position:absolute;z-index:5;display:flex;gap:6px;padding:8px;background:#1d1d44;border-radius:16px;box-shadow:0 12px 34px rgba(0,0,0,.55)}',
'#vkb .vk-pop .vk-k{flex:0 0 60px;height:64px;font-size:28px}',
'#vkb .vk-pop .vk-k.hot{background:#ED6B06}',
'#vkb .vk-brand{display:flex;align-items:center;gap:10px;min-height:32px}',
'#vkb .vk-plate{flex:0 0 auto;display:flex;align-items:center;background:#fff;border-radius:8px;padding:3px 10px}',
'#vkb .vk-plate img{height:22px;width:auto;display:block;pointer-events:none}',
'#vkb .vk-hint{flex:1 1 auto;min-width:0;color:rgba(255,255,255,.45);font:500 14px/1.2 Inter,system-ui,sans-serif;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
'#vkb .vk-brand .vk-k{flex:0 0 auto;height:32px;padding:0 12px;font-size:13px;background:transparent;border-radius:8px}',
'#vkb .vk-brand .vk-k.down{background:rgba(255,255,255,.14);transform:none}',
'#vkb .vk-brand .vk-k svg{width:18px;height:18px}'
].join('');
var ICON={
 back :'<svg viewBox="0 0 24 24"><path d="M21 5H9l-6 7 6 7h12a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1z"/><path d="M17 9.5l-5 5M12 9.5l5 5"/></svg>',
 shift:'<svg viewBox="0 0 24 24"><path d="M12 4l8 9h-5v7H9v-7H4z"/></svg>',
 enter:'<svg viewBox="0 0 24 24"><path d="M20 5v7a2 2 0 0 1-2 2H5"/><path d="M9 9l-4 5 4 5"/></svg>',
 hide :'<svg viewBox="0 0 24 24"><path d="M5 9l7 7 7-7"/></svg>',
 left :'<svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>',
 right:'<svg viewBox="0 0 24 24"><path d="M9 5l7 7-7 7"/></svg>'
};
var DIA={a:'á',c:'č',d:'ď',e:'éě',i:'í',n:'ň',o:'ó',r:'ř',s:'š',t:'ť',u:'úů',y:'ý',z:'ž'};
var kb,rowsEl,popEl=null,cur=null,mode='text',layer='abc',shift='off',lastShiftTap=0,keyEls=[],pad=0;

function Ls(s){return s.split('').map(function(c){return {ch:c,dia:DIA[c]||''};});}
function Rs(s){return s.split('').map(function(c){return {ch:c,raw:1};});}
function rows(){
  var back={id:'back',icon:'back',cls:'fn',rep:1};
  var enter={id:'enter',icon:'enter',cls:'go',flex:1.6};
  if(mode==='num') return [Rs('123').concat([back]),Rs('456-'),Rs('789.'),Rs('+0/').concat([{id:'enter',icon:'enter',cls:'go'}])];
  var mail=(mode==='email'),url=(mode==='url');
  var bt=[{id:'sym',label:layer==='sym'?'ABC':'?123',flex:1.6,cls:'fn'},{id:'left',icon:'left',cls:'fn'}];
  if(mail) bt.push({ch:'@',raw:1});
  if(url) bt.push({ch:'/',raw:1});
  bt.push({id:'space',label:'mezerník',flex:5});
  if(mail||url) bt.push({ch:'.cz',raw:1,flex:1.4});
  bt.push({id:'right',icon:'right',cls:'fn'},enter);
  var r0=Rs('1234567890').concat([{id:'back',icon:'back',cls:'fn',flex:1.7,rep:1}]);
  if(layer==='sym') return [r0,Rs('@#€%&*+=~^'),Rs('!?:;"\'()/\\'),Rs('-_[]{}<>|`'),bt];
  return [r0,Ls('qwertzuiop'),[{sp:.5}].concat(Ls('asdfghjkl'),[{sp:.5}]),
    [{id:'shift',icon:'shift',flex:1.7,cls:'fn'}].concat(Ls('yxcvbnm'),Rs(',.-')),bt];
}
function isText(el){
  if(!el||el.nodeType!==1) return false;
  if(el.disabled||el.readOnly||el.getAttribute('data-vkb')==='off') return false;
  if(el.tagName==='TEXTAREA') return true;
  if(el.tagName!=='INPUT') return false;
  return /^(text|search|password|email|tel|url|number|)$/.test((el.getAttribute('type')||'text').toLowerCase());
}
function visible(el){return !!(el&&el.isConnected&&el.offsetParent!==null);}
function scaleNow(){var s=parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--ui-scale'));return s>0?s:1;}
function mk(tag,cls,txt){var e=document.createElement(tag);if(cls)e.className=cls;if(txt!=null)e.textContent=txt;return e;}

function build(){
  var st=mk('style');st.id='vkb-css';st.textContent=CSS;document.head.appendChild(st);
  kb=mk('div');kb.id='vkb';kb.setAttribute('aria-hidden','true');
  var inner=mk('div','vk-in'),br=mk('div','vk-brand'),pl=mk('span','vk-plate');
  if(LOGO){var im=mk('img');im.alt='Čichnova Brno';im.draggable=false;im.src=LOGO;pl.appendChild(im);}else pl.textContent='ČICHNOVA BRNO';
  var hn=mk('span','vk-hint');
  var cl=mk('button','vk-k fn','Vymazat');cl.type='button';cl.tabIndex=-1;cl.dataset.id='clear';
  var hd=mk('button','vk-k fn');hd.type='button';hd.tabIndex=-1;hd.dataset.id='hide';hd.innerHTML=ICON.hide;
  br.appendChild(pl);br.appendChild(hn);br.appendChild(cl);br.appendChild(hd);inner.appendChild(br);
  rowsEl=mk('div','vk-rows');inner.appendChild(rowsEl);
  kb.appendChild(inner);document.body.appendChild(kb);
  kb.addEventListener('mousedown',function(e){e.preventDefault();});
  kb.addEventListener('contextmenu',function(e){e.preventDefault();});
  bindKeys();
}
function render(){
  closePop();rowsEl.innerHTML='';keyEls=[];
  rows().forEach(function(row){
    var r=mk('div','vk-row');
    row.forEach(function(o){
      if(o.sp){var s=mk('span','vk-sp');s.style.flex=o.sp+' 1 0';r.appendChild(s);return;}
      var b=mk('button','vk-k'+(o.cls?' '+o.cls:'')+(o.ch?' ch':''));b.type='button';b.tabIndex=-1;
      if(o.flex)b.style.flex=o.flex+' 1 0';
      if(o.ch){
        b.dataset.ch=o.ch;b.dataset.t=o.ch;b.appendChild(mk('span',null,o.ch));
        if(o.raw)b.dataset.raw='1';else keyEls.push(b);
        if(o.dia){b.dataset.dia=o.dia;b.appendChild(mk('span','vk-h',o.dia.charAt(0)));}
      }else{
        b.dataset.id=o.id;
        if(o.icon)b.innerHTML=ICON[o.icon];else b.textContent=o.label;
        if(o.id==='space')b.classList.add('space');
        if(o.rep)b.dataset.rep='1';
      }
      r.appendChild(b);
    });
    rowsEl.appendChild(r);
  });
  setShift(shift);
}

/* ---------- psaní ---------- */
function fire(el,type,init){
  try{el.dispatchEvent(new InputEvent(type,init));}
  catch(e){var ev=document.createEvent('Event');ev.initEvent(type,true,false);el.dispatchEvent(ev);}
}
function sel(el){var s=null,e=null;try{s=el.selectionStart;e=el.selectionEnd;}catch(_){}return [s,e];}
function insert(txt){
  var el=cur;if(!el)return;var p=sel(el),s=p[0],e=p[1];
  if(el.maxLength>0&&el.value.length-(e==null?0:e-s)+txt.length>el.maxLength)return;
  if(s==null)el.value=el.value+txt;else el.setRangeText(txt,s,e,'end');
  fire(el,'input',{bubbles:true,inputType:'insertText',data:txt});
}
function backspace(){
  var el=cur;if(!el)return;var p=sel(el),s=p[0],e=p[1];
  if(s==null){if(!el.value)return;el.value=el.value.slice(0,-1);}
  else{if(s===e){if(s===0)return;s-=1;}el.setRangeText('',s,e,'end');}
  fire(el,'input',{bubbles:true,inputType:'deleteContentBackward',data:null});
}
function clearAll(){
  var el=cur;if(!el||!el.value)return;
  el.value='';fire(el,'input',{bubbles:true,inputType:'deleteContent',data:null});
}
function caret(d){
  var el=cur;if(!el)return;
  try{var p=(d<0?el.selectionStart:el.selectionEnd)+d;p=Math.max(0,Math.min(el.value.length,p));el.setSelectionRange(p,p);}catch(_){}
}
function pressEnter(){
  var el=cur;if(!el)return;
  ['keydown','keypress','keyup'].forEach(function(t){
    el.dispatchEvent(new KeyboardEvent(t,{key:'Enter',code:'Enter',keyCode:13,which:13,bubbles:true,cancelable:true}));
  });
  if(el.tagName==='TEXTAREA')insert('\n');else hide(true);
}

/* ---------- shift ---------- */
function setShift(v){
  shift=v;var up=v!=='off';
  keyEls.forEach(function(b){var t=up?b.dataset.ch.toLocaleUpperCase('cs'):b.dataset.ch;b.firstChild.textContent=t;b.dataset.t=t;});
  var sb=kb.querySelector('[data-id="shift"]');
  if(sb){sb.classList.toggle('on',up);sb.classList.toggle('lock',shift==='caps');}
}
function autoShift(){
  if(shift==='caps')return;
  var el=cur,want=false;
  if(el&&mode==='text'&&el.type!=='password'){
    var ac=el.getAttribute('autocapitalize')||(el.tagName==='TEXTAREA'?'sentences':'');
    var s=sel(el)[0];if(s==null)s=el.value.length;
    var b=el.value.slice(0,s);
    if(ac==='words')want=(s===0)||/[\s\-]$/.test(b);
    else if(ac==='sentences')want=(s===0)||/[.!?]\s+$/.test(b)||/\n$/.test(b);
  }
  setShift(want?'once':'off');
}

/* ---------- klávesy ---------- */
function keepFocus(){if(cur&&document.activeElement!==cur){try{cur.focus({preventScroll:true});}catch(e){}}}
function act(b){
  if(b.dataset.ch){
    var c=b.dataset.ch;
    if(!b.dataset.raw&&shift!=='off')c=c.toLocaleUpperCase('cs');
    insert(c);
    if(shift==='once'&&!b.dataset.raw)setShift('off');
    autoShift();return;
  }
  switch(b.dataset.id){
    case 'back' :backspace();autoShift();break;
    case 'space':insert(' ');autoShift();break;
    case 'clear':clearAll();autoShift();break;
    case 'enter':pressEnter();break;
    case 'hide' :hide(true);break;
    case 'left' :caret(-1);autoShift();break;
    case 'right':caret(1);autoShift();break;
    case 'sym'  :layer=(layer==='sym')?'abc':'sym';render();break;
    case 'shift':
      var now=Date.now();
      if(shift==='caps')setShift('off');
      else if(shift==='once'&&now-lastShiftTap<450)setShift('caps');
      else setShift(shift==='once'?'off':'once');
      lastShiftTap=now;break;
  }
  keepFocus();
}
function closePop(){if(popEl){popEl.remove();popEl=null;}}
function openPop(b){
  closePop();
  var up=shift!=='off';popEl=mk('div','vk-pop');
  b.dataset.dia.split('').forEach(function(v){
    var x=mk('button','vk-k');x.type='button';x.tabIndex=-1;
    x.dataset.v=up?v.toLocaleUpperCase('cs'):v;x.textContent=x.dataset.v;popEl.appendChild(x);
  });
  kb.appendChild(popEl);
  var s=scaleNow(),kr=kb.getBoundingClientRect(),br=b.getBoundingClientRect(),pw=popEl.offsetWidth;
  var left=(br.left-kr.left+br.width/2)/s-pw/2;
  left=Math.max(6,Math.min(kr.width/s-pw-6,left));
  popEl.style.left=left+'px';popEl.style.bottom=((kr.bottom-br.top)/s+6)+'px';
}
function pickV(v){
  insert(v.dataset.v);
  if(shift==='once')setShift('off');
  closePop();autoShift();keepFocus();
}
function bindKeys(){
  var holdT=null,holdI=null,lpT=null,a0=null;
  function stopRep(){clearTimeout(holdT);clearInterval(holdI);holdT=holdI=null;}
  function flush(){if(a0&&a0.pend){clearTimeout(lpT);a0.pend=false;act(a0.b);}}
  function hot(e){
    var el=document.elementFromPoint(e.clientX,e.clientY),v=el&&el.closest?el.closest('[data-v]'):null;
    if(popEl)[].forEach.call(popEl.children,function(x){x.classList.toggle('hot',x===v);});
    return v;
  }
  kb.addEventListener('pointerdown',function(e){
    e.preventDefault();
    var b=e.target.closest?e.target.closest('.vk-k'):null;
    if(popEl){
      if(b&&b.dataset.v!==undefined){b.classList.add('down');a0=null;pickV(b);return;}
      closePop();
    }
    if(!b)return;
    flush();
    try{kb.setPointerCapture(e.pointerId);}catch(_){}
    b.classList.add('down');
    try{navigator.vibrate&&navigator.vibrate(8);}catch(_){}
    if(b.dataset.dia){
      a0={b:b,pend:true};
      lpT=setTimeout(function(){a0.pend=false;a0.popped=true;openPop(b);},330);
    }else{
      a0={b:b};act(b);
      if(b.dataset.rep){stopRep();holdT=setTimeout(function(){holdI=setInterval(function(){act(b);},70);},420);}
    }
  });
  kb.addEventListener('pointermove',function(e){if(a0&&a0.popped&&popEl)hot(e);});
  function up(e){
    stopRep();
    [].forEach.call(kb.querySelectorAll('.down'),function(x){x.classList.remove('down');});
    if(!a0)return;
    var a=a0;a0=null;
    if(a.pend){clearTimeout(lpT);if(e.type==='pointerup')act(a.b);}
    else if(a.popped&&popEl&&e.type==='pointerup'){var v=hot(e);if(v)pickV(v);}
  }
  kb.addEventListener('pointerup',up);
  kb.addEventListener('pointercancel',up);
}

/* ---------- zobrazení / skrytí ---------- */
function setPad(px){
  var m=document.querySelector('main')||document.body;if(!m)return;
  m.style.paddingBottom=px?px+'px':'';pad=px;
}
function revealField(){
  var el=cur;if(!el||!kb.classList.contains('open'))return;
  var m=document.querySelector('main');if(!m||!m.contains(el))return;
  var s=scaleNow(),er=el.getBoundingClientRect(),mr=m.getBoundingClientRect(),kr=kb.getBoundingClientRect();
  var limit=kr.top-18*s,top=mr.top+12*s;
  if(er.bottom>limit)m.scrollTop+=(er.bottom-limit)/s+6;
  else if(er.top<top)m.scrollTop-=(top-er.top)/s+6;
}
function show(el){
  var open=kb.classList.contains('open'),fresh=(el!==cur)||!open;
  cur=el;
  var hn=kb.querySelector('.vk-hint');if(hn)hn.textContent=el.getAttribute('placeholder')||'';
  if(!open){shift='off';kb.classList.add('open');kb.setAttribute('aria-hidden','false');}
  if(fresh){
    var t=(el.getAttribute('type')||'text').toLowerCase();
    mode=(t==='tel'||t==='number')?'num':(t==='email'||t==='url')?t:'text';
    layer=mode==='num'?'num':'abc';
    kb.classList.toggle('num',mode==='num');
    render();
  }
  setPad(Math.ceil(kb.getBoundingClientRect().height/scaleNow())+6);
  autoShift();
  setTimeout(revealField,30);setTimeout(revealField,260);
}
function hide(blur){
  if(!kb)return;
  closePop();kb.classList.remove('open');kb.setAttribute('aria-hidden','true');setPad(0);
  if(blur&&cur){try{cur.blur();}catch(e){}}
  cur=null;
}

/* ---------- vazba na stránku ---------- */
function markInput(el){if(isText(el)){if(el.getAttribute('inputmode')!=='none')el.setAttribute('inputmode','none');el.setAttribute('virtualkeyboardpolicy','manual');}}
function markAll(root){
  if(root.nodeType!==1)return;
  markInput(root);
  var l=root.querySelectorAll?root.querySelectorAll('input,textarea'):[];
  for(var i=0;i<l.length;i++)markInput(l[i]);
}
function init(){
  if(document.getElementById('vkb'))return;
  build();markAll(document.body);
  new MutationObserver(function(ms){
    ms.forEach(function(m){for(var i=0;i<m.addedNodes.length;i++)markAll(m.addedNodes[i]);});
  }).observe(document.body,{childList:true,subtree:true});
  document.addEventListener('focusin',function(e){if(isText(e.target))show(e.target);});
  document.addEventListener('focusout',function(e){
    if(!isText(e.target))return;
    setTimeout(function(){if(!isText(document.activeElement))hide(false);},160);
  });
  document.addEventListener('click',function(e){if(isText(e.target)&&!kb.classList.contains('open'))show(e.target);},true);
  window.addEventListener('resize',function(){if(kb.classList.contains('open')){setPad(Math.ceil(kb.getBoundingClientRect().height/scaleNow())+6);revealField();}});
  setInterval(function(){
    if(!kb.classList.contains('open'))return;
    var idle=document.getElementById('idle');
    if(!visible(cur)||(idle&&idle.style.display==='flex'))hide(true);
  },400);
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
