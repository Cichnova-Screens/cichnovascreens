/* mods.js – moduly napojené na data školy (Aktuality, Počasí, Citát, Běžící text); sdílí admin i přehrávač */
(function(){
var W=window,D=document;
var esc=function(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})};
var css='.nw{justify-content:flex-start;gap:1.3cqw}.nw h4{margin:0 0 .6cqw}.nw article{border-left:.5cqw solid var(--pr,#ed6b06);padding-left:1.6cqw}.nw article b{display:block;font-size:2.3cqw;line-height:1.2}.nw article span{display:block;font-size:1.7cqw;opacity:.8;margin-top:.3cqw}.nw .nl i{font-style:normal;opacity:.6;font-size:2cqw}'+
'.qt{text-align:center;align-items:center}.qt q{font-size:3.2cqw;font-style:italic;quotes:none;line-height:1.3}.qt small{font-size:1.9cqw;opacity:.75;margin-top:1.4cqw}'+
'.wx{align-items:center;text-align:center}.wx .t{font-size:8cqw;font-weight:700;line-height:1}.wx .d{font-size:2.2cqw;opacity:.85;margin-top:1cqw}'+
'.mq{overflow:hidden}.mq div{white-space:nowrap;font-size:3.2cqw;font-weight:600;padding-left:100%;animation:scrx 20s linear infinite}@keyframes scrx{to{transform:translateX(-100%)}}'+
'.port .nw article b{font-size:4cqw}.port .nw article span{font-size:3cqw}.port .qt q{font-size:5cqw}.port .qt small,.port .wx .d{font-size:3.2cqw}.port .wx .t{font-size:14cqw}.port .mq div{font-size:5cqw}';
var st=D.createElement('style');
css+='.cell.fz{position:absolute;min-width:0}.cell .rz{position:absolute;right:0;bottom:0;width:22px;height:22px;background:var(--pr,#ed6b06);cursor:nwse-resize;clip-path:polygon(100% 0,100% 100%,0 100%);z-index:3}'+
'.lg{flex-direction:row;justify-content:space-around;align-items:center;gap:2cqw;padding:1cqw}.lg img{max-height:90%;max-width:46%;object-fit:contain}'+
'.gal{position:relative;width:100%;height:100%;background:#f9fafc}.gal img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;object-position:center;opacity:0;transition:opacity .9s}'+
'.ct{justify-content:center;gap:.8cqw;text-align:center}.ct div{font-size:2cqw}.ct b{font-size:2.2cqw}.port .ct div,.port .ct b{font-size:3cqw}'+
'.wx .ic{font-size:6cqw;line-height:1}.wx .x{margin-top:.6cqw}';
css+='.wx{display:grid;grid-template-columns:auto 1fr;align-items:center;column-gap:2.5cqw;text-align:left;padding:1cqw 3cqw}.wx .ic{grid-column:1;grid-row:1/5;font-size:9cqw}.wx>div:not(.ic){grid-column:2}.wx .t{font-size:6.5cqw}'+
'.lg b{font-size:2.6cqw;line-height:1.15;max-width:48%}.port .lg b{font-size:3.2cqw}'+
'.dt{align-items:center;text-align:center}.dt .t{font-size:11cqw;font-weight:800;line-height:1}.dt .dd{font-size:2.3cqw;opacity:.85;margin-top:1cqw;text-transform:capitalize}'+
'.ct{background-image:linear-gradient(135deg,rgba(237,107,6,.18),transparent)}';
css+='.cell.fz{border-radius:1.6cqw;box-shadow:0 .6cqw 2cqw rgba(0,0,0,.35)}.gal{border-radius:1.6cqw}';
css+='.pf-h{flex:0 0 16cqw;box-sizing:border-box;display:flex;align-items:center;justify-content:space-between;padding:0 4cqw;background:#f9fafc;color:#0f172a;border-bottom:1px solid #e6e9f0;position:relative;z-index:2;font-family:Inter,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'+
'.pf-lg{display:flex;flex-direction:column;align-items:flex-start;gap:.35cqw}.pf-lg img{height:6.6cqw;width:auto;display:block;mix-blend-mode:multiply}.pf-lg span{display:block;font-size:1.35cqw;line-height:1.25;text-transform:uppercase;font-weight:400;white-space:nowrap;color:#0f172a}.pf-lg b{font-weight:800}'+
'.pf-r{display:flex;align-items:center;gap:3cqw}.pf-clk{font-size:6.6cqw;font-weight:700;line-height:1;letter-spacing:-.02em;font-variant-numeric:tabular-nums}.pf-sep{width:1px;align-self:stretch;margin:3cqw 0;background:#e3e7ee}'+
'.pf-wx{display:flex;flex-direction:column;align-items:flex-start;gap:.8cqw}.pf-wx small{font-size:1.2cqw;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#64748b;line-height:1}.pf-wx b{font-size:5cqw;font-weight:700;line-height:1;white-space:nowrap}'+
'.pf-f{flex:0 0 auto;box-sizing:border-box;display:flex;flex-wrap:wrap;justify-content:space-evenly;align-items:center;row-gap:1.8cqw;padding:2.4cqw 2cqw;background:#fafbfd;color:#0f172a;border-top:1px solid #e6e9f0;position:relative;z-index:2;font-family:Inter,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'+
'.pf-f .br{display:none;flex-basis:100%;height:0}.port .pf-f .br{display:block}.pf-i{display:flex;align-items:center;gap:1.1cqw;padding:0 1.8cqw;min-width:0}.pf-i+.pf-i{border-left:1px solid #e9ecf1}.pf-i+.br+.pf-i{border-left:0}'+
'.pf-i svg{width:2.3cqw;height:2.3cqw;flex:none;stroke:#ed6b06;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}.pf-i span{display:block;font-size:1.85cqw;font-weight:600;line-height:1.15;white-space:nowrap}.pf-i small{display:block;font-size:1.1cqw;font-weight:600;letter-spacing:.06em;text-transform:uppercase;color:#64748b;line-height:1.1;margin-bottom:.2cqw}';
var PFI={pin:'<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',tel:'<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',mail:'<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',web:'<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',info:'<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>'};
function pfi(k,t,lb){return '<div class="pf-i"><svg viewBox="0 0 24 24" aria-hidden="true">'+PFI[k]+'</svg>'+(lb?'<div><small>'+lb+'</small><span>'+t+'</span></div>':'<span>'+t+'</span>')+'</div>'}
var PWC=null,PWU='https://api.open-meteo.com/v1/forecast?latitude=49.23&longitude=16.55&current=temperature_2m';
function pwx(e){var b=e.querySelector('b');if(!b)return;if(PWC&&Date.now()-PWC.t<6e5){b.textContent=PWC.v;return}
 fetch(PWU,{cache:'no-store'}).then(function(r){return r.json()}).then(function(d){PWC={t:Date.now(),v:Math.round(d.current.temperature_2m)+' °C'};D.querySelectorAll('[data-pwx] b').forEach(function(x){x.textContent=PWC.v})}).catch(function(){if(PWC)b.textContent=PWC.v})}
st.textContent=css;D.head.appendChild(st);
var TVS=[['infocentrum','Infocentrum'],['vratnice','Vrátnice'],['domovmladeze','Domov mládeže']];
var MOD={
 logos:{ic:'🏫',t:'Loga',d:'Logo školy a název (záhlaví panelu).',def:{a:'/logo.jpg',b:'',t:'Střední škola a vyšší odborná škola informatiky a financí Brno',bg:'#ffffff',fg:'#12163a'},f:[['a','Logo vlevo','file'],['b','Logo vpravo','file'],['t','Text vedle loga','text'],['bg','Pozadí','color'],['fg','Barva textu','color']]},
 gallery:{ic:'🎞',t:'Galerie obrázků',d:'Fotky z Fotogalerie (album) nebo ručně vložené obrázky; střídají se samy.',def:{album:'*',s1:'',s2:'',s3:'',s4:'',s5:'',s6:'',urls:'',sec:8,bg:'#f9fafc'},f:[['album','Album z Fotogalerie (* = všechna, prázdné = jen ručně)','text'],['s1','Obrázek 1','file'],['s2','Obrázek 2','file'],['s3','Obrázek 3','file'],['s4','Obrázek 4','file'],['sec','Sekund na obrázek','text']]},
 contact:{ic:'📞',t:'Kontakty',d:'Adresa, telefon, e-mail a web školy.',def:{l1:'Čichnova 982/23, 624 00 Brno',l2:'+420 541 123 222',l3:'info@cichnovabrno.cz',l4:'www.cichnovabrno.cz',l5:'Školní redakce redakce@cichnovabrno.cz',bg:'#12163a'},f:[['l1','Řádek 1','text'],['l2','Řádek 2','text'],['l3','Řádek 3','text'],['l4','Řádek 4','text'],['l5','Řádek 5','text'],['bg','Pozadí','color']]},
 dtime:{ic:'🕒',t:'Čas a datum',d:'Velký čas, den a datum.',def:{bg:'#12163a'},f:[['bg','Pozadí','color']]},
 news:{ic:'📰',t:'Aktuality',d:'Aktuality zadané v administraci TV (vybraná obrazovka).',def:{title:'Aktuality',tv:'infocentrum',n:4,bg:'#12163a'},f:[['title','Nadpis','text'],['tv','Aktuality z televize','sel',TVS],['n','Počet aktualit','text'],['bg','Pozadí','color']]},
 weather:{ic:'⛅',t:'Počasí',d:'Aktuální teplota (Open-Meteo, bez API klíče).',def:{label:'Počasí Brno',lat:'49.1913',lon:'16.5849',bg:'#0f3a5c'},f:[['label','Popisek','text'],['lat','Zeměpisná šířka','text'],['lon','Zeměpisná délka','text'],['bg','Pozadí','color']]},
 quote:{ic:'❝',t:'Citát',d:'Vlastní citát s autorem.',def:{text:'Vzdělání je nejsilnější zbraň, kterou můžete použít ke změně světa.',author:'Nelson Mandela',bg:'#26262c'},f:[['text','Citát','area'],['author','Autor','text'],['bg','Pozadí','color']]},
 marquee:{ic:'↔',t:'Běžící text',d:'Jednořádkový text, který se posouvá zprava doleva.',def:{text:'Vítejte na Střední škola a vyšší odborná škola informatiky a financí Brno • www.cichnovabrno.cz',bg:'#ed6b06'},f:[['text','Text','text'],['bg','Pozadí','color']]}
};
function html(c){
 if(!c||!MOD[c.k])return undefined;var d=c.d,bg='background:'+esc(d.bg||'#26262c');
 if(c.k==='logos')return '<div class="m lg" style="'+bg+';color:'+esc(d.fg||'#12163a')+'">'+[d.a,d.b].map(function(u){return u?'<img src="'+esc(u)+'" alt="">':''}).join('')+(d.t?'<b>'+esc(d.t)+'</b>':'')+(d.a||d.b||d.t?'':'<i style="opacity:.5">Nahrajte loga</i>')+'</div>';
 if(c.k==='dtime')return '<div class="m dt" style="'+bg+'"><div class="t" data-clk="0"></div><div class="dd" data-dt></div></div>';
 if(c.k==='gallery'){var gbg=/^#0{3}(0{3})?$/i.test(String(d.bg||'').trim())?'':String(d.bg||'').trim(),gst=gbg?' style="background:'+esc(gbg)+'"':'';var im=[d.s1,d.s2,d.s3,d.s4,d.s5,d.s6].concat(String(d.urls||'').split('\n')).map(function(x){return String(x).trim()}).filter(Boolean);
  if(d.album)return '<div class="gal"'+gst+' data-sec="'+(+d.sec||8)+'" data-album="'+esc(d.album)+'"></div>';
  return im.length?'<div class="gal"'+gst+' data-sec="'+(+d.sec||8)+'">'+im.map(function(u){return '<img src="'+esc(u)+'" alt="">'}).join('')+'</div>':'<div class="m" style="'+bg+'"><i style="opacity:.5">Přidejte obrázky</i></div>'}
 if(c.k==='contact')return '<div class="m ct" style="'+bg+'">'+[d.l1,d.l2,d.l3,d.l4,d.l5].filter(Boolean).map(function(x,i){return '<div>'+(i===0?'<b>':'')+esc(x)+(i===0?'</b>':'')+'</div>'}).join('')+'</div>';
 if(c.k==='news')return '<div class="m nw" style="'+bg+'" data-nw="'+esc(d.tv)+'|'+(+d.n||4)+'"><h4>'+esc(d.title)+'</h4><div class="nl"><i>Načítám aktuality…</i></div></div>';
 if(c.k==='weather')return '<div class="m wx" style="'+bg+'" data-wx="'+esc(d.lat)+'|'+esc(d.lon)+'"><div class="d">'+esc(d.label)+'</div><div class="ic">…</div><div class="t">--°</div><div class="d w">…</div><div class="d x"></div></div>';
 if(c.k==='quote')return '<div class="m qt" style="'+bg+'"><q>'+esc(d.text)+'</q>'+(d.author?'<small>— '+esc(d.author)+'</small>':'')+'</div>';
 return '<div class="m mq" style="'+bg+'"><div>'+esc(d.text)+'</div></div>';
}
var NC={};
function news(tv,cb){var c=NC[tv];if(c&&Date.now()-c.t<30000)return cb(c.items);
 fetch('/kiosk/api.php?resource=tv_data&op=get&tv='+encodeURIComponent(tv),{cache:'no-store'}).then(function(r){return r.json()}).then(function(j){NC[tv]={t:Date.now(),items:j.news||[]};cb(NC[tv].items)}).catch(function(){cb(c?c.items:null)})}
function wx(e){var p=e.dataset.wx.split('|');
 fetch('https://api.open-meteo.com/v1/forecast?latitude='+p[0]+'&longitude='+p[1]+'&current=temperature_2m,weather_code,relative_humidity_2m,wind_speed_10m&wind_speed_unit=kmh').then(function(r){return r.json()}).then(function(d){var c=d.current,k=c.weather_code,i=k===0?['☀️','Jasno']:k<4?['⛅','Polojasno']:k<50?['🌫','Mlha']:k<70?['🌧','Déšť']:k<80?['❄️','Sníh']:k<90?['🌦','Přeháňky']:['⛈','Bouřky'];
  e.querySelector('.t').textContent=Math.round(c.temperature_2m)+' °C';e.querySelector('.ic').textContent=i[0];e.querySelector('.w').textContent=i[1];e.querySelector('.x').textContent='💧 '+Math.round(c.relative_humidity_2m)+' %   💨 '+Math.round(c.wind_speed_10m)+' km/h'}).catch(function(){})}
var PC=null;function photos(cb){if(PC&&Date.now()-PC.t<60000)return cb(PC.p);fetch('/kiosk/api.php?resource=tv_data&op=get&tv=infocentrum',{cache:'no-store'}).then(function(r){return r.json()}).then(function(j){PC={t:Date.now(),p:j.photos||[]};cb(PC.p)}).catch(function(){cb(PC?PC.p:[])})}
function hydrate(root){
 root=root||D;
 root.querySelectorAll('[data-nw]').forEach(function(e){var p=e.dataset.nw.split('|'),n=+p[1]||4;news(p[0],function(it){var l=e.querySelector('.nl');if(!l)return;
  l.innerHTML=it===null?'<i>Aktuality se nepodařilo načíst.</i>':!it.length?'<i>Žádné aktuality</i>':it.slice(0,n).map(function(a){return '<article><b>'+esc(a.title)+'</b>'+(a.body?'<span>'+esc(String(a.body).slice(0,140))+'</span>':'')+'</article>'}).join('')})});
 root.querySelectorAll('[data-album]').forEach(function(g){photos(function(ph){var al=g.dataset.album,u=ph.filter(function(p){return al==='*'||p.album===al}).map(function(p){return p.url}),sig=u.join('|');if(g.dataset.sig===sig)return;g.dataset.sig=sig;g.innerHTML=u.map(function(x){return '<img src="'+esc(x)+'" alt="">'}).join('')||'<i style="color:#fff;opacity:.5;padding:2cqw;display:block">Fotogalerie je prázdná</i>'})});
 root.querySelectorAll('[data-wx]').forEach(wx);
 root.querySelectorAll('[data-pwx]').forEach(pwx);
}
W.SCR_X={MOD:MOD,html:html,hydrate:hydrate};
setInterval(function(){hydrate(D)},60000);
setInterval(function(){D.querySelectorAll('.gal').forEach(function(g){var im=g.children,n=im.length,s=+g.dataset.sec||8,i=Math.floor(Date.now()/1000/s)%n;for(var k=0;k<n;k++)im[k].style.opacity=k===i?1:0})},500);
function zs(p){return 'left:calc('+p.x+'% + .6cqw);top:calc('+p.y+'% + .6cqw);width:calc('+p.w+'% - 1.2cqw);height:calc('+p.h+'% - 1.2cqw)'}
W.SCR_X.zs=zs;
W.SCR_X.hd=function(){return '<div class="pf-lg"><img src="/logo.jpg" alt=""><span>Střední škola a vyšší odborná škola</span><span><b>Informatiky</b> a <b>financí</b></span><span>Brno</span></div><div class="pf-r"><div class="pf-clk" data-clk="0">--:--</div><i class="pf-sep"></i><div class="pf-wx" data-pwx><small>Brno – Komín</small><b>-- °C</b></div></div>'};
W.SCR_X.ft=function(){return pfi('pin','Čichnova 982/23, 624 00 Brno')+pfi('tel','+420 541 123 222')+pfi('mail','info@cichnovabrno.cz')+'<i class="br"></i>'+pfi('web','www.cichnovabrno.cz')+pfi('info','redakce@cichnovabrno.cz','Školní redakce')};
W.SCR_X.free=function(sd,edit,sel){return Object.keys(sd.cells||{}).map(function(k){var p=(sd.pos||{})[k]||{x:0,y:0,w:100,h:100},h=html(sd.cells[k]);if(h===undefined&&W.SCR_X.base)h=W.SCR_X.base(sd.cells[k]);return '<div class="cell fz'+(edit&&k===sel?' sel':'')+'" data-a="'+k+'" style="'+zs(p)+'">'+(h===undefined?'':h)+(edit?'<b class="rz"></b>':'')+'</div>'}).join('')};
})();
