import fs from 'node:fs';import vm from 'node:vm';import assert from 'node:assert/strict';
const js=['screens/player.js','screens/mods.js','admin/assets/js/app.js','admin/assets/js/editor.js','admin/assets/js/content-management.js','admin/assets/js/audit-history.js','admin/assets/js/hitparada-admin.js','admin/assets/js/skoleni.js','shared/dod-content.js','shared/dod-tv.js','sw.js','migration/pilot/pilot.js'];
for(const p of js)new vm.Script(fs.readFileSync(p,'utf8'),{filename:p});
for(const p of ['infocentrum/index.html','vratnice/index.html','domovmladeze/index.html','tv-infocentrum/index.html','tv-vratnice/index.html','tv-domovmladeze/index.html','kiosk/rezim-den-otevrenych-dveri.html']){const txt=fs.readFileSync(p,'utf8');for(const m of txt.matchAll(/<script>([\s\S]*?)<\/script>/g))new vm.Script(m[1],{filename:p});}
for(const id of ['infocentrum','vratnice','domovmladeze','acko','extratouch','inavi'])assert.ok(fs.existsSync('screens/'+id+'/index.html'));
const src=fs.readFileSync('tv-infocentrum/index.html','utf8');const fn=src.match(/function applyNightMode\(\) \{[\s\S]*?\n        \}/)[0];
function night(iso,settings={},mode='standard'){let active=false;const ActualDate=Date;class Clock extends ActualDate{constructor(...a){super(...(a.length?a:[iso]))}};const ctx=vm.createContext({Date:Clock,state:{mode,settings},document:{getElementById:()=>({classList:{add(){active=true},remove(){active=false}}})}});vm.runInContext(fn+'\napplyNightMode()',ctx);return active}
assert.equal(night('2026-12-01T22:00:00+01:00'),true);
assert.equal(night('2026-12-01T12:00:00+01:00'),false);
assert.equal(night('2026-12-05T12:00:00+01:00'),true);
assert.equal(night('2026-12-05T12:00:00+01:00',{weekendMode:'off'}),false);
assert.equal(night('2026-12-01T22:00:00+01:00',{},'dod'),false);
assert.equal(night('2026-12-01T12:00:00+01:00',{nightStart:10,nightEnd:14}),true);
console.log('Syntax, screen routes and six night-mode scenarios passed.');