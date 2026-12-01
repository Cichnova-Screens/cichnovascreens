<?php
/**
 * maintenance.php — jednoduchá stránka "kiosek je mimo provoz".
 * Načítá ji index.php, když je v nastavení maintenance = 1.
 * Odblokování: tlačítko zámku -> PIN -> api.php?resource=kiosk&op=maintenance_off
 */
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<script src="kiosk-lock.js"></script>
<title>Kiosek je mimo provoz</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{--orange:#ED6B06;--blue:#00A0DD;}
*{box-sizing:border-box;}
html,body{height:100%;margin:0;}
body{font-family:'Inter',sans-serif;color:#e2e8f0;display:flex;align-items:center;justify-content:center;text-align:center;padding:24px;overflow:hidden;
  background:radial-gradient(ellipse at 20% 30%,rgba(237,107,6,.22) 0%,transparent 50%),radial-gradient(ellipse at 80% 70%,rgba(0,160,221,.22) 0%,transparent 50%),linear-gradient(135deg,#0a0a2a 0%,#1a1a3a 100%);}
.wrap{max-width:560px;}
#lock-btn{width:96px;height:96px;border-radius:50%;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.07);color:var(--orange);font-size:40px;cursor:pointer;margin:0 auto 28px;display:flex;align-items:center;justify-content:center;font-family:inherit;}
#lock-btn:active{transform:scale(.94);background:rgba(255,255,255,.16);}
h1{margin:0 0 12px;font-size:32px;font-weight:900;color:#fff;}
p{margin:0;font-size:17px;line-height:1.5;color:#94a3b8;}
#pin-modal{position:fixed;inset:0;z-index:200;display:none;align-items:center;justify-content:center;background:rgba(5,5,20,.8);backdrop-filter:blur(6px);padding:20px;}
#pin-modal.open{display:flex;}
.pin-box{width:100%;max-width:340px;border-radius:22px;padding:26px 24px 18px;background:#12123a;border:1px solid rgba(255,255,255,.12);box-shadow:0 20px 60px rgba(0,0,0,.5);text-align:center;}
.pin-title{font-weight:800;font-size:18px;color:#fff;}
.pin-title i{color:var(--orange);margin-right:8px;}
.pin-sub{color:#94a3b8;font-size:13px;margin:6px 0 16px;}
.pin-dots{display:flex;justify-content:center;gap:12px;height:16px;margin-bottom:10px;}
.pin-dots span{width:14px;height:14px;border-radius:50%;border:2px solid rgba(255,255,255,.35);}
.pin-dots span.on{background:var(--orange);border-color:var(--orange);}
.pin-err{min-height:18px;color:#f87171;font-size:12.5px;font-weight:700;margin-bottom:8px;}
.pin-pad{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;}
.pin-key{height:54px;border-radius:14px;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.06);color:#fff;font-size:20px;font-weight:800;font-family:inherit;cursor:pointer;}
.pin-key:active{transform:scale(.94);background:rgba(255,255,255,.16);}
.pin-key.ok{background:linear-gradient(135deg,var(--orange),#ff8c3d);border-color:transparent;}
.pin-cancel{margin-top:12px;background:none;border:none;color:#94a3b8;font-weight:700;font-size:13px;cursor:pointer;font-family:inherit;padding:8px 14px;}
</style>
</head>
<body>
<div class="wrap">
  <button type="button" id="lock-btn" aria-label="Odemknout kiosek"><i class="fas fa-lock"></i></button>
  <h1>Kiosek je dočasně mimo provoz</h1>
  <p>Kiosek byl zablokován administrátorem. Omlouváme se za způsobené nepříjemnosti.</p>
</div>

<div id="pin-modal">
  <div class="pin-box">
    <div class="pin-title"><i class="fas fa-lock-open"></i>Odemknout kiosek</div>
    <div class="pin-sub">Zadejte administrátorský PIN a potvrďte tlačítkem ✓</div>
    <div class="pin-dots" id="pin-dots"></div>
    <div class="pin-err" id="pin-err"></div>
    <div class="pin-pad" id="pin-pad"></div>
    <button type="button" class="pin-cancel" id="pin-cancel">Zrušit</button>
  </div>
</div>

<script>
const pinModal = document.getElementById('pin-modal');
const pinDots = document.getElementById('pin-dots');
const pinErr = document.getElementById('pin-err');
const pinPad = document.getElementById('pin-pad');
let pinBuf = '', pinBusy = false;

pinPad.innerHTML = ['1','2','3','4','5','6','7','8','9','back','0','ok'].map(k=>{
  if(k === 'back') return '<button type="button" class="pin-key" data-k="back"><i class="fas fa-delete-left"></i></button>';
  if(k === 'ok') return '<button type="button" class="pin-key ok" data-k="ok"><i class="fas fa-check"></i></button>';
  return '<button type="button" class="pin-key" data-k="' + k + '">' + k + '</button>';
}).join('');

function pinRender(){
  const n = Math.max(4, pinBuf.length);
  let h = '';
  for(let i = 0; i < n; i++) h += '<span' + (i < pinBuf.length ? ' class="on"' : '') + '></span>';
  pinDots.innerHTML = h;
}
function pinPress(k){
  if(pinBusy) return;
  pinErr.textContent = '';
  if(k === 'back') pinBuf = pinBuf.slice(0, -1);
  else if(k === 'ok'){ pinSubmit(); return; }
  else if(pinBuf.length < 8) pinBuf += k;
  pinRender();
}
function openPin(){ pinBuf = ''; pinErr.textContent = ''; pinRender(); pinModal.classList.add('open'); }
function closePin(){ pinModal.classList.remove('open'); pinBuf = ''; }
async function pinSubmit(){
  if(pinBusy) return;
  if(pinBuf.length < 4){ pinErr.textContent = 'PIN má alespoň 4 číslice.'; return; }
  pinBusy = true;
  try{
    const res = await fetch('api.php?resource=kiosk&op=maintenance_off', {
      method:'POST', credentials:'same-origin',
      headers:{'Content-Type':'application/json'}, body: JSON.stringify({pin: pinBuf})
    });
    let data = null;
    try{ data = await res.json(); }catch(e){}
    if(!res.ok || !data || data.ok === false) throw new Error((data && data.error) || ('HTTP ' + res.status));
    location.reload();
  }catch(err){
    pinBuf = ''; pinRender();
    pinErr.textContent = err.message || 'Chyba spojení.';
  }finally{
    pinBusy = false;
  }
}
pinPad.addEventListener('click', e=>{ const b = e.target.closest('[data-k]'); if(b) pinPress(b.dataset.k); });
document.getElementById('lock-btn').addEventListener('click', openPin);
document.getElementById('pin-cancel').addEventListener('click', closePin);
pinModal.addEventListener('click', e=>{ if(e.target === pinModal) closePin(); });
document.addEventListener('keydown', e=>{
  if(!pinModal.classList.contains('open')) return;
  if(/^[0-9]$/.test(e.key)){ pinPress(e.key); e.preventDefault(); }
  else if(e.key === 'Backspace'){ pinPress('back'); e.preventDefault(); }
  else if(e.key === 'Enter'){ pinPress('ok'); e.preventDefault(); }
  else if(e.key === 'Escape'){ closePin(); e.preventDefault(); }
});

/* Když administrátor údržbu vypne jinde, kiosek se sám vrátí (kontrola každých 60 s). */
setInterval(async ()=>{
  if(pinModal.classList.contains('open')) return;
  try{
    const r = await fetch('api.php?resource=kiosk&op=maintenance_status', {cache:'no-store'});
    const d = await r.json();
    if(d && d.maintenance === false) location.reload();
  }catch(e){}
}, 60000);
</script>
</body>
</html>
