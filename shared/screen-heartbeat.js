/* Heartbeat obrazovky: dává administraci vědět, že TV stránka běží (stav online / offline).
   Přehrávač (/screens/player.js) to dělá sám; tento skript je pro stránky otevřené přímo, bez přehrávače.
   Použití: <script src="../shared/screen-heartbeat.js" data-screen="infocentrum"></script> */
(function () {
  if (new URLSearchParams(location.search).get("pv")==="1") return;
  try { if (window.top !== window) return; } catch (e) { return; }   // uvnitř přehrávače hlásí stav přehrávač
  var me = document.currentScript, ID = (me && me.getAttribute('data-screen')) || window.SCREEN_ID || '';
  if (!ID) return;
  var API = '/screens/api.php', rev = -1, timer = 0;
  function beat() {
    var ac = window.AbortController ? new AbortController() : null;
    var to = setTimeout(function () { if (ac) ac.abort(); }, 8000);
    fetch(API + '?op=poll&s=' + encodeURIComponent(ID) + '&since=' + rev + '&slide=0&pl=', { cache: 'no-store', signal: ac ? ac.signal : undefined })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) { if (j && typeof j.rev === 'number') rev = j.rev; })
      .catch(function () {})
      .then(function () { clearTimeout(to); });
  }
  function start() { beat(); timer = setInterval(beat, 8000); }   // admin bere obrazovku jako online, když se ozvala před <20 s
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
