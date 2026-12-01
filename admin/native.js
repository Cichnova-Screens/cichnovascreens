/* admin/native.js – nativní sekce Novinky, Fotogalerie, Režimy televizí (API: /kiosk/api.php) */
(function(){
const K='/kiosk/api.php',e=s=>String(s==null?'':s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
async function kapi(res,op,body,q){const r=await fetch(`${K}?resource=${res}&op=${op}${q||''}`,{method:body?'POST':'GET',credentials:'include',headers:body?{'Content-Type':'application/json'}:{},body:body?JSON.stringify(body):undefined});const d=await r.json().catch(()=>({}));if(!r.ok)throw new Error(d.error||'HTTP '+r.status);return d}
const fail=x=>{toast(x.message||String(x))};
const head=(t,sub)=>`<div class="ph" style="margin-bottom:18px"><div><h2>${t}</h2><p>${sub||''}</p></div></div>`;
const TYPES=['Důležité','Studium','Akce'];
let TVS=[];
const tvName=id=>(TVS.find(t=>t.id===id)||{}).name||id;

/* ---------- NOVINKY ---------- */
async function news(){
 vo.innerHTML=head('Novinky','Zobrazují se na vybraných televizích (Aktuality v playlistu i původní stránky).')+'<p class="hint">Načítám…</p>';
 let L=[];try{[TVS,L]=await Promise.all([kapi('tvs','list'),kapi('news','list',null,'&limit=100')])}catch(x){return fail(x)}
 const form=n=>`<div class="card" style="padding:16px;margin-bottom:14px" data-nid="${n?n.id:''}"><div class="f"><label>Nadpis</label><input data-k="title" value="${e(n&&n.title)}"></div><div class="f"><label>Text</label><textarea data-k="body" rows="4">${e(n&&n.body)}</textarea></div>
 <div class="row" style="gap:10px;flex-wrap:wrap;align-items:flex-end"><div class="f" style="flex:1;min-width:200px"><label>Obrázek (URL)</label><input data-k="image" value="${e(n&&n.image)}" placeholder="https://…"></div><button class="btn" data-a="img">Nahrát</button>
 <div class="f"><label>Typ</label><select data-k="type">${TYPES.map(t=>`<option ${n&&n.type===t?'selected':''}>${t}</option>`).join('')}</select></div></div>
 <div class="f"><label>Televize (nic = všechny)</label><div class="row" style="gap:12px;flex-wrap:wrap">${TVS.map(t=>`<label class="row" style="gap:5px;text-transform:none;letter-spacing:0;font-size:13px"><input type="checkbox" data-tv="${t.id}" ${n&&(','+n.tv_ids+',').includes(','+t.id+',')?'checked':''}> ${e(t.name)}</label>`).join('')}</div></div>
 <div class="row" style="gap:8px"><button class="btn pr" data-a="save">${n?'Uložit změny':'Přidat novinku'}</button>${n?'<button class="btn" data-a="del">Smazat</button><button class="btn" data-a="cancel">Zrušit</button>':''}</div></div>`;
 const draw=ed=>{vo.innerHTML=head('Novinky','Zobrazují se na vybraných televizích (Aktuality v playlistu i původní stránky).')+(ed?'':form(null))+
  L.map(n=>n.id===ed?form(n):`<div class="card" style="padding:14px;margin-bottom:10px;display:flex;gap:14px;align-items:flex-start">${n.image?`<img src="${e(n.image)}" style="width:96px;height:64px;object-fit:cover;border-radius:8px">`:''}<div style="flex:1;min-width:0"><span class="pill">${e(n.type)}</span> <b>${e(n.title)}</b><p class="hint" style="margin:4px 0">${e(String(n.body).slice(0,160))}</p><span class="hint">${n.tv_ids?n.tv_ids.split(',').map(tvName).join(', '):'Všechny televize'} · ${new Date(n.ts*1000).toLocaleDateString('cs-CZ')}</span></div><button class="btn" data-ed="${n.id}">Upravit</button></div>`).join('')||'<p class="hint">Zatím žádné novinky.</p>'};
 draw(0);
 vo.onclick=async ev=>{const t=ev.target,c=t.closest('[data-nid]');
  if(t.dataset.ed)return draw(+t.dataset.ed);
  if(!c)return;const g=k=>c.querySelector(`[data-k="${k}"]`).value,id=c.dataset.nid;
  if(t.dataset.a==='cancel')draw(0);
  else if(t.dataset.a==='img'){const f=document.createElement('input');f.type='file';f.accept='image/*';f.onchange=async()=>{try{toast('Nahrávám…');const j=await up1(f.files[0]);c.querySelector('[data-k="image"]').value=j.url}catch(x){fail(x)}};f.click()}
  else if(t.dataset.a==='del'){const r=await ask({title:'Smazat novinku?',text:g('title'),ok:'Smazat'});if(r)try{await kapi('news','delete',{id:+id});L=L.filter(n=>n.id!=id);draw(0)}catch(x){fail(x)}}
  else if(t.dataset.a==='save'){if(!g('title').trim()||!g('body').trim())return toast('Vyplňte nadpis a text.');const b={title:g('title').trim(),body:g('body'),image:g('image').trim(),type:g('type'),tv_ids:[...c.querySelectorAll('[data-tv]:checked')].map(x=>x.dataset.tv)};
   try{if(id)await kapi('news','update',{...b,id:+id});else await kapi('news','create',b);toast('Uloženo');news()}catch(x){fail(x)}}};
}

/* ---------- FOTOGALERIE ---------- */
async function photos(){
 vo.innerHTML=head('Fotogalerie','Alba a fotky pro televize a kiosek.')+'<p class="hint">Načítám…</p>';
 let L=[];try{L=await kapi('photos','list')}catch(x){return fail(x)}
 const alb={};L.forEach(p=>{(alb[p.album]=alb[p.album]||[]);if(p.desc!=='__album_placeholder__')alb[p.album].push(p)});
 vo.innerHTML=head('Fotogalerie','Alba a fotky pro televize a kiosek.')+`<div class="row" style="margin-bottom:14px"><button class="btn pr" data-a="album">+ Nové album</button></div>`+(Object.keys(alb).map(a=>`<div class="card" style="padding:16px;margin-bottom:14px"><div class="row" style="justify-content:space-between;margin-bottom:10px"><b>${e(a)}</b><span class="row" style="gap:6px"><button class="btn" data-a="add" data-al="${e(a)}">+ Fotka</button><button class="btn" data-a="url" data-al="${e(a)}">+ z URL</button><button class="btn" data-a="delal" data-al="${e(a)}">Smazat album</button></span></div><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px">${alb[a].map(p=>`<div style="position:relative"><img src="${e(p.url)}" style="width:100%;height:90px;object-fit:cover;border-radius:8px" title="${e(p.desc)}"><button class="btn" data-a="delp" data-id="${p.id}" style="position:absolute;top:4px;right:4px;padding:2px 8px">✕</button></div>`).join('')||'<span class="hint">Prázdné album</span>'}</div></div>`).join('')||'<p class="hint">Zatím žádná alba.</p>');
 vo.onclick=async ev=>{const t=ev.target.closest('[data-a]');if(!t)return;const A=t.dataset.a,al=t.dataset.al;
  try{
   if(A==='album'){const r=await ask({title:'Nové album',fields:[{id:'n',label:'Název',value:''}],ok:'Vytvořit'});if(r&&r.n.trim()){await kapi('photos','album_create',{name:r.n.trim()});photos()}}
   else if(A==='delal'){const r=await ask({title:'Smazat album?',text:al+' (včetně všech fotek)',ok:'Smazat'});if(r){await kapi('photos','album_delete',{album:al});photos()}}
   else if(A==='delp'){await kapi('photos','delete',{id:+t.dataset.id});photos()}
   else if(A==='url'){const r=await ask({title:'Fotka z URL',fields:[{id:'u',label:'Adresa obrázku',value:''},{id:'d',label:'Popis (volitelné)',value:''}],ok:'Přidat'});if(r&&r.u.trim()){await kapi('photos','create',{album:al,url:r.u.trim(),desc:r.d});photos()}}
   else if(A==='add'){const f=document.createElement('input');f.type='file';f.accept='image/*';f.multiple=true;f.onchange=async()=>{try{for(const x of f.files){toast('Nahrávám '+x.name+'…');const j=await up1(x);await kapi('photos','create',{album:al,url:j.url,desc:x.name})}photos()}catch(x){fail(x)}};f.click()}
  }catch(x){fail(x)}};
}

/* ---------- REŽIMY TELEVIZÍ ---------- */
async function modes(){
 vo.innerHTML=head('Režimy televizí','Co se právě zobrazuje na původních stránkách televizí.')+'<p class="hint">Načítám…</p>';
 try{TVS=await kapi('tvs','list')}catch(x){return fail(x)}
 const M=[['standard','Standardní'],['dod','Den otevřených dveří'],['hovorove','Hovorové hodiny'],['udrzba','Údržba'],['custom','Vlastní stránka (URL)']];
 vo.innerHTML=head('Režimy televizí','Co se právě zobrazuje na původních stránkách televizí.')+`<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:14px">`+TVS.map(t=>`<div class="card" style="padding:16px" data-tv="${t.id}"><b>${e(t.name)}</b><div class="f"><label>Režim</label><select data-k="mode">${M.map(([v,l])=>`<option value="${v}" ${t.current_mode===v?'selected':''}>${l}</option>`).join('')}</select></div><div class="f" data-u style="display:${t.current_mode==='custom'?'block':'none'}"><label>Adresa stránky</label><input data-k="url" value="${e(t.custom_url)}" placeholder="/kiosk/rezim-verejnost.html"></div><button class="btn pr" data-a="set">Použít</button></div>`).join('')+'</div>';
 vo.onchange=ev=>{const c=ev.target.closest('[data-tv]');if(c&&ev.target.dataset.k==='mode')c.querySelector('[data-u]').style.display=ev.target.value==='custom'?'block':'none'};
 vo.onclick=async ev=>{const t=ev.target.closest('[data-a="set"]');if(!t)return;const c=t.closest('[data-tv]');try{await kapi('tvs','update',{id:c.dataset.tv,current_mode:c.querySelector('[data-k=mode]').value,custom_url:c.querySelector('[data-k=url]').value.trim()});toast('Režim změněn')}catch(x){fail(x)}};
}
window.NATIVE={news,photos,modes};
})();
