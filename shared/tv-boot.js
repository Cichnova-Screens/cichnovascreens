/* shared/tv-boot.js – odolnost TV obrazovek (vrátnice, infocentrum, domov mládeže) na Raspberry Pi.
   - hlídá, že se načetly styly a písma (jinak je načte znovu, nakonec stránku bezpečně obnoví)
   - obrázky, které se nenačtou, zkouší znovu (s odstupem a s novým URL), po neúspěchu ukáže náhradní obrázek
   - fetch s timeoutem a opakováním, poslední data si pamatuje v localStorage
   - noční obnovení stránky + obnovení, když dlouho nepřišla čerstvá data
   - registruje service worker (../sw.js), aby šly styly/skripty/obrázky z cache i při výpadku sítě
   Pro slabý hardware lze přidat ?lite do URL (vypne rozostření a animace pozadí). */
(function () {
  'use strict';
  var W = window, D = document, LS = null;
  try { LS = W.localStorage; } catch (e) {}

  if (/[?&]lite\b/.test(location.search)) D.documentElement.classList.add('lite');

  /* ---------- zoom 125 % (jako Ctrl + v prohlížeči); ?zoom=1.5 změní, ?zoom=1 vypne ----------
     Stránka se zvětší přes transform (funguje stejně v Edge/Chrome/Firefox) – obsah zabere celou obrazovku
     a h-screen / 100vh se přepočítá na výšku zvětšeného obalu, nic se neořízne. */
  (function () {
    var m = /[?&]zoom=([\d.]+)/.exec(location.search), z = m ? parseFloat(m[1]) : 1.25;
    if (!(z > 1 && z <= 3)) return;
    var st = D.createElement('style');
    st.textContent =
      'html{overflow:hidden!important;background:#000!important;height:100%!important}' +
      'body{position:relative!important;width:calc(100vw / ' + z + ')!important;height:calc(100vh / ' + z + ')!important;' +
      'min-height:0!important;overflow:hidden!important;margin:0!important;transform:scale(' + z + ')!important;transform-origin:0 0!important}' +
      'body .h-screen{height:100%!important}body .min-h-screen{min-height:100%!important}' +
      'html,body{overscroll-behavior:none;-webkit-touch-callout:none}';
    (D.head || D.documentElement).appendChild(st);
  })();

  var sleep = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };

  /* ---------- úložiště posledních dat ---------- */
  W.tvSave = function (k, v) { try { LS && LS.setItem('tv:' + k, JSON.stringify(v)); } catch (e) {} };
  W.tvLoad = function (k) { try { return LS ? JSON.parse(LS.getItem('tv:' + k)) : null; } catch (e) { return null; } };

  /* ---------- fetch s timeoutem a opakováním ---------- */
  W.tvFetchJson = async function (url, opt, cfg) {
    cfg = cfg || {};
    var retries = cfg.retries == null ? 2 : cfg.retries, timeout = cfg.timeout || 12000, last;
    for (var i = 0; i <= retries; i++) {
      var ac = ('AbortController' in W) ? new AbortController() : null;
      var t = ac ? setTimeout(function () { ac.abort(); }, timeout) : null;
      try {
        var o = Object.assign({}, opt || {});
        if (ac) o.signal = ac.signal;
        var r = await fetch(url, o);
        if (!r.ok) throw new Error('HTTP ' + r.status);
        var data = await r.json();
        if (t) clearTimeout(t);
        return data;
      } catch (e) {
        if (t) clearTimeout(t);
        last = e;
        if (i < retries) await sleep(1000 * Math.pow(2, i));
      }
    }
    throw last;
  };

  /* jedno naplánované opakování na klíč (aby se nehromadily) */
  var timers = {};
  W.tvRetryLater = function (key, fn, ms) {
    clearTimeout(timers[key]);
    timers[key] = setTimeout(fn, ms || 30000);
  };

  /* ---------- zdraví stránky ---------- */
  var lastOk = Date.now();
  W.tvHealth = { ok: function () { lastOk = Date.now(); } };

  function canReach() {
    return fetch(location.pathname + '?_ping=' + Date.now(), { method: 'HEAD', cache: 'no-store' })
      .then(function (r) { return r.ok; }).catch(function () { return false; });
  }
  /* obnoví stránku jen když je server dosažitelný – jinak by TV skončila na chybové stránce prohlížeče */
  function safeReload() {
    canReach().then(function (ok) { if (ok) location.reload(); });
  }
  W.tvSafeReload = safeReload;

  /* ---------- styly a písma ---------- */
  function cssLinks() { return [].slice.call(D.querySelectorAll('link[data-tv-css]')); }

  function cssOk() {
    if (!D.body) return true;
    var a = D.createElement('div'); a.className = 'hidden';
    var b = D.createElement('i'); b.className = 'fas fa-star';
    a.style.visibility = b.style.visibility = 'hidden'; /* bez position, to by změnilo display ikony na block */
    D.body.appendChild(a); D.body.appendChild(b);
    var ok = getComputedStyle(a).display === 'none' && getComputedStyle(b).display === 'inline-block';
    D.body.removeChild(a); D.body.removeChild(b);
    return ok;
  }

  /* načte všechny styly znovu pod novým URL; staré zahodí až po úspěšném načtení nových */
  function reloadCss() {
    cssLinks().forEach(function (l) {
      var u = l.getAttribute('href').replace(/([?&])_r=\d+&?/, '$1').replace(/[?&]$/, '');
      var c = l.cloneNode();
      c.setAttribute('href', u + (u.indexOf('?') < 0 ? '?' : '&') + '_r=' + Date.now());
      c.onload = function () { if (l.parentNode) l.parentNode.removeChild(l); };
      c.onerror = null; c.removeAttribute('onerror');
      l.parentNode.insertBefore(c, l.nextSibling);
    });
  }

  var cssTries = 0;
  function cssWatch() {
    if (cssOk()) { cssTries = 0; return; }
    cssTries++;
    if (cssTries <= 4) { reloadCss(); setTimeout(cssWatch, 4000 * cssTries); }
    else { safeReload(); setTimeout(cssWatch, 60000); }
  }

  if (D.fonts && D.fonts.addEventListener) {
    D.fonts.addEventListener('loadingerror', function () { setTimeout(reloadCss, 3000); });
  }

  /* ---------- obrázky ---------- */
  var PLACEHOLDER = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="600" viewBox="0 0 600 600">' +
    '<rect width="600" height="600" fill="#1e293b"/><g fill="none" stroke="#64748b" stroke-width="12" stroke-linecap="round">' +
    '<rect x="190" y="210" width="220" height="170" rx="18"/><circle cx="260" cy="270" r="18"/><path d="M200 360l60-55 45 40 35-30 70 60"/></g>' +
    '<text x="300" y="450" text-anchor="middle" font-family="sans-serif" font-size="28" fill="#94a3b8">Obrázek se nepodařilo načíst</text></svg>');
  var MAX_TRIES = 4;

  function isData(s) { return !s || s.indexOf('data:') === 0 || s.indexOf('blob:') === 0; }
  function bust(u) { return u + (u.indexOf('?') < 0 ? '?' : '&') + '_r=' + Date.now(); }

  function retryImg(img) {
    var cur = img.getAttribute('src');
    if (isData(cur)) return;
    if (!img.dataset.tvSrc || img.dataset.tvDone) img.dataset.tvSrc = cur.replace(/([?&])_r=\d+$/, '');
    var n = +img.dataset.tvTry || 0;
    if (n >= MAX_TRIES) { giveUp(img); return; }
    img.dataset.tvTry = n + 1;
    setTimeout(function () {
      if (!img.isConnected) return;
      img.src = bust(img.dataset.tvSrc);
    }, Math.min(1500 * Math.pow(2, n), 15000));
  }

  function giveUp(img) {
    img.dataset.tvFailed = '1';
    if (img.dataset.fallback === 'hide') img.style.display = 'none';
    else img.src = PLACEHOLDER;
  }

  D.addEventListener('error', function (e) {
    var t = e.target;
    if (t && t.tagName === 'IMG') retryImg(t);
  }, true);
  D.addEventListener('load', function (e) {
    var t = e.target;
    if (t && t.tagName === 'IMG' && !isData(t.getAttribute('src'))) {
      t.dataset.tvTry = 0;
      delete t.dataset.tvFailed;
    }
  }, true);

  /* uklízeč: znovu zkusí obrázky, které se nenačetly (i ty, co vzdaly), a ty co skončily bez chyby, ale prázdné */
  function sweepImages() {
    [].forEach.call(D.images, function (img) {
      var s = img.getAttribute('src');
      if (img.dataset.tvFailed && img.dataset.tvSrc) {
        img.dataset.tvTry = 0; delete img.dataset.tvFailed;
        if (img.dataset.fallback === 'hide') img.style.display = '';
        img.src = bust(img.dataset.tvSrc);
      } else if (!isData(s) && img.complete && img.naturalWidth === 0 && !(+img.dataset.tvTry)) {
        retryImg(img);
      }
    });
  }

  /* ---------- hlídač ---------- */
  function watchdog() {
    var now = new Date(), key = now.getFullYear() + '-' + (now.getMonth() + 1) + '-' + now.getDate();
    if (now.getHours() === 3 && LS && LS.getItem('tv:reloaded') !== key) {
      try { LS.setItem('tv:reloaded', key); } catch (e) {}
      safeReload(); return;
    }
    if (Date.now() - lastOk > 20 * 60000) { lastOk = Date.now() - 10 * 60000; safeReload(); }
  }

  /* po návratu sítě rychle obnovit vše */
  W.addEventListener('online', function () {
    setTimeout(function () {
      cssWatch(); sweepImages();
      ['syncTv', 'fetchWeather', 'loadCalendar'].forEach(function (f) { try { typeof W[f] === 'function' && W[f](); } catch (e) {} });
    }, 1500);
  });

  D.addEventListener('DOMContentLoaded', function () {
    setTimeout(cssWatch, 2500);
    setTimeout(cssWatch, 20000);
    setInterval(sweepImages, 120000);
    setInterval(watchdog, 60000);
  });

  /* ---------- service worker ---------- */
  if ('serviceWorker' in navigator) {
    W.addEventListener('load', function () {
      navigator.serviceWorker.register('../sw.js').catch(function () {});
    });
  }
})();
