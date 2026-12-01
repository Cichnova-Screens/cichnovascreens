(function(){
const K='/kiosk/api.php';
const e=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
async function napi(op,body,q){
 const r=await fetch(`${K}?resource=notes&op=${op}${q||''}`,{method:body?'POST':'GET',credentials:'include',cache:'no-store',headers:body?{'Content-Type':'application/json'}:{},body:body?JSON.stringify(body):undefined});
 const d=await r.json().catch(()=>({}));
 if(r.status===401){location.replace('login.html?next='+encodeURIComponent(location.hash||'#x-notes'));throw new Error('Přihlášení vypršelo.')}
 if(!r.ok)throw new Error(d.error||'Chyba serveru ('+r.status+')');
 return d;
}
const COLORS=[['','Bez barvy','#9a9aa5'],['orange','Oranžová','#ed6b06'],['blue','Modrá','#00a0dd'],['green','Zelená','#1a9d55'],['pink','Růžová','#db2777'],['violet','Fialová','#7c3aed'],['yellow','Žlutá','#d9a406']];
const HEX=Object.fromEntries(COLORS.map(c=>[c[0],c[2]]));
const PRI=['Běžná','Důležitá','Naléhavá'];
const IC={
 check:'<svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
 edit:'<svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>',
 trash:'<svg viewBox="0 0 24 24"><path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>',
 pin:'<svg viewBox="0 0 24 24"><path d="M12 17v5M9 3h6l-1 6 3 3v2H7v-2l3-3z"/></svg>',
 lock:'<svg viewBox="0 0 24 24"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>',
 team:'<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M17 4a4 4 0 0 1 0 8M22 21a6 6 0 0 0-4-5.6"/></svg>',
 plus:'<svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>',
 flag:'<svg viewBox="0 0 24 24"><path d="M5 22V4M5 4h11l-2 4 2 4H5"/></svg>',
 cal:'<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>',
 search:'<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>'
};
let ITEMS=[],FILTER='open',QUERY='',ADD={due:'',priority:0,shared:true},EDIT=0,READY=false,TMR=0,SIG='';
const PEND={},TIMERS={};
const pad=n=>String(n).padStart(2,'0');
const ymd=d=>d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate());
const dayDiff=s=>{const [y,m,d]=s.split('-').map(Number),t=new Date();return Math.round((Date.UTC(y,m-1,d)-Date.UTC(t.getFullYear(),t.getMonth(),t.getDate()))/864e5)};
function dueLabel(s,done){
 const n=dayDiff(s),d=new Date(s+'T00:00:00');
 if(done)return {text:d.toLocaleDateString('cs-CZ',{day:'numeric',month:'numeric'}),cls:''};
 if(n<0)return {text:'Po termínu · '+(-n)+(-n===1?' den':-n<5?' dny':' dní'),cls:'late'};
 if(n===0)return {text:'Dnes',cls:'today'};
 if(n===1)return {text:'Zítra',cls:'soon'};
 if(n<7)return {text:d.toLocaleDateString('cs-CZ',{weekday:'long'}),cls:'soon'};
 return {text:d.toLocaleDateString('cs-CZ',d.getFullYear()===new Date().getFullYear()?{day:'numeric',month:'numeric'}:{day:'numeric',month:'numeric',year:'numeric'}),cls:''};
}
const ago=ts=>{const s=Math.max(0,Math.floor(Date.now()/1000)-ts);return s<60?'právě teď':s<3600?'před '+Math.floor(s/60)+' min':s<86400?'před '+Math.floor(s/3600)+' h':'před '+Math.floor(s/86400)+' dny'};
const tasks=()=>ITEMS.filter(x=>x.kind==='task');
const notes=()=>ITEMS.filter(x=>x.kind==='note');
const openT=()=>tasks().filter(x=>!x.done);
const sortOpen=a=>a.slice().sort((x,y)=>y.priority-x.priority||(x.due&&y.due?x.due.localeCompare(y.due):x.due?-1:y.due?1:0)||y.sort-x.sort);
const sortDone=a=>a.slice().sort((x,y)=>y.dts-x.dts||y.id-x.id);
const sig=()=>ITEMS.map(x=>x.id+':'+x.uts+':'+(x.done?1:0)).join('|');
const upd=(id,patch)=>{const i=ITEMS.findIndex(x=>x.id===id);if(i>=0)ITEMS[i]={...ITEMS[i],...patch};return i};
const fail=x=>toast(x.message||String(x));

function badge(){
 const b=document.getElementById('nbTasks');if(!b)return;
 const o=openT(),late=o.filter(x=>x.due&&dayDiff(x.due)<0).length;
 b.hidden=!o.length;b.textContent=o.length;b.classList.toggle('late',late>0);b.title=late?late+' po termínu':o.length+' otevřených';
}
async function load(){
 ITEMS=await napi('list');SIG=sig();READY=true;badge();
}

function taskRow(t){
 if(EDIT===t.id)return `<li class="nt-task nt-editing" data-id="${t.id}"><form class="nt-ef" data-a="tsave">
  <input class="nt-in" name="title" value="${e(t.title)}" maxlength="255" aria-label="Název úkolu" required>
  <div class="nt-opts"><label class="nt-o">${IC.cal}<input type="date" name="due" value="${e(t.due)}" aria-label="Termín"></label>
  <label class="nt-o">${IC.flag}<select name="priority" aria-label="Priorita">${PRI.map((p,i)=>`<option value="${i}" ${t.priority===i?'selected':''}>${p}</option>`).join('')}</select></label>
  <span class="nt-sp"></span><button type="button" class="btn" data-a="tcancel">Zrušit</button><button class="btn pr">Uložit</button></div></form></li>`;
 const dl=t.due?dueLabel(t.due,t.done):null;
 const meta=[t.priority?`<span class="nt-pri p${t.priority}">${IC.flag}${PRI[t.priority]}</span>`:'',dl?`<span class="nt-due ${dl.cls}">${IC.cal}${e(dl.text)}</span>`:'',
  !t.shared?`<span class="nt-sc">${IC.lock}Jen já</span>`:(!t.mine&&t.author?`<span>od ${e(t.author)}</span>`:''),
  t.done&&t.done_by?`<span>hotovo: ${e(t.done_by)}</span>`:''].filter(Boolean).join('');
 return `<li class="nt-task${t.done?' done':''}" data-id="${t.id}">
  <button type="button" class="nt-chk" data-a="tdone" role="checkbox" aria-checked="${t.done}" aria-label="${t.done?'Vrátit mezi otevřené':'Označit jako hotové'}">${IC.check}</button>
  <div class="nt-tm"><span class="nt-tt" data-a="tedit" tabindex="0" title="Upravit">${e(t.title)}</span>${meta?`<div class="nt-meta">${meta}</div>`:''}</div>
  <div class="nt-act"><button type="button" class="nt-ib" data-a="tedit" title="Upravit" aria-label="Upravit">${IC.edit}</button><button type="button" class="nt-ib dn" data-a="tdel" title="Smazat" aria-label="Smazat">${IC.trash}</button></div></li>`;
}
function drawTasks(){
 const box=document.getElementById('nt-tl');if(!box)return;
 const all=tasks(),o=all.filter(x=>!x.done),dn=all.filter(x=>x.done);
 const list=FILTER==='open'?sortOpen(o):FILTER==='done'?sortDone(dn):[...sortOpen(o),...sortDone(dn)];
 box.innerHTML=list.length?list.map(taskRow).join(''):`<li class="nt-empty">${FILTER==='done'?'Zatím nic nebylo odškrtnuto.':all.length&&FILTER==='open'?'Všechno hotovo. Dobrá práce.':'Žádné úkoly. Napište první do pole nahoře.'}</li>`;
 const pct=all.length?Math.round(dn.length/all.length*100):0;
 const p=document.getElementById('nt-prog');if(p){p.querySelector('i').style.width=pct+'%';p.querySelector('span').textContent=all.length?`${dn.length} z ${all.length} hotovo`:'Bez úkolů'}
 const c=document.getElementById('nt-cnt');if(c)c.innerHTML=`<button class="${FILTER==='open'?'on':''}" data-a="tfilter" data-v="open">Otevřené ${o.length}</button><button class="${FILTER==='done'?'on':''}" data-a="tfilter" data-v="done">Hotové ${dn.length}</button><button class="${FILTER==='all'?'on':''}" data-a="tfilter" data-v="all">Vše</button>`;
 const cl=document.getElementById('nt-clear');if(cl)cl.hidden=!dn.length;
 badge();
}
function noteCard(n){
 const ed=n.uts?`upraveno ${ago(n.uts)}`:'';
 return `<article class="nt-note" data-id="${n.id}" style="--nc:${HEX[n.color]||HEX['']}" data-c="${e(n.color)}">
  <div class="nt-nh"><input class="nt-nt" data-f="title" value="${e(n.title)}" placeholder="Nadpis" maxlength="255" aria-label="Nadpis poznámky"><button type="button" class="nt-ib${n.pinned?' on':''}" data-a="npin" title="${n.pinned?'Odepnout':'Připnout nahoru'}" aria-pressed="${n.pinned}" aria-label="Připnout">${IC.pin}</button></div>
  <textarea class="nt-nb" data-f="body" placeholder="Pište sem…" aria-label="Text poznámky" rows="3">${e(n.body)}</textarea>
  <div class="nt-nf"><div class="nt-cols" role="group" aria-label="Barva">${COLORS.map(c=>`<button type="button" class="nt-dot${n.color===c[0]?' on':''}" data-a="ncolor" data-c="${c[0]}" style="--c:${c[2]}" title="${c[1]}" aria-label="${c[1]}"></button>`).join('')}</div>
   <span class="nt-st" data-st></span>
   <button type="button" class="nt-ib${n.shared?'':' on'}" data-a="nshare" ${n.mine?'':'disabled'} title="${n.shared?'Vidí všichni správci – kliknutím jen pro mě':'Vidíte jen vy – kliknutím sdílet'}" aria-label="Sdílení">${n.shared?IC.team:IC.lock}</button>
   <button type="button" class="nt-ib dn" data-a="ndel" title="Smazat poznámku" aria-label="Smazat poznámku">${IC.trash}</button></div>
  <div class="nt-nm">${[n.mine?'':'od '+e(n.author),ed].filter(Boolean).join(' · ')}</div></article>`;
}
function drawNotes(){
 const box=document.getElementById('nt-nl');if(!box)return;
 const q=QUERY.trim().toLowerCase();
 let list=notes().filter(n=>!q||(n.title+' '+n.body).toLowerCase().includes(q));
 list=list.slice().sort((a,b)=>(b.pinned-a.pinned)||(b.uts-a.uts)||(b.id-a.id));
 box.innerHTML=list.length?list.map(noteCard).join(''):`<div class="nt-empty">${q?'Nic nenalezeno.':'Zatím tu nic není. Zapište si postup, kontakt na dodavatele nebo číslo místnosti – co se nevejde do úkolu.'}</div>`;
 box.querySelectorAll('.nt-nb').forEach(grow);
}
function grow(t){t.style.height='auto';t.style.height=Math.min(420,Math.max(84,t.scrollHeight+2))+'px'}

function addBar(){
 return `<form class="nt-add" id="nt-add" data-a="tadd" autocomplete="off">
  <div class="nt-addr"><input class="nt-in" id="nt-new" placeholder="Co je potřeba udělat?" maxlength="255" aria-label="Nový úkol"><button class="btn pr nt-go" title="Přidat úkol">${IC.plus}Přidat</button></div>
  <div class="nt-opts"><label class="nt-o">${IC.cal}<input type="date" id="nt-due" value="${e(ADD.due)}" aria-label="Termín"></label>
  <label class="nt-o">${IC.flag}<select id="nt-pri" aria-label="Priorita">${PRI.map((p,i)=>`<option value="${i}" ${ADD.priority===i?'selected':''}>${p}</option>`).join('')}</select></label>
  <button type="button" class="nt-o nt-tg" data-a="tscope" aria-pressed="${!ADD.shared}" title="${ADD.shared?'Úkol uvidí všichni správci':'Úkol uvidíte jen vy'}">${ADD.shared?IC.team+'Sdílený':IC.lock+'Jen já'}</button></div></form>`;
}
function page(){
 return `<div class="pgx nt"><div class="ph"><div><h2>Poznámky a úkoly</h2><p>Společná nástěnka správců. Úkoly se odklikávají, poznámky se ukládají samy. Co označíte „Jen já", vidíte pouze vy.</p></div></div>
 <div class="nt-grid">
  <section class="cx nt-tc"><div class="nt-hd"><h3>Úkoly</h3><div class="nt-prog" id="nt-prog"><b><i></i></b><span></span></div></div>
   ${addBar()}
   <div class="seg nt-seg" id="nt-cnt"></div>
   <ul class="nt-tl" id="nt-tl" aria-live="polite"></ul>
   <div class="nt-foot"><button class="btn dn" id="nt-clear" data-a="tclear" hidden>Smazat hotové</button></div></section>
  <section class="cx nt-nc"><div class="nt-hd"><h3>Poznámky</h3><label class="nt-sr">${IC.search}<input type="search" id="nt-q" value="${e(QUERY)}" placeholder="Hledat v poznámkách" aria-label="Hledat v poznámkách"></label><button class="btn pr" data-a="nnew">${IC.plus}Nová poznámka</button></div>
   <div class="nt-nl" id="nt-nl"></div></section></div></div>`;
}

function status(card,txt,keep){
 const s=card&&card.querySelector('[data-st]');if(!s)return;
 s.textContent=txt;s.classList.toggle('err',txt==='Nepodařilo se uložit');
 clearTimeout(s._t);if(!keep)s._t=setTimeout(()=>{s.textContent=''},1600);
}
function queueSave(id,card){
 clearTimeout(TIMERS[id]);PEND[id]=1;status(card,'Ukládám…',true);
 TIMERS[id]=setTimeout(async()=>{
  const n=ITEMS.find(x=>x.id===id);if(!n){delete PEND[id];return}
  try{
   const r=await napi('update',{id,title:n.title,body:n.body});
   if(r&&r.id){const i=ITEMS.findIndex(x=>x.id===id);if(i>=0)ITEMS[i].uts=r.uts}
   SIG=sig();delete PEND[id];status(card,'Uloženo');
   const m=card&&card.querySelector('.nt-nm');if(m)m.textContent=[n.mine?'':'od '+n.author,'upraveno právě teď'].filter(Boolean).join(' · ');
  }catch(x){delete PEND[id];status(card,'Nepodařilo se uložit',true);fail(x)}
 },700);
}

async function act(a,el,ev){
 const row=el.closest('[data-id]'),id=row?+row.dataset.id:0;
 try{
  if(a==='tfilter'){FILTER=el.dataset.v;drawTasks();return}
  if(a==='tscope'){ADD.shared=!ADD.shared;ADD.due=document.getElementById('nt-due').value;ADD.priority=+document.getElementById('nt-pri').value;const f=document.getElementById('nt-add');const keep=document.getElementById('nt-new').value;f.outerHTML=addBar();const inp=document.getElementById('nt-new');inp.value=keep;inp.focus();return}
  if(a==='tdone'){
   const t=ITEMS.find(x=>x.id===id);if(!t)return;const v=!t.done;
   upd(id,{done:v,dts:v?Math.floor(Date.now()/1000):0,done_by:''});
   if(v&&row){row.classList.add('done');el.setAttribute('aria-checked','true');await new Promise(r=>setTimeout(r,260))}
   drawTasks();
   try{const r=await napi('update',{id,done:v});upd(id,r);SIG=sig();drawTasks();widgetRefresh()}catch(x){upd(id,{done:!v});drawTasks();fail(x)}
   return}
  if(a==='tedit'){EDIT=id;drawTasks();const i=document.querySelector(`[data-id="${id}"] input[name=title]`);if(i){i.focus();i.setSelectionRange(i.value.length,i.value.length)}return}
  if(a==='tcancel'){EDIT=0;drawTasks();return}
  if(a==='tdel'){
   const t=ITEMS.find(x=>x.id===id);
   if(!await ask({title:'Smazat úkol?',text:t?t.title:'',ok:'Smazat'}))return;
   await napi('delete',{id});ITEMS=ITEMS.filter(x=>x.id!==id);SIG=sig();drawTasks();widgetRefresh();return}
  if(a==='tclear'){
   const n=tasks().filter(x=>x.done).length;
   if(!await ask({title:'Smazat hotové úkoly?',text:n+(n===1?' úkol bude odstraněn.':' úkolů bude odstraněno.'),ok:'Smazat'}))return;
   await napi('clear_done',{});ITEMS=ITEMS.filter(x=>!(x.kind==='task'&&x.done));SIG=sig();drawTasks();widgetRefresh();return}
  if(a==='nnew'){
   const n=await napi('create',{kind:'note',title:'Nová poznámka',body:'',shared:true});
   ITEMS.unshift(n);SIG=sig();QUERY='';const q=document.getElementById('nt-q');if(q)q.value='';drawNotes();
   const t=document.querySelector(`.nt-note[data-id="${n.id}"] .nt-nt`);if(t){t.focus();t.select()}return}
  if(a==='ndel'){
   const n=ITEMS.find(x=>x.id===id);
   if((n&&(n.title.trim()||n.body.trim()))&&!await ask({title:'Smazat poznámku?',text:n.title||n.body.slice(0,80),ok:'Smazat'}))return;
   clearTimeout(TIMERS[id]);delete PEND[id];await napi('delete',{id});ITEMS=ITEMS.filter(x=>x.id!==id);SIG=sig();drawNotes();return}
  if(a==='npin'){const n=ITEMS.find(x=>x.id===id);const r=await napi('update',{id,pinned:!n.pinned});upd(id,r);SIG=sig();drawNotes();return}
  if(a==='ncolor'){const r=await napi('update',{id,color:el.dataset.c});upd(id,r);SIG=sig();row.style.setProperty('--nc',HEX[el.dataset.c]||HEX['']);row.dataset.c=el.dataset.c;row.querySelectorAll('.nt-dot').forEach(d=>d.classList.toggle('on',d.dataset.c===el.dataset.c));return}
  if(a==='nshare'){const n=ITEMS.find(x=>x.id===id);const r=await napi('update',{id,shared:!n.shared});upd(id,r);SIG=sig();drawNotes();toast(r.shared?'Poznámku nyní vidí všichni správci':'Poznámku vidíte jen vy');return}
 }catch(x){fail(x)}
}
async function submitAdd(){
 const i=document.getElementById('nt-new'),title=i.value.trim();
 if(!title){i.focus();return}
 ADD.due=document.getElementById('nt-due').value;ADD.priority=+document.getElementById('nt-pri').value;
 try{
  const t=await napi('create',{kind:'task',title,due:ADD.due,priority:ADD.priority,shared:ADD.shared});
  ITEMS.unshift(t);SIG=sig();ADD.due='';ADD.priority=0;
  const f=document.getElementById('nt-add');f.outerHTML=addBar();document.getElementById('nt-new').focus();
  if(FILTER==='done')FILTER='open';drawTasks();widgetRefresh();
 }catch(x){fail(x)}
}
async function saveEdit(form){
 const row=form.closest('[data-id]'),id=+row.dataset.id,fd=new FormData(form),title=String(fd.get('title')||'').trim();
 if(!title)return toast('Název úkolu nesmí být prázdný.');
 try{const r=await napi('update',{id,title,due:String(fd.get('due')||''),priority:+fd.get('priority')});upd(id,r);SIG=sig();EDIT=0;drawTasks();widgetRefresh()}catch(x){fail(x)}
}
function typing(){const a=document.activeElement;return !!(a&&a.closest&&a.closest('#nt-nl')&&/INPUT|TEXTAREA/.test(a.tagName))||EDIT||Object.keys(PEND).length}
async function tick(){
 if(location.hash!=='#x-notes'||!document.getElementById('nt-tl'))return;
 if(!document.hidden&&!typing()){
  try{const l=await napi('list');const s=l.map(x=>x.id+':'+x.uts+':'+(x.done?1:0)).join('|');if(s!==SIG&&!typing()){ITEMS=l;SIG=s;drawTasks();drawNotes()}}catch(x){}
 }
 TMR=setTimeout(tick,15000);
}

let BOUND=false;
function bind(){
 if(BOUND)return;BOUND=true;
 const on=()=>!!document.getElementById('nt-tl');
 vo.addEventListener('click',ev=>{if(!on())return;const el=ev.target.closest('[data-a]');if(!el||el.tagName==='FORM'||el.disabled)return;ev.preventDefault();act(el.dataset.a,el,ev)});
 vo.addEventListener('submit',ev=>{if(!on())return;const f=ev.target.closest('form[data-a]');if(!f)return;ev.preventDefault();if(f.dataset.a==='tadd')submitAdd();else if(f.dataset.a==='tsave')saveEdit(f)});
 vo.addEventListener('input',ev=>{
  if(!on())return;
  const t=ev.target;
  if(t.id==='nt-q'){QUERY=t.value;drawNotes();return}
  const f=t.dataset&&t.dataset.f,card=t.closest&&t.closest('.nt-note');
  if(f&&card){const id=+card.dataset.id;upd(id,{[f]:t.value});if(f==='body')grow(t);queueSave(id,card)}
 });
 vo.addEventListener('keydown',ev=>{
  if(!on())return;
  if(ev.key==='Escape'&&EDIT){EDIT=0;drawTasks();return}
  if((ev.key==='Enter'||ev.key===' ')&&ev.target.classList&&ev.target.classList.contains('nt-tt')){ev.preventDefault();act('tedit',ev.target)}
 });
}

async function section(){
 clearTimeout(TMR);
 vo.innerHTML='<div class="pgx"><div class="emp">Načítám…</div></div>';
 try{await load()}catch(x){vo.innerHTML='<div class="pgx"><div class="emp">Poznámky se nepodařilo načíst: '+e(x.message)+'</div></div>';return}
 EDIT=0;vo.innerHTML=page();drawTasks();drawNotes();
 bind();
 TMR=setTimeout(tick,15000);
}

function widgetHTML(){
 const o=sortOpen(openT()),late=o.filter(x=>x.due&&dayDiff(x.due)<0).length;
 return `<div class="nt-wh"><h3>Úkoly</h3><span class="nt-wc${late?' late':''}">${o.length?o.length+' otevřených'+(late?' · '+late+' po termínu':''):'vše hotovo'}</span><a class="nt-wl" href="#x-notes">Všechny úkoly a poznámky</a></div>
 <form class="nt-wa" data-w="add" autocomplete="off"><input class="nt-in" placeholder="Rychlý úkol – Enter přidá" maxlength="255" aria-label="Rychlý úkol"></form>
 <ul class="nt-tl nt-wlst">${o.slice(0,5).map(t=>{const dl=t.due?dueLabel(t.due,false):null;return `<li class="nt-task" data-id="${t.id}"><button type="button" class="nt-chk" data-w="done" role="checkbox" aria-checked="false" aria-label="Označit jako hotové">${IC.check}</button><div class="nt-tm"><span class="nt-tt">${e(t.title)}</span>${dl?`<div class="nt-meta"><span class="nt-due ${dl.cls}">${IC.cal}${e(dl.text)}</span></div>`:''}</div></li>`}).join('')||'<li class="nt-empty">Žádné otevřené úkoly.</li>'}${o.length>5?`<li class="nt-more"><a href="#x-notes">+ ještě ${o.length-5}</a></li>`:''}</ul>`;
}
function widgetDraw(){
 const box=document.getElementById('dashTasks');if(!box)return;
 box.innerHTML=widgetHTML();
 box.onclick=async ev=>{const b=ev.target.closest('[data-w="done"]');if(!b)return;const id=+b.closest('[data-id]').dataset.id;
  b.setAttribute('aria-checked','true');b.closest('.nt-task').classList.add('done');
  try{const r=await napi('update',{id,done:true});upd(id,r);SIG=sig();setTimeout(widgetDraw,260);badge()}catch(x){fail(x);widgetDraw()}};
 box.onsubmit=async ev=>{ev.preventDefault();const i=ev.target.querySelector('input'),title=i.value.trim();if(!title)return;
  try{const t=await napi('create',{kind:'task',title,shared:true});ITEMS.unshift(t);SIG=sig();widgetDraw();badge();const n=document.querySelector('#dashTasks input');if(n)n.focus()}catch(x){fail(x)}};
}
async function widget(){
 const box=document.getElementById('dashTasks');if(!box)return;
 if(!READY){box.innerHTML='<div class="hint">Načítám úkoly…</div>'}else widgetDraw();
 try{await load();widgetDraw()}catch(x){const b=document.getElementById('dashTasks');if(b)b.innerHTML='<div class="hint">Úkoly se nepodařilo načíst.</div>'}
}
function widgetRefresh(){if(document.getElementById('dashTasks'))widgetDraw()}
async function badgeLoad(){try{await load()}catch(x){}}

window.NOTESW=widget;
window.NOTESBADGE=badgeLoad;
window.NATIVE=Object.assign(window.NATIVE||{},{notes:section});
})();
