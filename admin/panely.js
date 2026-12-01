/* admin/panely.js – editor bloků panelů Áčko a Extra touch (přesouvání, zapnutí/vypnutí, doba, plakáty, texty)
   + po uložení nabídne propsání změn do druhého panelu (a naopak). Ukládá přes /screens/api.php?op=panelsave */
(function(){
const API='/screens/api.php',KEYS=['acko','extratouch'],NAME={acko:'Áčko',extratouch:'Extra touch'},GEN={acko:'Áčka',extratouch:'Extra touche'},PT=window.PANEL_TYPES;
const e=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const cl=o=>JSON.parse(JSON.stringify(o)),same=(a,b)=>JSON.stringify(a)===JSON.stringify(b);
const nid=()=>'b'+Math.random().toString(36).slice(2,8),oth=k=>k==='acko'?'extratouch':'acko';
const $q=s=>document.querySelector(s),lab=b=>b.name||(PT[b.type]||PT.text).t;
let SV=null,D=null,CUR='acko',SEL=null,rev=0,fr=null,ro=null;
const dirty=k=>!same(D[k],SV[k]);
const PROPS=['name','on','dur','url','urls','title','body','kick','t1','t2','em','sub','items'],ne=(a,b)=>JSON.stringify(a)!==JSON.stringify(b);

/* ---------- styly ---------- */
if(!document.getElementById('pny-css')){const st=document.createElement('style');st.id='pny-css';st.textContent=`
.pn-grid{display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:18px;align-items:start}
@media(max-width:1020px){.pn-grid{grid-template-columns:1fr}}
.pn-top{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px}.pn-top h3{margin:0!important}
.pn-list{display:flex;flex-direction:column;gap:8px}
.pb{display:flex;align-items:center;gap:10px;padding:8px 12px 8px 8px;border:1px solid var(--bd);border-radius:14px;background:var(--bg);transition:border-color .15s,box-shadow .15s,opacity .15s;user-select:none}
.pb:hover{border-color:rgba(237,107,6,.5)}.pb.sel{border-color:var(--pr);box-shadow:var(--ring)}.pb.off{opacity:.55}
.pb.drag{position:relative;z-index:6;background:var(--bg2);border-color:var(--pr);box-shadow:0 16px 36px rgba(0,0,0,.35);cursor:grabbing;opacity:1}
.pb-h{cursor:grab;touch-action:none;color:var(--tx2);font-size:20px;line-height:1;padding:10px 6px;border-radius:8px}.pb-h:hover{color:var(--pr);background:rgba(237,107,6,.1)}
.pb-n{width:22px;text-align:center;font-weight:700;color:var(--tx2);font-size:12px;flex:none}
.pb-i{width:46px;height:46px;border-radius:11px;overflow:hidden;background:var(--bg3);display:grid;place-items:center;font-size:22px;flex:none}.pb-i img{width:100%;height:100%;object-fit:cover}
.pb-m{flex:1;min-width:0}.pb-m small{display:block;color:var(--tx2);font-size:11.5px;padding:0 6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pny .pb-name{border-color:transparent!important;background:transparent!important;padding:4px 6px!important;font-weight:600;font-size:14px}
.pny .pb-name:hover{border-color:var(--bd)!important}.pny .pb-name:focus{background:var(--bg2)!important}
.pb-d{display:flex;align-items:center;gap:4px;color:var(--tx2);font-size:12px;flex:none}.pny .pb-d input{width:62px!important;padding:6px 6px!important;text-align:center}
.sw{width:42px;height:24px;border-radius:99px;border:0;background:var(--bg3);position:relative;cursor:pointer;flex:none;transition:background .2s}
.sw::after{content:"";position:absolute;top:3px;left:3px;width:18px;height:18px;border-radius:50%;background:#fff;transition:left .2s;box-shadow:0 1px 3px rgba(0,0,0,.35)}.sw.on{background:var(--pr)}.sw.on::after{left:21px}
.pb-a{display:flex;gap:4px;flex:none}.ibx{border:1px solid var(--bd);background:var(--bg2);border-radius:9px;width:30px;height:30px;cursor:pointer;font-size:12px;color:var(--tx);padding:0}.ibx:hover{border-color:var(--pr);color:var(--pr)}
.pn-pv{position:sticky;top:16px}
.pn-frame{position:relative;width:100%;max-width:340px;margin:0 auto;aspect-ratio:1080/1920;border-radius:18px;overflow:hidden;background:#0b1020;border:6px solid #1b1b22;box-shadow:0 18px 50px rgba(0,0,0,.35)}
.pn-frame iframe{position:absolute;left:0;top:0;width:1080px;height:1920px;border:0;transform-origin:0 0}
.pst{font-size:12.5px;font-weight:700;padding:5px 12px;border-radius:99px;background:var(--bg3);color:var(--tx2)}.pst.w{background:rgba(237,107,6,.14);color:var(--pr)}.pst.g{background:rgba(26,157,85,.14);color:var(--ok)}
.pn-md{width:min(540px,94vw)!important}.pn-md textarea{width:100%;padding:10px 13px;border:1px solid var(--bd);border-radius:11px;background:var(--bg);color:var(--tx);outline:none;min-height:120px;resize:vertical}
.pn-md textarea:focus{border-color:var(--pr);box-shadow:var(--ring)}.pn-mt{color:var(--tx2);font-size:13.5px;line-height:1.5;margin:0 0 4px}.pn-mt ul{margin:8px 0 0;padding-left:20px;color:var(--tx)}.pn-mt li{margin:3px 0}
.pn-mb{display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;margin-top:18px}.pn-ex{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}.pn-ex select{flex:1;min-width:180px}.pn-pk{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;max-height:220px;overflow:auto;margin-top:6px;padding:2px}.pn-pt{padding:0;border:2px solid var(--bd);border-radius:8px;overflow:hidden;background:var(--bg3);aspect-ratio:1;cursor:pointer;display:block}.pn-pt:hover{border-color:var(--tx2)}.pn-pt.on{border-color:var(--pr)}.pn-pt img{display:block;width:100%;height:100%;object-fit:cover;pointer-events:none}
`;document.head.appendChild(st);}
if(!document.getElementById('pny-css2')){const st=document.createElement('style');st.id='pny-css2';st.textContent=`
.pny .pn-grid{grid-template-columns:minmax(0,1fr) 340px;gap:32px}
.pny .pn-top{margin-bottom:10px}
.pny .pn-list{gap:0;border-top:1px solid var(--bd)}
.pny .pb{border:0;border-bottom:1px solid var(--bd);border-radius:0;background:none;padding:10px 4px;gap:14px;box-shadow:none}
.pny .pb:hover{background:rgba(127,127,140,.06);border-color:var(--bd)}.pny .pb.sel{background:rgba(237,107,6,.07);box-shadow:inset 3px 0 0 var(--pr);border-color:var(--bd)}
.pny .pb.drag{background:var(--bg2);border:1px solid var(--pr);border-radius:12px}
.pny .pb-i{width:40px;height:40px;border-radius:9px}.pny .pb-n{display:none}
.pny .pb-h{opacity:.45;font-size:18px}.pny .pb:hover .pb-h{opacity:1}
.pny .pb-m small{padding:0 6px}
.pny .pb-d input{width:56px!important;border-color:transparent!important;background:transparent!important}.pny .pb-d input:hover,.pny .pb-d input:focus{border-color:var(--bd)!important}
.pny .pb-a{gap:2px}.pny .ibx{border:0;background:none;color:var(--tx2);width:30px;height:30px;display:grid;place-items:center;opacity:.55;border-radius:8px}
.pny .pb:hover .ibx,.pny .pb.sel .ibx{opacity:1}.pny .ibx:hover{background:rgba(127,127,140,.14);color:var(--pr)}
.pny .pst{background:none;padding:0;color:var(--tx2);font-weight:600;font-size:13px;margin-right:6px}.pny .pst.w{background:none;color:var(--pr)}
.pny .btn.gh{border-color:transparent;background:none;color:var(--tx2);box-shadow:none}.pny .btn.gh:hover{color:var(--pr);transform:none;box-shadow:none}
.pny .pn-frame{border:1px solid var(--bd);border-radius:14px;box-shadow:0 10px 30px -14px rgba(0,0,0,.35);background:#fff}
.pny .pha{align-items:center}
`;document.head.appendChild(st);}

/* ---------- data ---------- */
async function load(){
  const r=await fetch(API+'?op=panel&since=-1&t='+Date.now(),{credentials:'include',cache:'no-store'});
  const j=await r.json();if(!r.ok)throw new Error(j.error||'HTTP '+r.status);
  rev=j.rev||0;const p=j.cfg||{};SV={};
  KEYS.forEach(k=>SV[k]=p[k]&&p[k].blocks?cl(p[k]):window.PANEL_DEFAULT());
  D=cl(SV);MIG=false;KEYS.forEach(k=>{if(stack67(D[k]))MIG=true;});
}
let MIG=false;
/* plakáty 6 a 7 mají být nad sebou – sloučí je, pokud jsou samostatné a vedle sebe (změna se uloží až tlačítkem Uložit) */
function stack67(p){const a=p.blocks,i=a.findIndex((b,x)=>b.type==='poster'&&/^Plakát\s*6$/i.test((b.name||'').trim())&&a[x+1]&&a[x+1].type==='poster'&&/^Plakát\s*7$/i.test((a[x+1].name||'').trim()));
  if(i<0)return false;const b=a[i],n=a[i+1];a.splice(i,2,{id:nid(),type:'stack',name:'Plakáty 6 + 7',urls:[b.url,n.url],on:b.on||n.on,dur:b.dur});return true;}
/* souhrn změn mezi uloženým a upraveným panelem */
function diff(o,n){
  const L=[],om=new Map(o.blocks.map(b=>[b.id,b])),nm=new Map(n.blocks.map(b=>[b.id,b]));
  n.blocks.forEach(b=>{if(!om.has(b.id))L.push('Přidáno: '+lab(b));});
  o.blocks.forEach(b=>{if(!nm.has(b.id))L.push('Odebráno: '+lab(b));});
  if(n.blocks.filter(b=>om.has(b.id)).map(b=>b.id).join()!==o.blocks.filter(b=>nm.has(b.id)).map(b=>b.id).join())L.push('Změněno pořadí bloků');
  n.blocks.forEach(b=>{const a=om.get(b.id);if(!a)return;
    if(a.on!==b.on)L.push((b.on?'Zobrazeno: ':'Skryto: ')+lab(b));
    if(a.dur!==b.dur)L.push('Doba „'+lab(b)+'“: '+a.dur+' → '+b.dur+' s');
    if(PROPS.filter(p=>p!=='on'&&p!=='dur').some(p=>ne(a[p],b[p])&&!(p==='name'&&!a.name&&!b.name)))L.push('Upraveno: '+lab(b));});
  return L;
}
/* propsání změn z panelu src (původně os) do panelu t – jen to, co se skutečně změnilo; ostatní zůstává */
function merge(t,s,os){
  const sm=new Map(s.blocks.map(b=>[b.id,b])),om=new Map(os.blocks.map(b=>[b.id,b]));
  let res=cl(t.blocks).filter(b=>!(om.has(b.id)&&!sm.has(b.id)));                       // smazané ve zdroji
  res.forEach(b=>{const n=sm.get(b.id),o=om.get(b.id);if(!n||!o)return;                    // změněné vlastnosti
    PROPS.forEach(p=>{if(ne(o[p],n[p])){if(n[p]===undefined)delete b[p];else b[p]=cl(n[p]);}});});
  s.blocks.forEach((b,i)=>{if(om.has(b.id)||res.some(x=>x.id===b.id))return;                // nové ve zdroji
    let pos=0;for(let k=i-1;k>=0;k--){const j=res.findIndex(x=>x.id===s.blocks[k].id);if(j>=0){pos=j+1;break;}}
    res.splice(pos,0,cl(b));});
  const so=s.blocks.filter(b=>om.has(b.id)).map(b=>b.id).join(),oo=os.blocks.filter(b=>sm.has(b.id)).map(b=>b.id).join();
  if(so!==oo){                                                                              // změněné pořadí
    const slots=[];res.forEach((b,i)=>{if(sm.has(b.id))slots.push(i);});
    const byId=new Map(res.map(b=>[b.id,b])),ord=s.blocks.map(b=>b.id).filter(id=>byId.has(id));
    slots.forEach((sl,k)=>{res[sl]=byId.get(ord[k]);});}
  return {blocks:res};
}

/* ---------- modální okno ---------- */
function modal(o){return new Promise(res=>{
  const m=document.createElement('div');m.className='mdl';
  const fh=f=>`<label>${e(f.l)}</label>`+(f.t==='area'?`<textarea name="${f.id}">${e(f.v)}</textarea>`:`<input name="${f.id}" value="${e(f.v)}" ${f.ph?`placeholder="${e(f.ph)}"`:''} ${f.num?'type="number" min="3" max="300"':''} autocomplete="off">`);
  m.innerHTML=`<form class="mdb pn-md"><h3>${e(o.title)}</h3>${o.text?`<div class="pn-mt">${o.text}</div>`:''}${(o.fields||[]).map(fh).join('')}${o.extra||''}<div class="pn-mb">${o.btns.map(b=>`<button type="${b.pr?'submit':'button'}" class="btn${b.pr?' pr':''}" data-b="${b.id}">${e(b.l)}</button>`).join('')}</div></form>`;
  document.body.appendChild(m);const f=m.firstChild,done=v=>{m.remove();res(v)},data=()=>Object.fromEntries(new FormData(f));
  f.onsubmit=ev=>{ev.preventDefault();done({b:(o.btns.find(b=>b.pr)||{}).id,d:data()})};
  f.onclick=ev=>{const b=ev.target.closest('[data-b]');if(b&&b.type!=='submit')done(b.dataset.b==='no'?null:{b:b.dataset.b,d:data()})};
  m.onmousedown=ev=>{if(ev.target===m)done(null)};f.onkeydown=ev=>{if(ev.key==='Escape')done(null)};
  if(o.init)o.init(f);const i=f.querySelector('input,textarea');if(i)i.focus();
});}
function mediaPick(f){
  f.querySelectorAll('[data-up]').forEach(up=>up.onclick=()=>{const i=document.createElement('input');i.type='file';i.accept='image/*';i.onchange=async()=>{if(!i.files[0])return;try{toast('Nahrávám…');f.elements[up.dataset.up].value=(await up1(i.files[0])).url;}catch(x){toast(x.message||String(x));}};i.click();});
  f.querySelectorAll('[data-pick]').forEach(b=>b.onclick=()=>{const i=f.elements[b.dataset.pick];if(i)i.value=b.dataset.src;f.querySelectorAll('[data-pick="'+b.dataset.pick+'"]').forEach(x=>x.classList.toggle('on',x===b));});
}
const imgTools=fld=>{const imgs=(typeof S!=='undefined'&&S.media?S.media:[]).filter(m=>m.type==='image');
  return `<div class="pn-ex"><button type="button" class="btn" data-up="${fld}">⇪ Nahrát / vyměnit fotku</button></div>${imgs.length?`<div class="pn-mt" style="margin-top:10px">Z knihovny médií:</div><div class="pn-pk">${imgs.map(m=>`<button type="button" class="pn-pt" data-pick="${fld}" data-src="${e(m.src)}" title="${e(m.name)}"><img src="${e(m.src)}" alt="" loading="lazy"></button>`).join('')}</div>`:''}`;};
const okUrl=u=>/^(https?:\/\/|\/(?!\/))/i.test(u||'');
async function editBlock(b,isNew){
  const dur={id:'dur',l:'Doba zobrazení (sekundy)',v:b.dur,num:1},name={id:'name',l:'Název bloku (jen v administraci)',v:b.name||''},T=(id,l,v,t)=>({id,l,v:v==null?'':v,t});
  const btns=[{id:'no',l:'Zrušit'},{id:'ok',l:isNew?'Přidat':'Uložit',pr:1}],ttl=(isNew?'Nový blok – ':'Upravit – ')+PT[b.type].t;
  let fields,extra='',init=mediaPick;
  if(b.type==='poster'){fields=[name,T('url','Adresa obrázku',b.url,0),dur];extra=imgTools('url');}
  else if(b.type==='stack'){const u=b.urls||[];fields=[name,T('u1','Horní plakát – adresa obrázku',u[0]),T('u2','Dolní plakát – adresa obrázku',u[1]),dur];extra='<div class="pn-mt" style="margin-top:12px">Horní plakát:</div>'+imgTools('u1')+'<div class="pn-mt" style="margin-top:12px">Dolní plakát:</div>'+imgTools('u2');}
  else if(b.type==='text')fields=[name,T('title','Nadpis',b.title),T('body','Text',b.body,'area'),dur];
  else if(b.type==='welcome')fields=[name,T('kick','Štítek nad nadpisem',b.kick!=null?b.kick:'Čichnova 23, Brno'),T('t1','Nadpis – první část',b.t1!=null?b.t1:'Vítejte na'),T('t2','Nadpis – zvýrazněná část',b.t2!=null?b.t2:'Čichnově'),T('sub','Podnadpis',b.sub!=null?b.sub:'Střední škola a vyšší odborná škola informatiky a financí Brno'),dur];
  else if(b.type==='weather')fields=[name,T('title','Nadpis',b.title!=null?b.title:'Počasí'),T('em','Zvýrazněná část nadpisu',b.em!=null?b.em:'v Brně'),T('sub','Podnadpis',b.sub!=null?b.sub:'Aktuální stav a výhled na další dny'),dur];
  else fields=[name,T('title','Nadpis',b.title!=null?b.title:'Jak nás'),T('em','Zvýrazněná část nadpisu',b.em!=null?b.em:'zastihnete'),T('sub','Podnadpis',b.sub!=null?b.sub:'Rádi vám pomůžeme'),T('items','Řádky (jeden řádek = Štítek | hodnota, max. 6)',b.items!=null?b.items:window.PANEL_CONTACT,'area'),dur];
  const r=await modal({title:ttl,fields,extra,btns,init});if(!r)return null;const d=r.d;
  if(b.type==='poster'){if(!okUrl((d.url||'').trim())){toast('Zadejte platnou adresu obrázku (https://… nebo /…).');return null;}b.url=d.url.trim();}
  else if(b.type==='stack'){const u=[d.u1,d.u2].map(x=>(x||'').trim()).filter(Boolean);if(!u.length||!u.every(okUrl)){toast('Zadejte platnou adresu alespoň jednoho obrázku.');return null;}b.urls=u;}
  else fields.forEach(f=>{if(!['name','dur'].includes(f.id))b[f.id]=f.t==='area'?d[f.id]:d[f.id].trim();});
  b.name=d.name.trim();b.dur=clampD(d.dur);return b;
}
async function editFrame(){
  const f=D[CUR].frame||window.PANEL_FRAME;
  const r=await modal({title:'Hlavička a patička (všechny slidy, oba panely)',text:'Hodiny, datum a počasí v hlavičce zůstávají. Změna se použije na Áčku i Extra touch.',fields:[{id:'logo',l:'Logo v hlavičce – adresa obrázku',v:f.logo},{id:'foot',l:'Text patičky',v:f.foot}],extra:imgTools('logo'),btns:[{id:'no',l:'Zrušit'},{id:'ok',l:'Použít',pr:1}],init:mediaPick});
  if(!r)return;const lg=(r.d.logo||'').trim();if(lg&&!okUrl(lg)){toast('Neplatná adresa loga.');return;}
  const nf={logo:lg||window.PANEL_FRAME.logo,foot:(r.d.foot||'').trim()||window.PANEL_FRAME.foot};
  KEYS.forEach(k=>D[k].frame=cl(nf));touch();toast('Hlavička a patička změněny na obou panelech (neuloženo)');
}
const clampD=v=>Math.max(3,Math.min(300,parseInt(v,10)||12));

/* ---------- vykreslení ---------- */
const I=d=>`<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
const ICO={edit:I('<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>'),copy:I('<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>'),
  trash:I('<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>'),
  join:I('<rect x="5" y="2" width="14" height="8" rx="2"/><rect x="5" y="14" width="14" height="8" rx="2"/><path d="M12 10v4"/>'),
  split:I('<rect x="5" y="2" width="14" height="8" rx="2"/><rect x="5" y="14" width="14" height="8" rx="2"/>'),
  plus:I('<path d="M12 5v14M5 12h14"/>')};
function shell(){
  vo.innerHTML=`<div class="pgx pny"><div class="ph"><div><h2 id="pn-h"></h2><p>Přetáhněte za úchyt ⠿ pro změnu pořadí. Skryté bloky se na panelu nepřehrávají.</p></div>
  <div class="pha"><span class="pst" id="pn-st"></span><button class="btn pr" data-pa="save">Uložit</button></div></div>
  <div class="pn-grid"><section class="pn-main"><div class="pn-top"><button class="btn ic" data-pa="add">${ICO.plus}Přidat blok</button><div class="rw"><button class="btn gh" data-pa="frame">Hlavička a patička</button><button class="btn gh" data-pa="copy" id="pn-copy"></button><button class="btn gh" data-pa="reset">Výchozí</button></div></div>
  <div class="pn-list" id="pn-list"></div></section>
  <aside class="pn-pv"><div class="pn-frame" id="pn-fw"><iframe id="pn-fr" title="Náhled panelu" tabindex="-1"></iframe></div><p class="mu" style="text-align:center;margin:12px 0 0">Náhled zobrazuje i neuložené změny.</p></aside></div></div>`;
  fr=$q('#pn-fr');fr.onload=send;
  const fw=$q('#pn-fw');if(ro)ro.disconnect();ro=new ResizeObserver(()=>{fr.style.transform='scale('+(fw.clientWidth/1080)+')';});ro.observe(fw);
  setPanel(CUR,true);
}
function setPanel(k,first){
  CUR=k;SEL=null;drawList();status();
  $q('#pn-h').textContent=NAME[k];$q('#pn-copy').textContent='Zkopírovat do '+GEN[oth(k)];
  const src='/screens/dash/'+k+'.html?edit=1';if(first||!fr.src.endsWith(src))fr.src=src;else send();
}
const drawTabs=()=>{};
function status(){
  const dk=KEYS.filter(dirty),s=$q('#pn-st');if(!s)return;
  s.className='pst '+(dk.length?'w':'');s.textContent=dk.length?'Neuložené změny'+(dk.length>1||dk[0]!==CUR?' ('+dk.map(k=>NAME[k]).join(', ')+')':''):'Vše uloženo';
}
function drawList(){
  const bl=D[CUR].blocks;
  $q('#pn-list').innerHTML=bl.length?bl.map((b,i)=>{const t=PT[b.type]||PT.text,nx=bl[i+1],th=b.type==='poster'?b.url:b.type==='stack'?(b.urls||[])[0]:'';
    return `<div class="pb${b.on?'':' off'}${SEL===b.id?' sel':''}" data-id="${e(b.id)}"><span class="pb-h" title="Přetáhněte pro změnu pořadí">⠿</span>
    <div class="pb-i">${th?`<img src="${e(th)}" alt="" loading="lazy">`:t.em}</div>
    <div class="pb-m"><input class="pb-name" data-f="name" value="${e(b.name)}" placeholder="${e(t.t)}"><small>${t.t}${b.type==='stack'?' · 2 plakáty':''}${b.type==='text'&&b.title?' · '+e(b.title):''}</small></div>
    <label class="pb-d" title="Doba zobrazení v sekundách"><input type="number" min="3" max="300" data-f="dur" value="${b.dur}">s</label>
    <button class="sw${b.on?' on':''}" data-pa="tog" title="${b.on?'Skrýt':'Zobrazit'}" aria-label="Zobrazit / skrýt"></button>
    <div class="pb-a">${b.type==='poster'&&nx&&nx.type==='poster'?`<button class="ibx" data-pa="stack" title="Spojit s následujícím plakátem – budou nad sebou">${ICO.join}</button>`:''}${b.type==='stack'?`<button class="ibx" data-pa="split" title="Rozdělit na dva samostatné plakáty">${ICO.split}</button>`:''}<button class="ibx" data-pa="edit" title="Upravit obsah">${ICO.edit}</button><button class="ibx" data-pa="dup" title="Duplikovat">${ICO.copy}</button><button class="ibx" data-pa="del" title="Smazat">${ICO.trash}</button></div></div>`}).join(''):'<div class="emp">Panel nemá žádné bloky. Přidejte první blok tlačítkem nahoře, nebo obnovte výchozí.</div>';
}
function send(){const w=fr&&fr.contentWindow;if(w)try{w.postMessage({t:'dash-cfg',cfg:D[CUR],goto:SEL},location.origin);}catch(x){}}
function touch(){drawTabs();status();send();}
function select(id){SEL=id;document.querySelectorAll('.pb').forEach(x=>x.classList.toggle('sel',x.dataset.id===id));send();}
window.addEventListener('message',ev=>{if(ev.data&&ev.data.t==='dash-ready'&&fr&&ev.source===fr.contentWindow)send();});

/* ---------- akce ---------- */
async function save(){
  const ch=KEYS.filter(dirty);if(!ch.length)return toast('Žádné změny k uložení.');
  const src=KEYS.filter(k=>!same(D[k].blocks,SV[k].blocks));   // hlavička/patička je společná, na nabídku propsání nemá vliv
  if(src.length===1){
    const k=src[0],o=oth(k),merged=merge(D[o],D[k],SV[k]);
    if(!same(merged.blocks,D[o].blocks)){
      const L=diff(SV[k],D[k]),shown=L.slice(0,8).map(x=>`<li>${e(x)}</li>`).join('')+(L.length>8?`<li>… a ${L.length-8} dalších</li>`:'');
      const r=await modal({title:`Propsat změny i do panelu ${NAME[o]}?`,text:`Upravili jste panel <b>${NAME[k]}</b>:<ul>${shown}</ul><div style="margin-top:10px">Stejné změny můžu provést i na panelu <b>${NAME[o]}</b> (jeho ostatní nastavení zůstane, jak je).</div>`,
        btns:[{id:'no',l:'Zrušit'},{id:'one',l:'Ne, jen tento panel'},{id:'both',l:'Propsat i do '+GEN[o],pr:1}]});
      if(!r)return;if(r.b==='both'){D[o]=Object.assign(merged,{frame:D[o].frame});if(!ch.includes(o))ch.push(o);}
    }
  }
  try{
    const r=await fetch(API+'?op=panelsave',{method:'POST',credentials:'include',headers:{...HD,'Content-Type':'application/json'},body:JSON.stringify({base:rev,panels:Object.fromEntries(ch.map(k=>[k,D[k]]))})});
    const j=await r.json().catch(()=>({error:'Chyba serveru'}));
    if(r.status===409){toast('Panely mezitím někdo upravil – načítám aktuální stav.');D=null;return panely();}
    if(!r.ok)throw new Error(j.error||'Uložení selhalo');
    rev=j.rev;ch.forEach(k=>{SV[k]=cl(D[k]);});drawTabs();drawList();status();send();
    toast('Uloženo – panely se aktualizují během pár sekund');
  }catch(x){toast(x.message||String(x));}
}
async function copyTo(){
  const k=CUR,o=oth(k),r=await modal({title:`Zkopírovat ${NAME[k]} → ${NAME[o]}`,text:`Všechny bloky panelu <b>${NAME[o]}</b> se nahradí bloky z panelu <b>${NAME[k]}</b>. Změna se projeví až po uložení.`,btns:[{id:'no',l:'Zrušit'},{id:'ok',l:'Zkopírovat',pr:1}]});
  if(!r)return;D[o]=cl(D[k]);touch();toast(NAME[o]+' je nyní stejný jako '+NAME[k]+' (neuloženo)');
}
function move(id,dx){const a=D[CUR].blocks,i=a.findIndex(b=>b.id===id),j=i+dx;if(i<0||j<0||j>=a.length)return;[a[i],a[j]]=[a[j],a[i]];SEL=id;drawList();touch();}
async function onClick(ev){
  const t=ev.target.closest('[data-pa]'),it=ev.target.closest('.pb'),A=t&&t.dataset.pa,b=it&&D[CUR].blocks.find(x=>x.id===it.dataset.id);
  if(!t){if(it&&!ev.target.closest('input,label'))select(it.dataset.id);return;}
  if(A==='save')return save();if(A==='copy')return copyTo();
  if(A==='tog'&&b){b.on=!b.on;SEL=b.id;drawList();return touch();}
    if(A==='edit'&&b){const c=cl(b);if(await editBlock(c,false)){Object.assign(b,c);SEL=b.id;drawList();touch();}return;}
  if(A==='del'&&b){const r=await modal({title:'Smazat blok?',text:e(lab(b)),btns:[{id:'no',l:'Zrušit'},{id:'ok',l:'Smazat',pr:1}]});if(r){D[CUR].blocks=D[CUR].blocks.filter(x=>x!==b);SEL=null;drawList();touch();}return;}
  if(A==='add'){const r=await modal({title:'Přidat blok',text:'Vyberte, co se má na panelu zobrazit.',extra:'<label>Typ bloku</label><select name="type">'+Object.keys(PT).map(k=>`<option value="${k}">${PT[k].t}</option>`).join('')+'</select>',btns:[{id:'no',l:'Zrušit'},{id:'ok',l:'Pokračovat',pr:1}]});
    if(!r)return;const ty=r.d.type,cnt=D[CUR].blocks.filter(x=>x.type===ty).length+1,dd={poster:15,stack:15,text:14,welcome:12,weather:14,contact:14}[ty]||14;
    const n={id:nid(),type:ty,name:ty==='poster'?'Plakát '+cnt:PT[ty].t,on:true,dur:dd};if(ty==='poster')n.url='';if(ty==='stack')n.urls=['',''];if(ty==='text'){n.title='';n.body='';}
    if(await editBlock(n,true)){D[CUR].blocks.push(n);SEL=n.id;drawList();touch();}return;}
  if(A==='dup'&&b){const a=D[CUR].blocks,c=cl(b);c.id=nid();c.name=(b.name||lab(b))+' (kopie)';a.splice(a.indexOf(b)+1,0,c);SEL=c.id;drawList();return touch();}
  if(A==='frame')return editFrame();
  if(A==='stack'&&b){const a=D[CUR].blocks,i=a.indexOf(b),n=a[i+1];if(!n||n.type!=='poster')return;const st={id:nid(),type:'stack',name:'Plakáty '+lab(b).replace(/^Plakát\s*/,'')+' + '+lab(n).replace(/^Plakát\s*/,''),urls:[b.url,n.url],on:b.on,dur:b.dur};a.splice(i,2,st);SEL=st.id;drawList();touch();return toast('Plakáty spojeny – zobrazí se nad sebou');}
  if(A==='split'&&b){const a=D[CUR].blocks,i=a.indexOf(b),u=b.urls||[],mk=(x,n)=>({id:nid(),type:'poster',name:'Plakát '+n,url:x,on:b.on,dur:b.dur});a.splice(i,1,...u.map((x,k)=>mk(x,k+1)));SEL=null;drawList();touch();return;}
  if(A==='reset'){const r=await modal({title:'Obnovit výchozí bloky?',text:`Bloky panelu <b>${NAME[CUR]}</b> se vrátí na původní sadu (úvod, počasí, kontakt, plakáty – 6 a 7 nad sebou). Změna se projeví až po uložení.`,btns:[{id:'no',l:'Zrušit'},{id:'ok',l:'Obnovit',pr:1}]});if(r){{const fr=D[CUR].frame;D[CUR]=window.PANEL_DEFAULT();if(fr)D[CUR].frame=fr;}SEL=null;drawList();touch();}}
}
function onInput(ev){
  const f=ev.target.dataset&&ev.target.dataset.f,it=ev.target.closest&&ev.target.closest('.pb');if(!f||!it)return;
  const b=D[CUR].blocks.find(x=>x.id===it.dataset.id);if(!b)return;
  if(f==='name')b.name=ev.target.value;
  if(f==='dur'){const v=parseInt(ev.target.value,10);if(!(v>=3))return;b.dur=Math.min(300,v);}
  SEL=b.id;touch();
}
function onDrag(ev){
  const h=ev.target.closest&&ev.target.closest('.pb-h');if(!h||(ev.button&&ev.button>0))return;
  const el=h.closest('.pb'),list=el.parentNode,grab=ev.clientY-el.getBoundingClientRect().top;ev.preventDefault();el.classList.add('drag');
  const mv=m=>{
    el.style.transform='none';let before=null;
    for(const s of list.children){if(s===el)continue;const r=s.getBoundingClientRect();if(m.clientY<r.top+r.height/2){before=s;break;}}
    if(before!==el.nextElementSibling)list.insertBefore(el,before);
    el.style.transform='translateY('+(m.clientY-grab-el.getBoundingClientRect().top)+'px)';
    if(m.clientY<70)window.scrollBy(0,-14);else if(m.clientY>innerHeight-70)window.scrollBy(0,14);
  };
  const up=()=>{
    removeEventListener('pointermove',mv);removeEventListener('pointerup',up);removeEventListener('pointercancel',up);
    const ids=[...list.children].map(x=>x.dataset.id),a=D[CUR].blocks;
    if(ids.join()!==a.map(x=>x.id).join()){const mp=new Map(a.map(x=>[x.id,x]));D[CUR].blocks=ids.map(i=>mp.get(i));SEL=el.dataset.id;}
    drawList();touch();
  };
  addEventListener('pointermove',mv);addEventListener('pointerup',up);addEventListener('pointercancel',up);
}

async function panely(){
  if(window.PANELSEL&&KEYS.includes(window.PANELSEL)){CUR=window.PANELSEL;window.PANELSEL=null;}
  if(!D||!KEYS.some(dirty)){
    vo.innerHTML='<div class="pgx"><div class="emp">Načítám…</div></div>';
    try{await load();}catch(x){vo.innerHTML='<div class="pgx"><div class="emp">Panely se nepodařilo načíst: '+e(x.message||x)+'</div></div>';return;}
  }
  vo.onclick=onClick;vo.onchange=null;vo.oninput=onInput;vo.onpointerdown=onDrag;
  shell();
  if(MIG){MIG=false;toast('Plakáty 6 a 7 jsou nyní nad sebou – změnu uložte tlačítkem Uložit.');}
}
window.NATIVE=Object.assign(window.NATIVE||{},{panely:()=>{window.PANELSEL=window.PANELSEL||'acko';return panely();},acko:()=>{window.PANELSEL='acko';return panely();},extratouch:()=>{window.PANELSEL='extratouch';return panely();}});
})();
