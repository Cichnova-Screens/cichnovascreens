/* admin/prezentace.js – záložka Prezentace školy (Obsah): texty, čísla, obory, termíny a nastavení TV prezentace. Ukládá přes /screens/api.php?op=prezsave */
(function(){
const API='/screens/api.php',D=window.PREZ_DEFAULTS,SL=window.PREZ_SLIDES;
const e=s=>String(s==null?'':s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const cl=o=>JSON.parse(JSON.stringify(o));
let C=null,rev=0;
const SF=[['short','Krátký název (nadpis)'],['name','Celý název školy'],['tag','Slogan'],['addr','Adresa'],['tel','Telefon'],['mail','E-mail'],['web','Web'],['qr','Odkaz v QR kódu (telefon)']];
const LS={stats:{t:'Čísla o škole',f:[['n','Číslo'],['l','Popisek']],n:{n:'',l:''}},why:{t:'Proč k nám',f:[['t','Nadpis'],['d','Text']],n:{t:'',d:''}},events:{t:'Termíny a akce',f:[['d','Kdy / typ'],['t','Název'],['x','Doplňující text']],n:{d:'',t:'',x:''}}};
const inp=(p,v,l,w)=>`<div class="f" style="flex:${w||1};min-width:180px"><label>${l}</label><input data-p="${p}" value="${e(v)}"></div>`;
function list(k){const L=LS[k];return `<div class="card" style="padding:16px;margin-bottom:14px"><h3 style="margin:0 0 10px">${L.t}</h3>${C[k].map((x,i)=>`<div class="row" style="gap:10px;flex-wrap:wrap;align-items:flex-end;margin-bottom:6px">${L.f.map(f=>`<div class="f" style="flex:1;min-width:150px"><label>${f[1]}</label><input data-l="${k}" data-i="${i}" data-f="${f[0]}" value="${e(x[f[0]])}"></div>`).join('')}<button class="btn" data-del="${k}:${i}">✕</button></div>`).join('')}<button class="btn" data-add="${k}">+ Přidat</button></div>`}
function draw(){
 const s=C.school,y=window.scrollY||0;
 vo.innerHTML=`<div class="prz"><div class="ph" style="margin-bottom:18px"><div><h2>Prezentace školy</h2><p>Obsah pro TV (slide to slide), iNavi (dotyk na šířku) a Áčko / Extra touch (dotyk na výšku). Změny se na obrazovkách projeví do ~10 s.</p></div><div class="row" style="gap:8px"><button class="btn" data-a="reset">Výchozí texty</button><button class="btn pr" data-a="save">Uložit</button></div></div>
 <div class="card" style="padding:16px;margin-bottom:14px"><h3 style="margin:0 0 10px">Škola a kontakty</h3><div class="row" style="gap:10px;flex-wrap:wrap">${SF.map(f=>inp('school.'+f[0],s[f[0]],f[1])).join('')}</div></div>
 <div class="card" style="padding:16px;margin-bottom:14px"><h3 style="margin:0 0 10px">TV prezentace</h3>${inp('tv.dur',C.tv.dur,'Doba jednoho slidu (s)')}<div class="row" style="gap:16px;flex-wrap:wrap;margin-top:8px">${SL.map(x=>`<label class="row" style="gap:5px;text-transform:none;letter-spacing:0;font-size:13px"><input type="checkbox" data-sl="${x[0]}" ${C.tv.off.includes(x[0])?'':'checked'}>${x[1]}</label>`).join('')}</div></div>
 <div class="card" style="padding:16px;margin-bottom:14px"><h3 style="margin:0 0 10px">Přehled oborů (TV a „O škole“)</h3>${C.groups.map((g,i)=>`<div class="f"><label>Skupina</label><input data-g="${i}" data-f="t" value="${e(g.t)}"></div><div class="f"><label>Obory (jeden na řádek)</label><textarea rows="${Math.max(2,g.items.length)}" data-g="${i}" data-f="items">${e(g.items.join('\n'))}</textarea></div>`).join('')}<p class="hint">Interaktivní Průvodce obory (<code>/pruvodce-obory.html</code>) se v dotykových panelech otevírá přímo a upravuje se samostatně.</p></div>
 ${list('stats')}${list('why')}${list('events')}
 <p class="hint">Náhledy: <a href="/prezentace/tv.html" target="_blank">TV</a> · <a href="/prezentace/inavi.html" target="_blank">iNavi</a> · <a href="/prezentace/acko.html" target="_blank">Áčko / Extra touch</a></p></div>`;
 scrollTo(0,y);
}
async function load(){const r=await fetch(API+'?op=prez&since=-1&t='+Date.now(),{credentials:'include',cache:'no-store'}),j=await r.json();rev=j.rev;C=cl(D);if(j.cfg){Object.assign(C,j.cfg);C.school=Object.assign({},D.school,j.cfg.school);C.tv=Object.assign({},D.tv,j.cfg.tv)}C.tv.off=C.tv.off||[]}
async function save(){try{const r=await fetch(API+'?op=prezsave',{method:'POST',credentials:'include',headers:{...HD,'Content-Type':'application/json'},body:JSON.stringify({base:rev,cfg:C})}),j=await r.json().catch(()=>({}));if(r.status===409){toast('Mezitím někdo uložil jiné změny – stránka se znovu načte.');await load();return draw()}if(!r.ok)throw new Error(j.error||'Uložení selhalo');rev=j.rev;toast('Uloženo – obrazovky se aktualizují do ~10 s')}catch(x){toast(x.message||String(x))}}
async function prezentace(){
 vo.innerHTML='<div class="pgx"><div class="emp">Načítám…</div></div>';
 try{await load()}catch(x){vo.innerHTML='<div class="pgx"><div class="emp">Nepodařilo se načíst: '+e(x.message||x)+'</div></div>';return}
 draw();
 vo.oninput=ev=>{const t=ev.target;if(!t.closest('.prz'))return;if(t.dataset.p){const[a,b]=t.dataset.p.split('.');C[a][b]=t.value}else if(t.dataset.l)C[t.dataset.l][+t.dataset.i][t.dataset.f]=t.value;else if(t.dataset.g!==undefined){const g=C.groups[+t.dataset.g];g[t.dataset.f]=t.dataset.f==='items'?t.value.split('\n').map(x=>x.trim()).filter(Boolean):t.value}};
 vo.onchange=ev=>{const t=ev.target;if(!t.closest('.prz'))return;if(t.dataset.sl){const o=C.tv.off,i=o.indexOf(t.dataset.sl);t.checked?i>=0&&o.splice(i,1):i<0&&o.push(t.dataset.sl)}};
 vo.onclick=async ev=>{const t=ev.target.closest('button');if(!t)return;
  if(t.dataset.a==='save')save();
  else if(t.dataset.a==='reset'){if(await ask({title:'Vrátit výchozí texty?',text:'Neuložené i uložené úpravy v editoru se přepíšou výchozím obsahem (uložíte tlačítkem Uložit).',ok:'Vrátit'})){C=cl(D);draw()}}
  else if(t.dataset.add){C[t.dataset.add].push(cl(LS[t.dataset.add].n));draw()}
  else if(t.dataset.del){const[k,i]=t.dataset.del.split(':');C[k].splice(+i,1);draw()}};
}
window.NATIVE=Object.assign(window.NATIVE||{},{prezentace});
})();
