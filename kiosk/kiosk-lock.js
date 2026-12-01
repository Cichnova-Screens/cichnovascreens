/* ============================================================
   KIOSK LOCK – zamknutí kiosku uvnitř naší aplikace
   - fyzická / systémová / bluetooth klávesnice, diktování, IME a automatické
     vyplňování NIKDY nezapíšou do textových polí; píše se jen přes naši
     integrovanou klávesnici (vkeyboard.js, její události jsou „untrusted“)
   - zablokované zkratky (F5, F11, F12, Ctrl/Alt/Meta kombinace, Alt+←, Backspace mimo pole…)
   - tlačítko / gesto „Zpět“ nikam nevede (history trap)
   - kontextové menu, tažení, výběr textu, zoom (štípnutí, Ctrl+kolečko, dvojklepnutí)
   - best-effort: celá obrazovka + Keyboard Lock API (Esc a F11 nevypnou kiosek)
   - platí i pro same-origin iframy (rodič je při načtení iframe obalí, viz index.php)
   - atribut data-framed-only na <script>: zapne se jen když je stránka v rámu
   POZOR: webová stránka nikdy nezablokuje klávesnici uvnitř CIZÍHO (cross-origin)
   iframe ani zkratky operačního systému (Ctrl+Alt+Del, Win…). To řeší jen
   nastavení kiosk-prohlížeče / OS – viz ZABEZPECENI-KIOSKU.md.
   ============================================================ */
(function(){
  'use strict';
  var me = document.currentScript;
  if (me && me.hasAttribute('data-framed-only') && window.parent === window) return;
  if (window.__kioskLock) return;
  window.__kioskLock = true;

  function apply(win){
    var doc; try{ doc = win.document; }catch(e){ return; }
    if (!doc || doc.__kl) return; doc.__kl = true;

    function isField(el){
      if (!el || el.nodeType !== 1) return false;
      var t = el.tagName;
      return t === 'INPUT' || t === 'TEXTAREA' || t === 'SELECT' || el.isContentEditable;
    }
    function isTextField(el){
      if (!el || el.nodeType !== 1) return false;
      if (el.tagName === 'TEXTAREA') return true;
      if (el.tagName !== 'INPUT') return false;
      return /^(text|search|password|email|tel|url|number|)$/i.test(el.getAttribute('type') || '');
    }
    function kill(e){ e.preventDefault(); e.stopImmediatePropagation(); }

    /* ---------- fyzická klávesnice: všechny „trusted“ klávesy jsou pryč ---------- */
    ['keydown','keypress','keyup'].forEach(function(t){
      doc.addEventListener(t, function(e){
        if (!e.isTrusted) return;                 // naše virtuální klávesnice dispatchuje untrusted události
        kill(e);
      }, true);
    });
    /* vstup mimo klávesnici: IME, diktování, autofill, vložení, přetažení textu */
    ['beforeinput','compositionstart','compositionupdate','paste','cut','copy','drop','dragover'].forEach(function(t){
      doc.addEventListener(t, function(e){ if (e.isTrusted) kill(e); }, true);
    });
    /* pojistka: trusted 'input', který se přes to přece jen dostal (autofill) – vrátíme poslední hodnotu */
    doc.addEventListener('input', function(e){
      var el = e.target; if (!isTextField(el)) return;
      if (!e.isTrusted){ el.__klv = el.value; return; }
      el.value = el.__klv || ''; kill(e);
    }, true);
    doc.addEventListener('focusin', function(e){
      var el = e.target;
      if (!isTextField(el)) return;
      if (el.__klv === undefined && 'value' in el) el.__klv = el.value;
      try{ el.setAttribute('autocomplete', 'off'); el.setAttribute('autocorrect', 'off'); el.setAttribute('spellcheck', 'false'); }catch(_){}
    }, true);

    /* ---------- menu, výběr, tažení, zoom ---------- */
    /* viewport: zoom a škálování zamčené (user-scalable=no, maximum-scale=1) */
    try{
      var vp = doc.querySelector('meta[name=viewport]');
      if (!vp){ vp = doc.createElement('meta'); vp.name = 'viewport'; (doc.head || doc.documentElement).appendChild(vp); }
      vp.setAttribute('content', 'width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover');
    }catch(_){}
    /* žádná nová okna / karty / cizí weby: odkazy mimo naši doménu a target=_blank jsou mrtvé */
    try{ win.open = function(){ return null; }; }catch(_){}
    doc.addEventListener('click', function(e){
      var a = e.target && e.target.closest ? e.target.closest('a[href],area[href]') : null; if (!a) return;
      var h = a.getAttribute('href') || '', tg = (a.getAttribute('target') || '').toLowerCase();
      var ext = false;
      try{ var u = new URL(a.href, win.location.href); ext = (u.origin !== win.location.origin) || /^(javascript|file|ftp|mailto|tel|intent|ms-)/i.test(u.protocol); }catch(_){ ext = true; }
      if (ext || (tg && tg !== '_self' && tg !== '_parent' && tg !== '_top')){ e.preventDefault(); e.stopImmediatePropagation(); }
    }, true);
    doc.addEventListener('auxclick', function(e){ e.preventDefault(); }, true);   // prostřední tlačítko = nová karta
    doc.addEventListener('mousedown', function(e){ if (e.button === 3 || e.button === 4){ e.preventDefault(); e.stopImmediatePropagation(); } }, true); // boční tlačítka myši = Zpět / Vpřed
    doc.addEventListener('submit', function(e){ var f = e.target; try{ var u = new URL(f.action || win.location.href, win.location.href); if (u.origin !== win.location.origin){ e.preventDefault(); e.stopImmediatePropagation(); } }catch(_){} }, true);
    doc.addEventListener('contextmenu', function(e){ e.preventDefault(); }, true);
    doc.addEventListener('dragstart', function(e){ e.preventDefault(); }, true);
    doc.addEventListener('selectstart', function(e){ if (!isField(e.target)) e.preventDefault(); }, true);
    doc.addEventListener('gesturestart', function(e){ e.preventDefault(); }, true);
    doc.addEventListener('gesturechange', function(e){ e.preventDefault(); }, true);
    doc.addEventListener('wheel', function(e){ if (e.ctrlKey) e.preventDefault(); }, {capture:true, passive:false});
    doc.addEventListener('touchmove', function(e){ if (e.touches && e.touches.length > 1) e.preventDefault(); }, {capture:true, passive:false});
    var lastTap = 0;
    doc.addEventListener('touchend', function(e){ var n = Date.now(); if (n - lastTap < 300 && !isField(e.target) && !(e.target.closest && e.target.closest('button,#svc,#mt'))) e.preventDefault(); lastTap = n; }, {capture:true, passive:false});
    try{
      var st = doc.createElement('style');
      st.textContent = 'html,body{-webkit-touch-callout:none;-webkit-user-select:none;user-select:none;overscroll-behavior:none;touch-action:pan-x pan-y;-ms-touch-action:pan-x pan-y;-ms-content-zooming:none;}' +
                       'input,textarea{-webkit-user-select:text;user-select:text;}';
      (doc.head || doc.documentElement).appendChild(st);
    }catch(_){}
  }

  apply(window);

  /* ---------- „Zpět“ nikam nevede (jen v nejvyšším okně) ---------- */
  if (window.parent === window){
    try{
      /* pár zásobních záznamů v historii: gesto Zpět / Alt+← / boční tlačítko myši vždy skončí tady, ne na jiné stránce */
      var here = location.href.split('#')[0];
      history.replaceState({kl:0}, '', here);
      for (var i = 1; i <= 5; i++) history.pushState({kl:i}, '', here);
      var trap = function(){ try{ history.pushState({kl:9}, '', here); }catch(_){} };
      window.addEventListener('popstate', function(){ trap(); trap(); });
      window.addEventListener('hashchange', function(){ try{ history.replaceState({kl:9}, '', here); }catch(_){} });
      window.addEventListener('pageshow', function(e){ if (e.persisted) trap(); });
    }catch(_){}

    /* ---------- zoom: kdyby se přiblížení přece jen dostalo (pinch, vizuální viewport) → ihned zpět ---------- */
    function antiZoom(){
      try{
        var vv = window.visualViewport;
        if (vv && vv.scale && Math.abs(vv.scale - 1) > 0.01){
          var vp = document.querySelector('meta[name=viewport]');
          if (vp){ var c = vp.getAttribute('content'); vp.setAttribute('content', c + ', maximum-scale=1.0001'); setTimeout(function(){ vp.setAttribute('content', c); }, 60); }
          window.scrollTo(0, 0);
        }
      }catch(_){}
    }
    if (window.visualViewport){ window.visualViewport.addEventListener('resize', antiZoom); window.visualViewport.addEventListener('scroll', antiZoom); }

    /* ---------- celá obrazovka + zamknutí kláves (best-effort, vyžaduje gesto uživatele) ---------- */
    function goFull(){
      try{
        var d = document.documentElement;
        if (!document.fullscreenElement && d.requestFullscreen){
          var p = d.requestFullscreen({navigationUI:'hide'}); if (p && p.catch) p.catch(function(){});
        }
        if (navigator.keyboard && navigator.keyboard.lock){ var q = navigator.keyboard.lock(); if (q && q.catch) q.catch(function(){}); }
      }catch(_){}
    }
    ['pointerdown','touchend','click'].forEach(function(t){ document.addEventListener(t, goFull, {capture:true, passive:true}); });
    document.addEventListener('fullscreenchange', function(){ if (!document.fullscreenElement) setTimeout(goFull, 50); });
  }

  /* ---------- same-origin iframy: zámek se přidá i dovnitř (po každém načtení) ---------- */
  window.__kioskLockFrame = function(f){
    function go(){ try{ if (f.contentWindow && f.contentWindow.location.href !== 'about:blank') apply(f.contentWindow); }catch(e){ /* cross-origin: nelze */ } }
    f.addEventListener('load', go); go();
  };
})();
