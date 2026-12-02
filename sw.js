
const C='cichnova-v43',SHELL=['hovorove-hodiny.html','shared/qrcode.js','app.html','app-pc.html','manifest-pc.webmanifest','logo.jpg','icon-192.png','icon-180.png','icon-512.png','manifest.webmanifest','shared/vendor/inter.css','shared/vendor/inter-latin.woff2','shared/vendor/inter-latin-ext.woff2','shared/vendor/fa/css/fontawesome.min.css','shared/vendor/fa/css/solid.min.css','shared/vendor/fa/webfonts/fa-solid-900.woff2','shared/flappy.js?v=6',
/* TV obrazovky (vrátnice, infocentrum, domov mládeže) – styly a skripty z cache i při výpadku sítě */
'shared/tv-tailwind.css?v=20261013','shared/tv-boot.js','shared/tv-api.js','screens/player.js','screens/mods.js','screens/player.html','tv-infocentrum/','tv-vratnice/','tv-domovmladeze/','prezentace/dod-tv.html','shared/dod-tv.js','shared/central-guard.js','vratnice/','infocentrum/','domovmladeze/','vratnice/udrzba.html','infocentrum/udrzba.html','domovmladeze/udrzba.html'];
const MAX_IMG=150;
/* ořízne nejstarší obrázky z cache (fotky z galerie se časem mění), shell nechává být */
const trim=async c=>{const keep=new Set(SHELL.map(u=>new URL(u,self.registration.scope).href));const k=(await c.keys()).filter(r=>/\.(jpe?g|png|webp|gif|svg)(\?|$)/i.test(r.url)&&!keep.has(r.url));if(k.length>MAX_IMG)await Promise.all(k.slice(0,k.length-MAX_IMG).map(r=>c.delete(r)))};
self.addEventListener('install',e=>{e.waitUntil(caches.open(C).then(c=>Promise.allSettled(SHELL.map(u=>c.add(u)))).then(()=>self.skipWaiting()))});
self.addEventListener('activate',e=>{e.waitUntil(caches.keys().then(k=>Promise.all(k.filter(x=>x.startsWith('cichnova-')&&x!==C).map(x=>caches.delete(x)))).then(()=>self.clients.claim()))});
self.addEventListener('fetch',e=>{const r=e.request;if(r.method!=='GET'||/\/(?:feedback|zadost-o-zverejneni)\.html$/.test(new URL(r.url).pathname)||/\/shared\/submissions\.(?:js|css)$/.test(new URL(r.url).pathname)||/\/admin\//.test(new URL(r.url).pathname)||/\.php(?:\?|$)/i.test(r.url)||new URL(r.url).origin!==location.origin||/\/(push|rozvrh)\.php/.test(r.url))return;
e.respondWith(fetch(r).then(x=>{if(x.ok&&!/\b(?:no-store|private)\b/i.test(x.headers.get('Cache-Control')||'')){const y=x.clone();caches.open(C).then(c=>c.put(r,y).then(()=>trim(c)))}return x}).catch(()=>caches.match(r).then(m=>m||caches.match(r,{ignoreSearch:true})).then(m=>m||(r.mode==='navigate'&&/\/app(-pc)?\.html$/.test(new URL(r.url).pathname)?caches.match(/app-pc/.test(r.url)?'app-pc.html':'app.html'):Response.error()))))});

/* Upozornění na hodiny: server pošle prázdný push, text si vyzvedneme a zobrazíme */
const sha=async t=>[...new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(t)))].map(b=>b.toString(16).padStart(2,'0')).join('');
self.addEventListener('push',e=>{e.waitUntil((async()=>{
  let m=null;
  try{if(e.data){const j=e.data.json();if(j&&j.title)m=j}}catch(_){}
  if(!m){try{const sub=await self.registration.pushManager.getSubscription();
    if(sub){const r=await fetch('push.php?action=msg&id='+await sha(sub.endpoint),{cache:'no-store'});const d=await r.json();if(d&&d.ok)m=d}}catch(_){}}
  if(!m)m={title:'Čichnova Brno',body:'Otevři aplikaci a zkontroluj rozvrh.',tag:'les-x'};
  await self.registration.showNotification(m.title,{body:m.body,icon:'icon-192.png',badge:'icon-192.png',tag:m.tag||'les',data:{url:'app.html'}});
})())});
self.addEventListener('notificationclick',e=>{e.notification.close();const u=(e.notification.data&&e.notification.data.url)||'app.html';
  e.waitUntil(clients.matchAll({type:'window',includeUncontrolled:true}).then(l=>{for(const c of l){if('focus' in c)return c.focus()}return clients.openWindow(u)}))});
