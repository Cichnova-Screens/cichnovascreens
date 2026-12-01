// shared/tv-api.js — data pro televizní obrazovky z PHP API (nahrazuje Firebase / Firestore).
// Veřejné volání resource=tv_data (bez přihlášení); obrazovky si data každých pár sekund obnovují.
// Při selhání se zkusí volání zopakovat; poslední úspěšná odpověď se uloží (cached), aby TV po
// restartu bez sítě nezůstala prázdná.
(function () {
  const API = '/kiosk/api.php';
  const getJson = async (url) => {
    if (window.tvFetchJson) return window.tvFetchJson(url, { cache: 'no-store' }, { retries: 2, timeout: 12000 });
    const r = await fetch(url, { cache: 'no-store' });
    if (!r.ok) throw new Error('HTTP ' + r.status);
    return r.json();
  };
  window.TvApi = {
    async fetch(tvId) {
      const d = await getJson(API + '?resource=tv_data&op=get&tv=' + encodeURIComponent(tvId));
      if (d && typeof d === 'object' && d.tv && window.tvSave) window.tvSave('data:' + tvId, d);
      return d;
    },
    cached(tvId) {
      return window.tvLoad ? window.tvLoad('data:' + tvId) : null;
    }
  };
})();
