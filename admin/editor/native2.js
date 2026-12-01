/* admin/native2.js – nativní sekce Vlastní slide, Běžící text, Meme, Vlastní režimy, Kiosk, HitParáda, Flappy, Aplikace, Uživatelé, Nastavení školy */
(function(){
const K='/kiosk/api.php';
const e=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
async function api(res,op,body,q){const r=await fetch(`${K}?resource=${res}&op=${op}${q||''}`,{method:body?'POST':'GET',credentials:'include',headers:body?{'Content-Type':'application/json'}:{},body:body?JSON.stringify(body):undefined});const d=await r.json().catch(()=>({}));if(!r.ok)throw new Error(d.error||'HTTP '+r.status);return d}
const fail=x=>toast(x.message||String(x));
const $$=(s,r)=>(r||document).querySelector(s);
const head=(t,sub,act)=>`<div class="ph"><div><h2>${t}</h2><p>${sub||''}</p></div><div class="pha">${act||''}</div></div>`;
const wrap=h=>`<div class="pgx">${h}</div>`;
const card=(t,b,x)=>`<section class="cx">${t?`<h3>${t}</h3>`:''}${b}${x||''}</section>`;
const fld=(l,i,h)=>`<label class="fx"><span>${l}</span>${i}${h?`<small>${h}</small>`:''}</label>`;
const empty=t=>`<div class="emp">${t}</div>`;
const loading=()=>vo.innerHTML=wrap('<div class="emp">Načítám…</div>');
const yes=(t,x,ok)=>ask({title:t,text:x,ok:ok||'Smazat'});
let TVS=[],ME=null,SEL=null;
async function tvs(){TVS=await api('tvs','list');if(!ME)try{ME=await api('auth','me')}catch(x){ME={}}if(!SEL)SEL=TVS.map(t=>t.id);SEL=SEL.filter(id=>TVS.some(t=>t.id===id));if(!SEL.length)SEL=TVS.map(t=>t.id)}
const picker=()=>`<div class="chips" id="tvp"><span class="cl">Televize:</span>${TVS.map(t=>`<button type="button" class="chip${SEL.includes(t.id)?' on':''}" data-tv="${e(t.id)}">${e(t.name)}</button>`).join('')}</div>`;
function bindPicker(re){const p=$$('#tvp');if(!p)return;p.onclick=ev=>{const b=ev.target.closest('[data-tv]');if(!b)return;const id=b.dataset.tv;SEL=SEL.includes(id)?SEL.filter(x=>x!==id):[...SEL,id];if(!SEL.length)SEL=[id];re()}}
const cur=k=>{const t=TVS.find(t=>t.id===SEL[0]);return (t&&t.settings&&t.settings[k])||''};
const saveS=async s=>{await api('tvs','update',{ids:SEL,settings:s})};
const upload=cb=>{const f=document.createElement('input');f.type='file';f.accept='image/*';f.onchange=async()=>{if(!f.files[0])return;try{toast('Nahrávám…');cb((await up1(f.files[0])).url)}catch(x){fail(x)}};f.click()};
const prev=(u,c)=>u?`<img class="pvi ${c||''}" src="${e(u)}" alt="">`:'';

/* ---------- Vlastní slide ---------- */
async function custom(){loading();try{await tvs()}catch(x){return fail(x)}
 const draw=()=>{vo.innerHTML=wrap(head('Vlastní slide','Jeden obrázek s názvem, který se objeví na vybraných televizích.')+picker()+card('',
  `<div class="g2x"><div>${fld('Název slidu',`<input id="c-t" value="${e(cur('customSlideTitle'))}" placeholder="Např. Zápis do 1. ročníku">`)}${fld('Adresa obrázku',`<input id="c-u" value="${e(cur('customSlideImageUrl'))}" placeholder="https://…">`)}
  <div class="rw"><button class="btn" id="c-up">Nahrát obrázek</button><button class="btn pr" id="c-s">Uložit slide</button></div></div><div id="c-p" class="pvb">${prev(cur('customSlideImageUrl'))||empty('Náhled se zobrazí po zadání obrázku')}</div></div>`));
  bindPicker(draw);const u=$$('#c-u');u.oninput=()=>{$$('#c-p').innerHTML=prev(u.value.trim())||empty('Náhled se zobrazí po zadání obrázku')};
  $$('#c-up').onclick=()=>upload(url=>{u.value=url;u.oninput()});
  $$('#c-s').onclick=async()=>{try{await saveS({customSlideTitle:$$('#c-t').value,customSlideImageUrl:u.value.trim()});toast('Vlastní slide uložen');await tvs()}catch(x){fail(x)}}};draw()}

/* ---------- Běžící text ---------- */
async function marquee(){loading();try{await tvs()}catch(x){return fail(x)}
 const draw=()=>{const v=cur('marqueeText');vo.innerHTML=wrap(head('Běžící text','Zprávy, které běží dole na televizi. Oddělujte je znakem •')+picker()+card('',
  `${fld('Text',`<textarea id="m-t" rows="4" placeholder="Zpráva 1 • Zpráva 2 • Zpráva 3">${e(v)}</textarea>`,'Jednotlivé zprávy oddělte znakem •')}<div class="chips" id="m-p"></div><div class="rw"><button class="btn pr" id="m-s">Uložit běžící text</button></div>`));
  bindPicker(draw);const t=$$('#m-t'),p=()=>{$$('#m-p').innerHTML=t.value.split('•').map(x=>x.trim()).filter(Boolean).map(x=>`<span class="chip on">${e(x)}</span>`).join('')};t.oninput=p;p();
  $$('#m-s').onclick=async()=>{try{await saveS({marqueeText:t.value});toast('Běžící text uložen');await tvs()}catch(x){fail(x)}}};draw()}

/* ---------- Meme ---------- */
async function meme(){loading();try{await tvs()}catch(x){return fail(x)}
 const draw=()=>{vo.innerHTML=wrap(head('Meme týdne','Obrázek, který se ukazuje na vybraných televizích.')+picker()+card('',
  `<div class="g2x"><div>${fld('Adresa obrázku',`<input id="e-u" value="${e(cur('memeUrl'))}" placeholder="https://…">`)}${fld('Autor / kdo přidal',`<input id="e-a" value="${e(cur('memeAuthor'))}">`)}
  <div class="rw"><button class="btn" id="e-up">Nahrát obrázek</button><button class="btn pr" id="e-s">Uložit meme</button><button class="btn dn" id="e-d">Smazat</button></div></div><div id="e-p" class="pvb">${prev(cur('memeUrl'))||empty('Žádné meme')}</div></div>`));
  bindPicker(draw);const u=$$('#e-u');u.oninput=()=>{$$('#e-p').innerHTML=prev(u.value.trim())||empty('Žádné meme')};
  $$('#e-up').onclick=()=>upload(url=>{u.value=url;u.oninput()});
  $$('#e-s').onclick=async()=>{try{await saveS({memeUrl:u.value.trim(),memeAuthor:$$('#e-a').value});toast('Meme uloženo');await tvs()}catch(x){fail(x)}};
  $$('#e-d').onclick=async()=>{try{await saveS({memeUrl:'',memeAuthor:''});toast('Meme odstraněno');await tvs();draw()}catch(x){fail(x)}}};draw()}

/* ---------- Nastavení školy (noční režim, citáty) ---------- */
async function settings(){loading();try{await tvs()}catch(x){return fail(x)}
 const seg=(id,v,o)=>`<div class="seg" id="${id}">${o.map(([k,l])=>`<button type="button" class="${String(v)===String(k)?'on':''}" data-v="${k}">${l}</button>`).join('')}</div>`;
 const draw=()=>{const mq=cur('manualQuote')||{},night=cur('nightMode')||'auto',auto=TVS.find(t=>t.id===SEL[0]).settings.autoQuote!==false;
  vo.innerHTML=wrap(head('Nastavení školy','Noční režim a citáty na televizích.')+picker()+card('Zobrazení',
  `<div class="srow"><div><b>Noční režim</b><small>Ztlumí obrazovku v noci</small></div>${seg('s-n',night,[['auto','Auto'],['on','Zapnout'],['off','Vypnout']])}</div>
   <div class="srow"><div><b>Citáty</b><small>Automatické, nebo vlastní</small></div>${seg('s-q',auto,[[true,'Automaticky'],[false,'Vlastní']])}</div>
   <div id="s-m" style="display:${auto?'none':'block'}"><div class="g2x">${fld('Text citátu',`<input id="s-qt" value="${e(mq.text||'')}">`)}${fld('Autor',`<input id="s-qa" value="${e(mq.author||'')}">`)}</div><div class="rw"><button class="btn pr" id="s-qs">Uložit citát</button></div></div>`)
  +card('Můj účet',`<div class="srow"><div><b>${e((ME&&ME.email)||'—')}</b><small>Role: ${e((ME&&ME.role)||'—')}</small></div></div>`));
  bindPicker(draw);
  $$('#s-n').onclick=async ev=>{const b=ev.target.closest('button');if(!b)return;try{await saveS({nightMode:b.dataset.v});await tvs();draw();toast('Noční režim uložen')}catch(x){fail(x)}};
  $$('#s-q').onclick=async ev=>{const b=ev.target.closest('button');if(!b)return;try{await saveS({autoQuote:b.dataset.v==='true'});await tvs();draw();toast('Citáty uloženy')}catch(x){fail(x)}};
  const qs=$$('#s-qs');if(qs)qs.onclick=async()=>{const text=$$('#s-qt').value.trim();if(!text)return toast('Zadejte text citátu.');try{await saveS({manualQuote:{text,author:$$('#s-qa').value.trim()}});toast('Citát uložen');await tvs()}catch(x){fail(x)}}};draw()}

/* ---------- Vlastní režimy televizí ---------- */
async function modes_manager(){loading();let L=[];try{await tvs();L=await api('tv_modes','list')}catch(x){return fail(x)}
 const draw=()=>{vo.innerHTML=wrap(head('Vlastní režimy','Stránky, které lze zobrazit přes celou obrazovku televize.','<button class="btn pr" data-a="new">+ Nový režim</button>')+picker()
  +(L.length?`<div class="gx">${L.map(m=>`<div class="cx tile" data-id="${m.id}"><div class="ti">⚙</div><h3>${e(m.name)}</h3><small class="url">${e(m.url)}</small><div class="rw"><button class="btn pr" data-a="use">Použít</button><button class="btn" data-a="edit">Upravit</button><button class="btn dn" data-a="del">Smazat</button></div></div>`).join('')}</div>`:card('',empty('Zatím žádné vlastní režimy.'))));bindPicker(draw)};
 draw();
 vo.onclick=async ev=>{const b=ev.target.closest('[data-a]');if(!b)return;const a=b.dataset.a,c=b.closest('[data-id]'),m=c&&L.find(x=>String(x.id)===c.dataset.id);
  try{
   if(a==='new'||a==='edit'){const r=await ask({title:a==='new'?'Nový režim':'Upravit režim',fields:[{id:'n',label:'Název',value:m?m.name:''},{id:'u',label:'Adresa (URL)',value:m?m.url:''}],ok:'Uložit'});if(!r||!r.n.trim()||!r.u.trim())return;
    if(m)await api('tv_modes','update',{id:m.id,name:r.n.trim(),url:r.u.trim()});else await api('tv_modes','create',{name:r.n.trim(),url:r.u.trim()});L=await api('tv_modes','list');draw();toast('Uloženo')}
   else if(a==='del'){if(!await yes('Smazat režim?',m.name))return;await api('tv_modes','delete',{id:m.id});L=L.filter(x=>x!==m);draw();toast('Režim smazán')}
   else if(a==='use'){await api('tvs','update',{ids:SEL,current_mode:'custom',custom_url:m.url});toast('Režim nastaven na vybraných televizích')}
  }catch(x){fail(x)}}}

/* ---------- Kiosk ---------- */
const BUILTIN=[{id:'verejnost',name:'Veřejnost',file:'rezim-verejnost.html'},{id:'dod',name:'Den otevřených dveří',file:'rezim-den-otevrenych-dveri.html'},{id:'hovorove',name:'Hovorové hodiny',file:'rezim-hovorove-hodiny.html'}];
const KF=[['page_title','Titulek stránky'],['brand_line','Text pod logem (boční panel)'],['hero_title','Nadpis hero panelu'],['hero_text','Text hero panelu','area'],['hero_address','Adresa / telefon pod hero panelem'],['marquee_items','Běžící pás – každá zpráva na nový řádek','area'],['news_api_url','URL WordPress REST API pro aktuality'],['jidelnicek_api_url','URL API jídelníčku (strava.cz)'],['idle_timeout_ms','Nečinnost kiosku (ms)'],['frame_hosts','Weby povolené v okně kiosku (domény oddělené čárkou)','area']];
async function kiosk(){loading();let M=[],S={},P={};
 try{[M,S,P]=await Promise.all([api('modes','list'),api('settings','list'),api('kiosk_pin','status')])}catch(x){return fail(x)}
 let open=null;const act=S.active_mode_id||'native';
 const pill=id=>act===id?'<span class="pl ok">Aktivní</span>':'';const use=id=>act!==id?`<button class="btn" data-a="use" data-id="${e(id)}">Aktivovat</button>`:'';
 let items=[];try{items=JSON.parse(S.marquee_items||'[]')}catch(x){}
 const val=k=>k==='marquee_items'?(Array.isArray(items)?items:[]).join('\n'):(S[k]||(k==='idle_timeout_ms'?'45000':''));
 const draw=()=>{vo.innerHTML=wrap(head('Kiosk (iNavi)','Režimy, tlačítka, texty a PIN servisního menu kiosku.')
  +card('Režimy kiosku',`<div class="lx"><div class="rx"><div class="rm"><b>Domácí kiosek</b>${pill('native')}</div><div class="rw">${use('native')}</div></div>`
   +BUILTIN.map(b=>`<div class="rx"><div class="rm"><b>${e(b.name)}</b>${pill(b.id)}<small>Vestavěný režim · ${e(b.file)}</small></div><div class="rw">${use(b.id)}</div></div>`).join('')
   +M.map(m=>`<div class="rx" data-id="${e(m.id)}"><div class="rm"><b>${e(m.name)}</b>${pill(m.id)}<small>${e(m.url)} · ${(m.buttons||[]).length} tlačítek</small></div><div class="rw">${use(m.id)}<button class="btn" data-a="btns">Tlačítka</button><button class="btn" data-a="medit">Upravit</button><button class="btn dn" data-a="mdel">Smazat</button></div></div>`).join('')
   +`</div>`,`<div class="g2x" style="margin-top:14px">${fld('Název nového režimu','<input id="k-n">')}${fld('Adresa (URL)','<input id="k-u" placeholder="https://…">')}</div><div class="rw"><button class="btn pr" data-a="madd">+ Přidat režim</button></div>`)
  +(open&&M.find(m=>m.id===open)?(()=>{const m=M.find(x=>x.id===open);return card('Tlačítka režimu: '+e(m.name),`<div class="lx">${(m.buttons||[]).map(b=>`<div class="rx" data-bid="${e(b.id)}"><div class="rm"><b>${e(b.name)}</b><small>${e(b.url)}</small></div><div class="rw"><button class="btn" data-a="bedit">Upravit</button><button class="btn dn" data-a="bdel">Smazat</button></div></div>`).join('')||empty('Zatím žádná tlačítka.')}</div>`,`<div class="g2x" style="margin-top:14px">${fld('Název tlačítka','<input id="b-n">')}${fld('Adresa (URL)','<input id="b-u" placeholder="https://…">')}</div><div class="rw"><button class="btn pr" data-a="badd">+ Přidat tlačítko</button><button class="btn" data-a="bclose">Zavřít</button></div>`)})():'')
  +card('Nastavení kiosku',`<div class="g2x">${KF.map(([k,l,t])=>fld(l,t?`<textarea data-k="${k}" rows="3">${e(val(k))}</textarea>`:`<input data-k="${k}" value="${e(val(k))}">`)).join('')}</div><div class="rw"><button class="btn pr" data-a="ks">Uložit nastavení kiosku</button></div>`)
  +card('PIN servisního menu',`<p class="st ${P.has_pin?'ok':'wn'}">${P.has_pin?'PIN je nastaven.':'PIN zatím není nastaven – servisní menu na kiosku je zamčené.'}</p><div class="g2x">${fld('Nový PIN (4–8 číslic)','<input type="password" inputmode="numeric" maxlength="8" id="p1" autocomplete="new-password">')}${fld('Zopakujte PIN','<input type="password" inputmode="numeric" maxlength="8" id="p2" autocomplete="new-password">')}</div><div class="rw"><button class="btn pr" data-a="ps">Uložit PIN</button><button class="btn dn" data-a="pc">Zrušit PIN</button></div>`))};
 const reload=async()=>{[M,S,P]=await Promise.all([api('modes','list'),api('settings','list'),api('kiosk_pin','status')]);draw()};
 draw();
 vo.onclick=async ev=>{const b=ev.target.closest('[data-a]');if(!b)return;const a=b.dataset.a,row=b.closest('[data-id]'),mid=row?row.dataset.id:b.dataset.id,brow=b.closest('[data-bid]'),bid=brow&&brow.dataset.bid;
  try{
   if(a==='use'){await api('settings','update',{active_mode_id:b.dataset.id});toast('Režim aktivován (kiosky se přepnou při dalším načtení)');await reload()}
   else if(a==='btns'){open=mid;draw()}else if(a==='bclose'){open=null;draw()}
   else if(a==='medit'){const m=M.find(x=>x.id===mid),r=await ask({title:'Upravit režim',fields:[{id:'n',label:'Název',value:m.name},{id:'u',label:'Adresa (URL)',value:m.url}],ok:'Uložit'});if(r){await api('modes','update',{id:mid,name:r.n.trim(),url:r.u.trim()});toast('Režim uložen');await reload()}}
   else if(a==='mdel'){if(!await yes('Smazat režim i jeho tlačítka?',(M.find(x=>x.id===mid)||{}).name))return;await api('modes','delete',{id:mid});if(open===mid)open=null;await reload();toast('Režim smazán')}
   else if(a==='madd'){const n=$$('#k-n').value.trim(),u=$$('#k-u').value.trim();if(!n||!u)return toast('Vyplňte název i URL.');await api('modes','create',{name:n,url:u});await reload();toast('Režim přidán')}
   else if(a==='badd'){const n=$$('#b-n').value.trim(),u=$$('#b-u').value.trim();if(!n||!u)return toast('Vyplňte název i URL.');await api('mode_buttons','create',{mode_id:open,name:n,url:u});await reload()}
   else if(a==='bedit'){const m=M.find(x=>x.id===open),bt=(m.buttons||[]).find(x=>String(x.id)===String(bid)),r=await ask({title:'Upravit tlačítko',fields:[{id:'n',label:'Název',value:bt.name},{id:'u',label:'Adresa (URL)',value:bt.url}],ok:'Uložit'});if(r){await api('mode_buttons','update',{id:bid,name:r.n.trim(),url:r.u.trim()});await reload();toast('Tlačítko uloženo')}}
   else if(a==='bdel'){await api('mode_buttons','delete',{id:bid});await reload()}
   else if(a==='ks'){const body={};vo.querySelectorAll('[data-k]').forEach(i=>body[i.dataset.k]=i.value.trim());body.marquee_items=JSON.stringify((vo.querySelector('[data-k=marquee_items]').value).split('\n').map(x=>x.trim()).filter(Boolean));await api('settings','update',body);toast('Nastavení kiosku uloženo');S={...S,...body};items=JSON.parse(body.marquee_items)}
   else if(a==='ps'){const p1=$$('#p1').value.trim(),p2=$$('#p2').value.trim();if(!/^[0-9]{4,8}$/.test(p1))return toast('PIN musí mít 4 až 8 číslic.');if(p1!==p2)return toast('PINy se neshodují.');await api('kiosk_pin','set',{pin:p1});toast('PIN uložen');await reload()}
   else if(a==='pc'){if(!await yes('Zrušit PIN?','Servisní menu na kiosku pak zůstane zamčené.','Zrušit PIN'))return;await api('kiosk_pin','clear',{});toast('PIN zrušen');await reload()}
  }catch(x){fail(x)}}}

/* ---------- HitParáda ---------- */
const HD=[['po','Pondělí'],['ut','Úterý'],['st','Středa'],['ct','Čtvrtek'],['pa','Pátek']];
const HL={pending:'Čeká na schválení',approved:'V hlasování',week:'Hraje tento týden',played:'Už hrálo',rejected:'Zamítnuto'};
const HF=[['pending','Čekají'],['approved','Hlasování'],['week','Hraje tento týden'],['played','Už hrálo'],['rejected','Zamítnuté'],['all','Vše']];
function parseSched(raw){const o={};HD.forEach(([k])=>o[k]=[]);raw=(raw||'').trim();if(!raw)return o;
 try{const j=JSON.parse(raw);if(j&&typeof j==='object'){HD.forEach(([k])=>o[k]=(Array.isArray(j[k])?j[k]:[]).map(i=>({time:String(i.time||''),text:String(i.text||'')})));return o}}catch(x){}
 const l=raw.split(/\r?\n/).map(x=>x.trim()).filter(Boolean).map(x=>{const i=x.indexOf('|');return i<0?{time:'',text:x}:{time:x.slice(0,i).trim(),text:x.slice(i+1).trim()}});HD.forEach(([k])=>o[k]=l.map(x=>({...x})));return o}
async function hitparada(){loading();let songs=[],sch={},flt='pending',first=true;
 const load=async()=>{const [s,st]=await Promise.all([api('hitparada_admin','list'),api('settings','list')]);songs=s;sch=parseSched(st.hitparada_schedule);if(first){flt=s.some(x=>x.status==='pending')?'pending':'approved';first=false}draw()};
 const acts=(s,i,n)=>{const B=(a,t,c)=>`<button class="btn${c?' '+c:''}" data-a="${a}">${t}</button>`;let h='';
  if(s.status==='pending')h=B('approved','Schválit','pr')+B('rejected','Zamítnout');
  else if(s.status==='approved')h=B('week','Hraje tento týden','pr')+B('played','Už hrálo')+B('rejected','Zamítnout');
  else if(s.status==='week')h=(i>0?B('up','↑'):'')+(i<n-1?B('down','↓'):'')+B('played','Už hrálo','pr')+B('approved','Zpět do hlasování');
  else if(s.status==='played')h=B('approved','Do hlasování')+B('week','Hraje tento týden');
  else h=B('approved','Schválit','pr');return h+B('edit','Upravit')+B('del','Smazat','dn')};
 const draw=()=>{const list=flt==='all'?songs:songs.filter(s=>s.status===flt);
  vo.innerHTML=wrap(head('HitParáda','Rozpis hraní a schvalování písniček.','<button class="btn" data-a="reload">Obnovit</button>')
  +card('Rozpis Po–Pá',`<div class="days5">${HD.map(([k,n])=>`<div class="dx"><div class="rm"><b>${n}</b><button class="btn" data-a="addrow" data-d="${k}">+ řádek</button></div>${(sch[k]||[]).map((r,i)=>`<div class="hrow"><input data-f="time" data-d="${k}" data-i="${i}" value="${e(r.time)}" placeholder="9:40"><input data-f="text" data-d="${k}" data-i="${i}" value="${e(r.text)}" placeholder="co hraje"><button class="btn dn ic" data-a="delrow" data-d="${k}" data-i="${i}">✕</button></div>`).join('')||'<small>Zatím nic.</small>'}</div>`).join('')}</div>`,'<div class="rw"><button class="btn pr" data-a="ssave">Uložit rozpis</button></div>')
  +card('Písničky',`<div class="chips">${HF.map(([v,n])=>{const c=v==='all'?songs.length:songs.filter(s=>s.status===v).length;return `<button class="chip${flt===v?' on':''}" data-a="flt" data-v="${v}">${n}${c?' ('+c+')':''}</button>`}).join('')}</div>
   <div class="lx">${list.length?list.map((s,i)=>`<div class="rx" data-id="${s.id}"><div class="rm"><b>${flt==='week'?(i+1)+'. ':''}${e(s.title)} <span class="mu">${e(s.artist)}</span></b><small>Navrhl/a: ${e(s.student_name||s.student_code||'—')}${s.student_class?' ('+e(s.student_class)+')':''} · ${e(s.created_at||'')} · ❤ ${s.votes} · ${HL[s.status]||e(s.status)}</small></div><div class="rw">${acts(s,i,list.length)}</div></div>`).join(''):empty('V téhle skupině nejsou žádné písničky.')}</div>`,
   `<div class="g3x" style="margin-top:14px">${fld('Název','<input id="h-t">')}${fld('Interpret','<input id="h-a">')}${fld('Kam',`<select id="h-w"><option value="approved">Do hlasování</option><option value="week">Hraje tento týden</option><option value="pending">Čeká na schválení</option></select>`)}</div><div class="rw"><button class="btn pr" data-a="hadd">+ Přidat písničku</button><button class="btn" data-a="close">Uzavřít týden</button><button class="btn dn" data-a="reset">Vynulovat srdíčka</button></div>`))};
 try{await load()}catch(x){return fail(x)}
 vo.oninput=ev=>{const t=ev.target;if(t.dataset.f)sch[t.dataset.d][+t.dataset.i][t.dataset.f]=t.value};
 vo.onclick=async ev=>{const b=ev.target.closest('[data-a]');if(!b)return;const a=b.dataset.a,row=b.closest('[data-id]'),id=row&&+row.dataset.id,s=songs.find(x=>x.id===id);
  try{
   if(a==='reload')return await load();
   if(a==='flt'){flt=b.dataset.v;return draw()}
   if(a==='addrow'){sch[b.dataset.d].push({time:'',text:''});return draw()}
   if(a==='delrow'){sch[b.dataset.d].splice(+b.dataset.i,1);return draw()}
   if(a==='ssave'){const o={};HD.forEach(([k])=>o[k]=(sch[k]||[]).map(r=>({time:r.time.trim(),text:r.text.trim()})).filter(r=>r.time||r.text));await api('settings','update',{hitparada_schedule:JSON.stringify(o)});sch=parseSched(JSON.stringify(o));draw();return toast('Rozpis uložen')}
   if(a==='hadd'){const t=$$('#h-t').value.trim();if(!t)return toast('Napište název písničky.');await api('hitparada_admin','create',{title:t,artist:$$('#h-a').value.trim(),status:$$('#h-w').value});toast('Písnička přidána');return await load()}
   if(a==='close'){const n=songs.filter(x=>x.status==='week').length;if(!n)return toast('V sekci „Hraje tento týden“ nic není.');if(!await yes('Uzavřít týden?',`Přesune ${n} písniček do „Už hrálo“.`,'Uzavřít'))return;await api('hitparada_admin','week_close',{});toast('Týden uzavřen');return await load()}
   if(a==='reset'){if(!await yes('Vynulovat srdíčka?','U písniček v hlasování. Nelze vrátit zpět.','Vynulovat'))return;await api('hitparada_admin','reset_votes',{});toast('Srdíčka vynulována');return await load()}
   if(['approved','rejected','week','played'].includes(a))await api('hitparada_admin','set_status',{id,status:a});
   else if(a==='up'||a==='down')await api('hitparada_admin','move',{id,dir:a});
   else if(a==='edit'){const r=await ask({title:'Upravit písničku',fields:[{id:'t',label:'Název',value:s.title},{id:'a',label:'Interpret',value:s.artist}],ok:'Uložit'});if(!r)return;await api('hitparada_admin','update',{id,title:r.t,artist:r.a})}
   else if(a==='del'){if(!await yes('Smazat písničku?',s.title+' (včetně srdíček)'))return;await api('hitparada_admin','delete',{id})}
   await load()
  }catch(x){fail(x)}}}

/* ---------- Flappy ---------- */
const FM={easy:'🟢 Easy',classic:'🟠 Classic',hard:'🔴 Hard'};
async function prepImg(file){if(!/^image\//.test(file.type))throw new Error('Vyberte obrázek (PNG, JPEG nebo WebP).');const u=URL.createObjectURL(file);try{const img=await new Promise((r,j)=>{const i=new Image();i.onload=()=>r(i);i.onerror=()=>j(new Error('Obrázek se nepodařilo načíst.'));i.src=u});const w=img.naturalWidth,h=img.naturalHeight,k=Math.min(1,360/Math.max(w,h)),cv=document.createElement('canvas');cv.width=Math.max(1,Math.round(w*k));cv.height=Math.max(1,Math.round(h*k));const c=cv.getContext('2d');c.imageSmoothingQuality='high';c.drawImage(img,0,0,cv.width,cv.height);let o=cv.toDataURL('image/webp',.88);if(!/^data:image\/webp/.test(o))o=cv.toDataURL('image/png');if(o.length>600000)o=cv.toDataURL('image/jpeg',.85);return o}finally{URL.revokeObjectURL(u)}}
async function flappy(){loading();let ch=[],rows=[],cnt={},mode='',img='';
 const imgUrl=c=>`${K}?resource=flappy&op=char_img&id=${c.id}&v=${c.v}`;
 const load=async()=>{const [c,l]=await Promise.all([api('flappy_admin','char_list'),api('flappy_admin','list',null,mode?'&mode='+mode:'')]);ch=c.chars||[];rows=l.rows;cnt=l.counts||{};draw()};
 const draw=()=>{vo.innerHTML=wrap(head('Flappy','Herní postavy a žebříček skóre.')
  +card('Herní postavy',`<div class="lx">${ch.length?ch.map((c,i)=>`<div class="rx" data-cid="${c.id}"><div class="rm av"><img src="${e(imgUrl(c))}" alt=""><div><b>${e(c.name)}</b><small>velikost ${c.scale} · ${Math.round(c.size*.75/1000)} kB</small></div></div><div class="rw"><button class="btn ic" data-a="up" ${i?'':'disabled'}>↑</button><button class="btn ic" data-a="down" ${i<ch.length-1?'':'disabled'}>↓</button><button class="btn" data-a="ren">Přejmenovat</button><button class="btn" data-a="photo">Fotka</button><button class="btn" data-a="scale">Velikost</button><button class="btn dn" data-a="cdel">Smazat</button></div></div>`).join(''):empty('Žádné postavy – ve hře se zobrazí záložní pták.')}</div>`,
   `<div class="g3x" style="margin-top:14px">${fld('Jméno postavy','<input id="f-n">')}${fld('Velikost (1–8)','<input id="f-s" value="3.5">')}${fld('Fotka',`<input type="file" id="f-f" accept="image/*">`,img?'Náhled připraven.':'')}</div><div class="rw"><button class="btn pr" data-a="cadd">+ Přidat postavu</button></div>`)
  +card('Žebříček',`<div class="chips"><select id="f-m"><option value="">Všechny režimy</option>${Object.entries(FM).map(([k,v])=>`<option value="${k}" ${mode===k?'selected':''}>${v}</option>`).join('')}</select><span class="mu">${Object.keys(FM).map(m=>`${FM[m]}: ${cnt[m]||0}`).join(' · ')}</span></div>
   <div class="lx">${rows.length?rows.map(r=>`<div class="rx" data-id="${r.id}"><div class="rm"><b>${e(r.name)} · ${r.score} b. <span class="mu">${FM[r.mode]||e(r.mode)}</span></b><small>${e(r.created_at||'')}${r.entity?' · postava: '+e(r.entity):''}</small></div><div class="rw"><button class="btn" data-a="redit">Upravit</button><button class="btn dn" data-a="rdel">Smazat</button></div></div>`).join(''):empty('Žebříček je zatím prázdný.')}</div>`,
   `<div class="rw" style="margin-top:14px"><button class="btn" data-a="radd">+ Záznam</button><button class="btn dn" data-a="rreset">Vynulovat žebříček</button></div>`))};
 try{await load()}catch(x){return fail(x)}
 vo.onchange=async ev=>{if(ev.target.id==='f-m'){mode=ev.target.value;await load().catch(fail)}if(ev.target.id==='f-f'){const f=ev.target.files[0];img='';if(f)try{img=await prepImg(f);toast('Náhled připraven')}catch(x){fail(x)}}};
 vo.onclick=async ev=>{const b=ev.target.closest('[data-a]');if(!b)return;const a=b.dataset.a,cr=b.closest('[data-cid]'),c=cr&&ch.find(x=>x.id===+cr.dataset.cid),rr=b.closest('[data-id]'),r=rr&&rows.find(x=>x.id===+rr.dataset.id);
  try{
   if(a==='cadd'){const n=$$('#f-n').value.trim();if(!n||!img)return toast('Zadejte jméno a vyberte fotku.');await api('flappy_admin','char_create',{name:n,img,scale:parseFloat($$('#f-s').value.replace(',','.'))||3.5});img='';toast('Postava přidána')}
   else if(a==='up'||a==='down')await api('flappy_admin','char_move',{id:c.id,dir:a});
   else if(a==='ren'){const x=await ask({title:'Přejmenovat postavu',fields:[{id:'n',label:'Jméno',value:c.name}],ok:'Uložit'});if(!x||!x.n.trim())return;await api('flappy_admin','char_update',{id:c.id,name:x.n.trim()})}
   else if(a==='scale'){const x=await ask({title:'Velikost ve hře',fields:[{id:'s',label:'1 až 8 (výchozí 3.5)',value:String(c.scale)}],ok:'Uložit'});if(!x)return;const n=parseFloat(String(x.s).replace(',','.'));if(!n||n<1||n>8)return toast('Zadejte číslo od 1 do 8.');await api('flappy_admin','char_update',{id:c.id,name:c.name,scale:n})}
   else if(a==='photo'){const f=await new Promise(res=>{const i=document.createElement('input');i.type='file';i.accept='image/*';i.onchange=()=>res(i.files[0]);i.click()});if(!f)return;await api('flappy_admin','char_update',{id:c.id,name:c.name,img:await prepImg(f),scale:c.scale})}
   else if(a==='cdel'){if(!await yes('Smazat postavu?',c.name))return;await api('flappy_admin','char_delete',{id:c.id})}
   else if(a==='redit'){const x=await ask({title:'Upravit záznam',fields:[{id:'n',label:'Herní jméno',value:r.name},{id:'s',label:'Skóre',value:String(r.score)}],ok:'Uložit'});if(!x)return;await api('flappy_admin','update',{id:r.id,name:x.n,score:parseInt(x.s,10)||0})}
   else if(a==='rdel'){if(!await yes('Smazat záznam?',`${r.name} (${r.score} b.)`))return;await api('flappy_admin','delete',{id:r.id})}
   else if(a==='radd'){const x=await ask({title:'Nový záznam',fields:[{id:'m',label:'Režim (easy / classic / hard)',value:mode||'classic'},{id:'n',label:'Herní jméno',value:''},{id:'s',label:'Skóre',value:''}],ok:'Přidat'});if(!x||!x.n||!parseInt(x.s,10))return;await api('flappy_admin','create',{mode:x.m.trim().toLowerCase(),name:x.n,score:parseInt(x.s,10)})}
   else if(a==='rreset'){if(!await yes('Vynulovat žebříček?',mode?FM[mode]:'Všechny režimy','Vynulovat'))return;await api('flappy_admin','reset',{mode:mode||'all'})}
   await load()
  }catch(x){fail(x)}}}

/* ---------- Aplikace ---------- */
async function appmgmt(){loading();let U=[],q='';
 try{await tvs();U=await api('app_users','list')}catch(x){return vo.innerHTML=wrap(head('Aplikace','')+card('',`<div class="emp">${e(x.message)}</div>`))}
 const lbl=u=>{const n=(u.admin_tvs||[]).map(id=>(TVS.find(t=>t.id===id)||{}).name||(id==='hitparada'?'HitParáda':id));if(u.admin_kiosk)n.push('Kiosk');return n.join(', ')||'bez oprávnění'};
 const draw=()=>{const rows=U.filter(u=>!q||String(u.nick||'').toLowerCase().includes(q)).sort((a,b)=>(b.is_admin?1:0)-(a.is_admin?1:0)||String(a.nick||'').localeCompare(String(b.nick||''),'cs'));
  vo.innerHTML=wrap(head('Aplikace','Uživatel s admin účtem uvidí v aplikaci záložku „Admin“ a z telefonu může měnit základní věci na vybraných televizích a kiosku.','<button class="btn" data-a="ref">Obnovit</button>')
  +`<input class="srch" id="a-q" placeholder="Hledat podle přezdívky…" value="${e(q)}">`
  +`<div class="lx">${rows.map(u=>{const mine=u.admin_tvs||[];return `<div class="cx rowc" data-id="${u.id}"><div class="rx"><div class="rm"><b>${e(u.nick)} ${u.is_admin?'<span class="pl ok">Admin</span>':''}</b><small>${u.is_admin?'Spravuje: '+e(lbl(u)):'Běžný uživatel'}${u.created_at?' · účet od '+e(String(u.created_at).slice(0,10)):''}</small></div><div class="rw"><button class="btn" data-a="ed">${u.is_admin?'Upravit práva':'Přidělit admin'}</button></div></div>
   <div class="ed" style="display:none"><div class="chips">${TVS.map(t=>`<label class="chip ck"><input type="checkbox" data-tv="${e(t.id)}" ${mine.includes(t.id)?'checked':''}> ${e(t.name)}</label>`).join('')}<label class="chip ck"><input type="checkbox" data-tv="hitparada" ${mine.includes('hitparada')?'checked':''}> HitParáda</label><label class="chip ck"><input type="checkbox" data-kiosk ${u.admin_kiosk?'checked':''}> Kiosk</label></div><div class="rw"><button class="btn pr" data-a="sv">${u.is_admin?'Uložit':'Přidělit admin účet'}</button>${u.is_admin?'<button class="btn dn" data-a="rm">Odebrat admina</button>':''}</div></div></div>`}).join('')||empty('Žádní uživatelé aplikace.')}</div>`)};
 draw();
 vo.oninput=ev=>{if(ev.target.id==='a-q'){q=ev.target.value.trim().toLowerCase();const p=ev.target.selectionStart;draw();const i=$$('#a-q');i.focus();i.setSelectionRange(p,p)}};
 vo.onclick=async ev=>{const b=ev.target.closest('[data-a]');if(!b)return;const a=b.dataset.a,c=b.closest('[data-id]'),id=c&&+c.dataset.id;
  try{
   if(a==='ref'){U=await api('app_users','list');draw()}
   else if(a==='ed'){const p=c.querySelector('.ed');p.style.display=p.style.display==='none'?'block':'none'}
   else if(a==='sv'){const p=c.querySelector('.ed'),t=[...p.querySelectorAll('[data-tv]:checked')].map(i=>i.dataset.tv),k=p.querySelector('[data-kiosk]').checked;if(!t.length&&!k)return toast('Vyberte alespoň jednu televizi nebo kiosk.');await api('app_users','set_admin',{id,is_admin:true,tvs:t,kiosk:k});toast('Admin práva uložena');U=await api('app_users','list');draw()}
   else if(a==='rm'){if(!await yes('Odebrat admin práva?','','Odebrat'))return;await api('app_users','set_admin',{id,is_admin:false,tvs:[],kiosk:false});toast('Admin práva odebrána');U=await api('app_users','list');draw()}
  }catch(x){fail(x)}}}

/* ---------- Uživatelé ---------- */
const ROLES=[['superadmin','Super Admin (vše)'],['admin_vratnice','Admin – Vrátnice'],['admin_infocentrum','Admin – Infocentrum'],['admin_dm','Admin – Domov mládeže'],['admin_hitparada','Admin – pouze HitParáda'],['editor','Editor (všechny TV)']];
const ALLTV=['vratnice','infocentrum','domovmladeze'];
const payload=(role,kiosk)=>{if(role==='superadmin')return{role:'superadmin',devices:[]};if(role==='admin_hitparada')return{role:'admin',devices:['hitparada']};const t=role==='admin_vratnice'?['vratnice']:role==='admin_infocentrum'?['infocentrum']:role==='admin_dm'?['domovmladeze']:ALLTV;return{role:'admin',devices:kiosk?[...t,'kiosk']:t}};
async function users(){loading();let U=[],I=[];
 try{await tvs();U=await api('users','list')}catch(x){return fail(x)}
 const sup=ME&&ME.role==='superadmin';if(sup)try{I=await api('invites','list')}catch(x){}
 const devName=d=>(TVS.find(t=>t.id===d)||{}).name||(d==='kiosk'?'Kiosk':d==='hitparada'?'HitParáda':d);
 const opts=ROLES.map(([v,l])=>`<option value="${v}">${l}</option>`).join('');
 const draw=()=>{vo.innerHTML=wrap(head('Uživatelé','Účty správců a pozvánky.')
  +(sup?card('Pozvat e-mailem',`<div class="g2x"><div>${fld('E-mail','<input type="email" id="i-e">')}${fld('Jméno / popisek (volitelné)','<input id="i-l">')}${fld('Role',`<select id="i-r">${opts}</select>`)}${fld('Platnost odkazu','<select id="i-h"><option value="24">24 hodin</option><option value="72" selected>72 hodin</option><option value="168">7 dní</option></select>')}<label class="chip ck"><input type="checkbox" id="i-k"> Přístup ke správě kiosku</label><div class="rw" style="margin-top:12px"><button class="btn pr" data-a="isend">Odeslat pozvánku</button></div><small class="mu">Pozvaný si sám nastaví heslo a PIN.</small></div>
   <div><h4>Čekající pozvánky</h4><div class="lx">${I.map(i=>`<div class="rx" data-iid="${i.id}"><div class="rm"><b>${e(i.email||i.label||'Pozvánka (odkaz)')}</b><small>${i.role==='superadmin'?'Super Admin':i.devices?e(i.devices.split(',').map(devName).join(', ')):'bez přístupu'} · platí do ${e(String(i.expires_at||'').replace('T',' '))}</small></div><div class="rw">${i.email?'<button class="btn" data-a="ires">Poslat znovu</button>':''}<button class="btn dn" data-a="idel">Zrušit</button></div></div>`).join('')||empty('Žádné čekající pozvánky.')}</div></div></div>`):'')
  +card('Účty',`<div class="lx">${U.map(u=>`<div class="rx" data-uid="${u.id}"><div class="rm"><b>${e(u.email)} ${u.role==='superadmin'?'<span class="pl ok">Super Admin</span>':''}</b><small>${e(u.label||'')}${u.devices&&u.devices.length?' · '+e(u.devices.map(devName).join(', ')):''}${u.last_used_at?' · naposledy '+e(String(u.last_used_at).slice(0,10)):''}</small></div><div class="rw">${sup&&u.id!==ME.id?'<button class="btn" data-a="uacc">Role</button><button class="btn dn" data-a="udel">Smazat</button>':''}</div></div>`).join('')}</div>`,
   `<h4 style="margin-top:18px">Nový účet</h4><div class="g3x">${fld('E-mail','<input type="email" id="n-e">')}${fld('Heslo (min. 8 znaků)','<input type="password" id="n-p" autocomplete="new-password">')}${fld('Role',`<select id="n-r">${opts}</select>`)}</div><div class="rw"><button class="btn pr" data-a="ucre">+ Vytvořit uživatele</button></div>`))};
 draw();
 vo.onclick=async ev=>{const b=ev.target.closest('[data-a]');if(!b)return;const a=b.dataset.a,ur=b.closest('[data-uid]'),u=ur&&U.find(x=>x.id===+ur.dataset.uid),ir=b.closest('[data-iid]'),iid=ir&&+ir.dataset.iid;
  try{
   if(a==='isend'){const em=$$('#i-e').value.trim();if(!em)return toast('Vyplňte e-mail.');const r=await api('invites','create',{email:em,label:$$('#i-l').value.trim(),hours:+$$('#i-h').value,...payload($$('#i-r').value,$$('#i-k').checked)});
    if(r.sent)toast('Pozvánka odeslána na '+em);else await ask({title:'E-mail se nepodařilo odeslat',text:(r.mail_error||'')+' Odkaz zkopírujte ručně:',fields:[{id:'l',label:'Odkaz na pozvánku',value:r.link}],ok:'Hotovo'});I=await api('invites','list');draw()}
   else if(a==='ires'){const r=await api('invites','resend',{id:iid});if(r.sent)toast('Pozvánka odeslána znovu');else await ask({title:'E-mail se nepodařilo odeslat',fields:[{id:'l',label:'Nový odkaz',value:r.link}],ok:'Hotovo'})}
   else if(a==='idel'){if(!await yes('Zrušit pozvánku?','','Zrušit'))return;await api('invites','delete',{id:iid});I=await api('invites','list');draw();toast('Pozvánka zrušena')}
   else if(a==='ucre'){const em=$$('#n-e').value.trim(),pw=$$('#n-p').value;if(!em||pw.length<8)return toast('Vyplňte e-mail a heslo (min. 8 znaků).');await api('users','create',{email:em,password:pw,...payload($$('#n-r').value,false)});U=await api('users','list');draw();toast('Uživatel vytvořen')}
   else if(a==='udel'){if(!await yes('Smazat uživatele?',u.email))return;await api('users','delete',{id:u.id});U=await api('users','list');draw();toast('Uživatel smazán')}
   else if(a==='uacc'){const r=await ask({title:'Role – '+u.email,fields:[{id:'r',label:'Role',type:'select',value:u.role==='superadmin'?'superadmin':'editor',options:ROLES},{id:'k',label:'Přístup ke kiosku',type:'select',value:(u.devices||[]).includes('kiosk')?'1':'0',options:[['0','Ne'],['1','Ano']]}],ok:'Uložit'});if(!r)return;await api('users','update_access',{id:u.id,...payload(r.r,r.k==='1')});U=await api('users','list');draw();toast('Role uložena')}
  }catch(x){fail(x)}}}

window.NATIVE=Object.assign(window.NATIVE||{},{custom,marquee,meme,settings,modes_manager,kiosk,hitparada,flappy,appmgmt,users});
})();
