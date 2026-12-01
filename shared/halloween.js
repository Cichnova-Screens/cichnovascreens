/* shared/halloween.js – dekorace Halloween šablony (netopýři, duchové, pavučiny, dýně, pavouk).
   Vypnutí: ?halloween=off v URL (zapamatuje se), zapnutí zpět: ?halloween=on, nebo smazat <link>/<script> ze stránky.
   Všechno je čisté SVG bez vnějších souborů (funguje i na Raspberry Pi bez emoji fontů). */
(function () {
  'use strict';
  var D = document, H = D.documentElement, KEY = 'hw:off';
  try {
    var m = /[?&]halloween=(on|off)\b/.exec(location.search);
    if (m) { if (m[1] === 'off') localStorage.setItem(KEY, '1'); else localStorage.removeItem(KEY); }
    if (localStorage.getItem(KEY)) return;
  } catch (e) {}

  H.classList.add('halloween');
  var path = location.pathname;
  if (/\/kiosk\/(index\.php)?$/.test(path) || /\/kiosk\/?$/.test(path)) H.classList.add('hw-kiosk');
  else if (/\/kiosk\//.test(path)) H.classList.add('hw-mode');

  var WEB = '<svg viewBox="0 0 200 200" fill="none" stroke="#e5e7eb" stroke-width="1.3" stroke-linecap="round">' +
    '<path d="M0 0 L200 0 M0 0 L200 40 M0 0 L200 90 M0 0 L170 170 M0 0 L90 200 M0 0 L40 200 M0 0 L0 200"/>' +
    '<path d="M38 0 Q34 30 0 38 M78 0 Q70 62 0 78 M122 0 Q108 100 0 122 M168 0 Q146 146 0 168"/>' +
    '<path d="M36 6 Q42 36 6 36 M74 14 Q82 70 14 74 M116 28 Q126 112 28 116" stroke-opacity=".55"/></svg>';

  var PUMPKIN = '<svg viewBox="0 0 120 110"><path d="M60 22c-4-10 0-17 8-20" stroke="#4d7c0f" stroke-width="7" stroke-linecap="round" fill="none"/>' +
    '<ellipse cx="60" cy="66" rx="52" ry="42" fill="#f97316"/><ellipse cx="34" cy="66" rx="24" ry="40" fill="#fb923c"/>' +
    '<ellipse cx="86" cy="66" rx="24" ry="40" fill="#ea580c"/><ellipse cx="60" cy="66" rx="20" ry="42" fill="#f97316"/>' +
    '<path d="M30 56l14 12-18 2zM90 56l-14 12 18 2z" fill="#2a0f00"/><path d="M60 68l-8 12h16z" fill="#2a0f00"/>' +
    '<path d="M32 84q28 22 56 0l-7-4-7 7-7-7-7 7-7-7-7 7-7-7z" fill="#2a0f00"/>' +
    '<path d="M30 56l14 12-18 2zM90 56l-14 12 18 2z M60 68l-8 12h16z M32 84q28 22 56 0l-7-4-7 7-7-7-7 7-7-7-7 7-7-7z" fill="#ffd166" opacity=".85"/></svg>';

  var GHOST = '<svg viewBox="0 0 100 120"><path d="M50 4C26 4 12 22 12 46v62l12-10 13 12 13-12 13 12 13-12 12 10V46C88 22 74 4 50 4z" fill="#f5f3ff"/>' +
    '<ellipse cx="37" cy="45" rx="7" ry="10" fill="#1b0a33"/><ellipse cx="63" cy="45" rx="7" ry="10" fill="#1b0a33"/>' +
    '<ellipse cx="50" cy="72" rx="8" ry="10" fill="#1b0a33"/></svg>';

  var BAT = '<svg viewBox="0 0 120 60"><g class="wing"><path d="M60 30C48 8 24 2 2 12c8 4 12 10 14 18 6-4 12-4 18 2 4-6 12-8 18-2z"/>' +
    '<path d="M60 30C72 8 96 2 118 12c-8 4-12 10-14 18-6-4-12-4-18 2-4-6-12-8-18-2z"/></g>' +
    '<ellipse cx="60" cy="34" rx="8" ry="14"/><path d="M54 22l-3-12 8 8h2l8-8-3 12z"/>' +
    '<circle cx="57" cy="30" r="1.6" fill="#ff7a18"/><circle cx="63" cy="30" r="1.6" fill="#ff7a18"/></svg>';

  var SPIDER = '<svg viewBox="0 0 40 80" class="hw-spider"><line class="thread" x1="20" y1="0" x2="20" y2="48"/>' +
    '<g fill="#0b0316" stroke="#0b0316" stroke-width="2.2" stroke-linecap="round">' +
    '<path d="M20 56 L6 46 L2 56 M20 56 L5 56 L3 68 M20 60 L7 66 L6 76 M20 56 L34 46 L38 56 M20 56 L35 56 L37 68 M20 60 L33 66 L34 76" fill="none"/>' +
    '<ellipse cx="20" cy="58" rx="9" ry="11" stroke="none"/><circle cx="20" cy="48" r="6" stroke="none"/></g>' +
    '<circle cx="18" cy="47" r="1.4" fill="#ff7a18"/><circle cx="22" cy="47" r="1.4" fill="#ff7a18"/></svg>';

  function el(cls, html, style) {
    var d = D.createElement('div');
    d.className = cls; d.innerHTML = html;
    if (style) d.style.cssText = style;
    return d;
  }

  function build() {
    if (D.getElementById('hw-layer') || !D.body) return;
    var L = D.createElement('div'); L.id = 'hw-layer'; L.setAttribute('aria-hidden', 'true');
    ['tl', 'tr', 'bl', 'br'].forEach(function (p) { L.appendChild(el('hw-web ' + p, WEB)); });
    L.appendChild(el('hw-pumpkin p1', PUMPKIN));
    L.appendChild(el('hw-pumpkin p2', PUMPKIN));
    L.appendChild(el('hw-ghost', GHOST, 'top:42vh;right:2.5vw;'));
    L.appendChild(el('hw-ghost', GHOST, 'top:54vh;left:3vw;width:min(6.5vh,64px);opacity:.6;animation-delay:-3.5s;'));
    var sp = el('hw-spider-wrap', SPIDER, 'left:77vw;'); L.appendChild(sp);
    // netopýři – různá výška, rychlost a zpoždění (průlet přes celou obrazovku)
    [[8, 26, 0], [20, 34, 9], [5, 41, 17], [33, 30, 24], [12, 38, 31]].forEach(function (b) {
      var d = el('', BAT);
      var s = d.firstChild; s.setAttribute('class', 'hw-bat');
      s.style.top = b[0] + 'vh'; s.style.animationDuration = b[1] + 's'; s.style.animationDelay = b[2] + 's';
      s.style.animationIterationCount = 'infinite';
      L.appendChild(s);
    });
    D.body.appendChild(L);
  }

  if (D.body) build(); else D.addEventListener('DOMContentLoaded', build);
})();
