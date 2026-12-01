/* ==========================================================================
   Čichnova Screens – chování aplikace
   Bez závislostí. Vše je chráněné kontrolou existence prvků, takže jeden
   soubor obslouží všechny stránky.
   ========================================================================== */
(function () {
  "use strict";

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var HTML = document.documentElement;

  /* ------------------------------------------------------------------------
     Motiv (světlý / tmavý)
     ------------------------------------------------------------------------ */
  var THEME_KEY = "cs-admin-theme";

  function applyTheme(mode) {
    var dark = mode === "dark" || (mode === "auto" && window.matchMedia("(prefers-color-scheme: dark)").matches);
    HTML.classList.toggle("dark", dark);
    var meta = $('meta[name="theme-color"]');
    if (meta) meta.setAttribute("content", dark ? "#0b0f19" : "#ed6b06");
    $$("[data-theme-toggle]").forEach(function (btn) {
      btn.setAttribute("aria-pressed", dark ? "true" : "false");
      btn.title = dark ? "Přepnout na světlý režim" : "Přepnout na tmavý režim";
    });
  }

  function storedTheme() {
    try {
      var q = new URLSearchParams(location.search).get("theme");
      if (q === "light" || q === "dark") return q;
      return localStorage.getItem(THEME_KEY) || "auto";
    } catch (e) { return "auto"; }
  }

  applyTheme(storedTheme());

  document.addEventListener("click", function (ev) {
    var btn = ev.target.closest("[data-theme-toggle]");
    if (!btn) return;
    var next = HTML.classList.contains("dark") ? "light" : "dark";
    try { localStorage.setItem(THEME_KEY, next); } catch (e) {}
    applyTheme(next);
  });

  if (window.matchMedia) {
    var mq = window.matchMedia("(prefers-color-scheme: dark)");
    var onScheme = function () { if (storedTheme() === "auto") applyTheme("auto"); };
    if (mq.addEventListener) mq.addEventListener("change", onScheme);
    else if (mq.addListener) mq.addListener(onScheme);
  }

  /* ------------------------------------------------------------------------
     Postranní lišta
     ------------------------------------------------------------------------ */
  var sidebar = $("#sidebar");
  var overlay = $("#overlay");
  var COLLAPSE_KEY = "cs-admin-sidebar";

  function isDesktop() { return window.matchMedia("(min-width: 1280px)").matches; }

  function openSidebar(open) {
    if (!sidebar) return;
    sidebar.classList.toggle("is-open", open);
    if (overlay) overlay.classList.toggle("is-open", open);
    document.body.style.overflow = open && !isDesktop() ? "hidden" : "";
    $$("[data-sidebar-toggle]").forEach(function (b) {
      b.setAttribute("aria-expanded", open ? "true" : "false");
    });
  }

  function collapseSidebar(collapsed) {
    if (!sidebar) return;
    if (!isDesktop()) collapsed = false;   /* na mobilu je menu vysouvací panel, sbalení tam nedává smysl */
    sidebar.classList.toggle("is-collapsed", collapsed);
    try { localStorage.setItem(COLLAPSE_KEY, collapsed ? "1" : "0"); } catch (e) {}
    $$("[data-sidebar-collapse]").forEach(function (b) {
      b.setAttribute("aria-expanded", collapsed ? "false" : "true");
    });
  }

  if (sidebar) {
    try { localStorage.removeItem(COLLAPSE_KEY); } catch (e) {}
    sidebar.classList.remove("is-collapsed");
    var scroll=sidebar.querySelector(".sidebar-scroll");
    if(scroll&&!scroll.querySelector("#nav-obsah")){
      var group=document.createElement("nav");group.className="nav-group";group.setAttribute("aria-labelledby","nav-obsah");
      var title=document.createElement("h2");title.className="nav-title";title.id="nav-obsah";title.textContent="Obsah a provoz";group.append(title);
      var nav=document.createElement("ul");nav.className="nav-list";group.append(nav);
      var items=[["televize.html","Televize","M3 4h18v13H3z M8 21h8 M12 17v4"],["aktuality.html","Aktuality","M4 3h16v18H4z M8 7h8 M8 11h8 M8 15h5"],["fotogalerie.html","Fotogalerie","M3 4h18v16H3z M3 17l6-6 4 4 3-3 5 5 M15 8h.01"],["dod.html","Den otevřených dveří","M4 21V3h13v18 M17 12h3 M8 12h.01"],["hitparada-admin.html","HitParáda","M9 18V5l12-2v13 M9 18a3 2 0 1 1-3-2h3 M21 16a3 2 0 1 1-3-2h3"],["historie.html","Historie změn","M3 12a9 9 0 1 0 3-7 M3 4v5h5 M12 7v5l3 2"],["skoleni.html","Manuál a školení","M3 4h8v16H3z M13 4h8v16h-8z"]];
      items.forEach(function(x){var li=document.createElement("li"),a=document.createElement("a");a.className="nav-item";a.href=x[0];a.dataset.nav=x[0].replace(".html","");if(location.pathname.split("/").pop()===x[0]){a.classList.add("is-active");a.setAttribute("aria-current","page")}a.innerHTML='<svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="'+x[2]+'"/></svg>';var sp=document.createElement("span");sp.textContent=x[1];a.append(sp);li.append(a);nav.append(li)});
      var next=scroll.querySelector('[aria-labelledby="nav-sprava"]');scroll.insertBefore(group,next||null);
    }
    if(scroll&&!scroll.querySelector("#nav-podani")){var podani=document.createElement("div");podani.innerHTML="<nav class=\"nav-group\" aria-labelledby=\"nav-podani\"><h2 class=\"nav-title\" id=\"nav-podani\">Podání a komunikace</h2><ul class=\"nav-list\"><li><a class=\"nav-item\" data-nav=\"feedback\" href=\"/admin/feedback.html\"><svg class=\"nav-icon\" viewBox=\"0 0 24 24\" aria-hidden=\"true\"><path d=\"M4 4h16v13H9l-5 4z M8 8h8 M8 12h5\"/></svg><span>Feedback</span></a></li><li><a class=\"nav-item\" data-nav=\"zadosti\" href=\"/admin/zadosti.html\"><svg class=\"nav-icon\" viewBox=\"0 0 24 24\" aria-hidden=\"true\"><path d=\"M4 3h12l4 4v14H4z M8 11h8 M8 15h6\"/></svg><span>Žádosti</span></a></li></ul></nav>\n";var g=podani.firstElementChild;var target=scroll.querySelector('[aria-labelledby="nav-sprava"]');scroll.insertBefore(g,target||null);g.querySelectorAll("a").forEach(function(a){if(a.pathname===location.pathname){a.classList.add("is-active");a.setAttribute("aria-current","page")}});}
    /* popisky u ikon ve sbaleném menu */
    $$(".nav-item").forEach(function (a) {
      var sp = a.querySelector("span");
      if (sp && !a.getAttribute("title")) a.setAttribute("title", sp.textContent.trim());
    });
  }

  document.addEventListener("click", function (ev) {
    var t = ev.target.closest("[data-sidebar-toggle]");
    if (t) { openSidebar(!sidebar.classList.contains("is-open")); return; }
    var c = ev.target.closest("[data-sidebar-collapse]");
    if (c) { collapseSidebar(!sidebar.classList.contains("is-collapsed")); return; }
  });

  if (overlay) overlay.addEventListener("click", function () { openSidebar(false); });

  window.addEventListener("resize", function () {
    if (isDesktop()) {
      sidebar.classList.remove("is-open");
      if (overlay) overlay.classList.remove("is-open");
      document.body.style.overflow = "";
    }
  });

  /* ------------------------------------------------------------------------
     Rozbalovací menu
     ------------------------------------------------------------------------ */
  function closeDropdowns(except) {
    $$(".dropdown-panel.is-open").forEach(function (p) {
      if (p !== except) {
        p.classList.remove("is-open");
        var btn = p.parentElement && p.parentElement.querySelector("[data-dropdown]");
        if (btn) btn.setAttribute("aria-expanded", "false");
      }
    });
  }

  document.addEventListener("click", function (ev) {
    var trigger = ev.target.closest("[data-dropdown]");
    if (trigger) {
      var panel = trigger.parentElement.querySelector(".dropdown-panel");
      if (!panel) return;
      var open = panel.classList.contains("is-open");
      closeDropdowns(panel);
      panel.classList.toggle("is-open", !open);
      trigger.setAttribute("aria-expanded", String(!open));
      return;
    }
    if (!ev.target.closest(".dropdown-panel")) closeDropdowns(null);
  });

  document.addEventListener("keydown", function (ev) {
    if (ev.key === "Escape") {
      closeDropdowns(null);
      openSidebar(false);
    }
    // Ctrl/Cmd + K = hledání
    if ((ev.metaKey || ev.ctrlKey) && ev.key.toLowerCase() === "k") {
      var q = $("#global-search");
      if (q) { ev.preventDefault(); q.focus(); }
    }
  });

  /* ------------------------------------------------------------------------
     Oznámení (toasty)
     ------------------------------------------------------------------------ */
  var toastStack = $("#toasts");
  function toast(text, kind, ms) {
    if (!toastStack) return;
    var icons = {
      ok: '<path d="M20 6L9 17l-5-5"/>',
      err: '<circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/>',
      warn: '<path d="M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
      info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'
    };
    var el = document.createElement("div");
    el.className = "toast is-" + (kind || "info");
    el.setAttribute("role", "status");
    el.innerHTML = '<svg viewBox="0 0 24 24">' + (icons[kind] || icons.info) + "</svg><span></span>";
    el.lastElementChild.textContent = text;
    toastStack.appendChild(el);
    setTimeout(function () {
      el.style.transition = "opacity .25s, transform .25s";
      el.style.opacity = "0";
      el.style.transform = "translateY(6px)";
      setTimeout(function () { el.remove(); }, 260);
    }, ms || 3200);
  }
  window.csToast = toast;

  /* ------------------------------------------------------------------------
     Formátování
     ------------------------------------------------------------------------ */
  function fmtDuration(sec) {
    sec = Math.max(0, Math.round(sec || 0));
    var m = Math.floor(sec / 60), s = sec % 60;
    if (m >= 60) {
      var h = Math.floor(m / 60);
      m = m % 60;
      return h + " h " + m + " min";
    }
    return m + ":" + String(s).padStart(2, "0");
  }

  function fmtAgo(sec) {
    if (sec == null) return "nepřipojeno";
    if (sec < 10) return "právě teď";
    if (sec < 60) return "před " + Math.round(sec) + " s";
    if (sec < 3600) return "před " + Math.round(sec / 60) + " min";
    if (sec < 86400) return "před " + Math.round(sec / 3600) + " h";
    return "před " + Math.round(sec / 86400) + " dny";
  }

  function fmtSize(bytes) {
    if (!bytes) return "–";
    if (bytes < 1024) return bytes + " B";
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1).replace(".", ",") + " kB";
    return (bytes / 1024 / 1024).toFixed(1).replace(".", ",") + " MB";
  }

  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  /* ------------------------------------------------------------------------
     Ikony (inline SVG, stejný slovník jako TailAdmin)
     ------------------------------------------------------------------------ */
  var ICONS = {
    screen: '<rect x="2.5" y="3.5" width="19" height="13" rx="2"/><path d="M8 21h8M12 16.5V21"/>',
    layers: '<path d="M12 2.8l9 4.7-9 4.7-9-4.7 9-4.7z"/><path d="M3 12.4l9 4.7 9-4.7"/><path d="M3 17l9 4.7 9-4.7"/>',
    image: '<rect x="2.5" y="3.5" width="19" height="17" rx="2.5"/><circle cx="8.5" cy="9" r="1.8"/><path d="M21 15.5l-4.4-4.4a2 2 0 00-2.8 0L4 20"/>',
    users: '<circle cx="9" cy="8" r="3.6"/><path d="M2.5 20.5a6.5 6.5 0 0113 0"/><path d="M17 5.2a3.6 3.6 0 010 5.6M18.5 14.6a6.5 6.5 0 013 5.9"/>',
    alert: '<path d="M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
    play: '<path d="M6.5 4.2l13 7.8-13 7.8V4.2z"/>',
    refresh: '<path d="M20.5 12a8.5 8.5 0 01-14.7 5.9L3 15"/><path d="M3.5 12A8.5 8.5 0 0118.2 6.1L21 9"/><path d="M21 3.5V9h-5.5M3 20.5V15h5.5"/>',
    link: '<path d="M10 13.5a4 4 0 006 .5l2.5-2.5a4.2 4.2 0 00-6-6L11 7"/><path d="M14 10.5a4 4 0 00-6-.5L5.5 12.5a4.2 4.2 0 006 6L13 17"/>',
    trash: '<path d="M4 7h16M9 7V5a2 2 0 012-2h2a2 2 0 012 2v2M6 7l1 13h10l1-13"/>',
    external: '<path d="M14 4h6v6"/><path d="M20 4l-8.5 8.5"/><path d="M18 14v5a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h5"/>',
    edit: '<path d="M4 20h4l10.5-10.5a2.1 2.1 0 00-3-3L5 17v3z"/><path d="M13.5 6.5l3 3"/>',
    more: '<circle cx="12" cy="5" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="12" cy="19" r="1.4"/>',
    download: '<path d="M12 3v12"/><path d="M7.5 10.5L12 15l4.5-4.5"/><path d="M4 20h16"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="M16.5 16.5L21 21"/>',
    sun: '<circle cx="12" cy="12" r="4.2"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M18.7 5.3l-1.4 1.4M6.7 17.3l-1.4 1.4"/>',
    moon: '<path d="M20 14.5A8.5 8.5 0 019.5 4a8.5 8.5 0 1010.5 10.5z"/>',
    bell: '<path d="M18 8.5a6 6 0 10-12 0c0 5.5-2 7-2 7h16s-2-1.5-2-7z"/><path d="M13.7 20a2 2 0 01-3.4 0"/>',
    check: '<path d="M20 6L9 17l-5-5"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3 2"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    filter: '<path d="M3.5 5h17l-6.5 8v6l-4 2v-8L3.5 5z"/>',
    document: '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z"/><path d="M14 3v5h5"/>',
    shield: '<path d="M12 3l8 3v5.5c0 5-3.4 8.4-8 9.5-4.6-1.1-8-4.5-8-9.5V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
    scale: '<path d="M12 3v18M7 21h10"/><path d="M4 7h16"/><path d="M7 7l-3.5 7h7L7 7z"/><path d="M17 7l-3.5 7h7L17 7z"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
    settings: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.9l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.9-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1-1.5 1.7 1.7 0 00-1.9.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.9 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1 1.7 1.7 0 00-.3-1.9l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.9.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.9-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.9V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/>'
  };

  function svg(name, cls) {
    var d = ICONS[name] || ICONS.info;
    return '<svg class="' + (cls || "") + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + "</svg>";
  }

  /* ------------------------------------------------------------------------
     Datová vrstva: živá data z API, jinak demo
     ------------------------------------------------------------------------ */
  var API = "/screens/api.php";
  var HEADERS = { "X-Requested-With": "screens" };
  var AUTH_API = "/kiosk/api.php?resource=auth";
  var USERS_API = "/kiosk/api.php?resource=users&op=list";
  var LOGIN_PAGE = "prihlaseni.html";
  var state = null;
  var status = {};
  var rev = -1;
  var demoMode = false;
  var authFailed = false;
  var polling = false;
  var refreshing = false;
  var lastSync = 0;
  var listeners = [];
  var pollTimer = null;

  function onData(fn) { listeners.push(fn); if (state) fn(getModel()); }

  function getModel() {
    var s = state || (window.CS_DEMO ? window.CS_DEMO.state : { lists: [], media: [], scr: [], em: {} });
    var now = Date.now() / 1000;
    var loopsById = {};
    (s.lists || []).forEach(function (l) { loopsById[l.id] = l; });

    var screens = (s.scr || []).map(function (sc) {
      var st = status[sc.id] || {};
      var seenAgo = st.seen != null ? now - st.seen : null;
      var online = st.online != null ? st.online : (seenAgo != null && seenAgo < 20);
      return {
        id: sc.id,
        name: sc.name || sc.id,
        type: sc.type || "tv",
        orientation: sc.ori || "land",
        loopId: sc.pl,
        loopName: (loopsById[sc.pl] && loopsById[sc.pl].name) || "nepřiřazeno",
        url: sc.url || "",
        live: online,
        maintenance: !!st.maint,
        seenAgo: seenAgo,
        slide: st.slide,
        touch: sc.nt !== false
      };
    });

    var onlineCount = screens.filter(function (x) { return x.live; }).length;

    var loops = (s.lists || []).map(function (l) {
      var slides = l.slides || [];
      var active = slides.filter(function (sl) { return !sl.off; });
      var total = active.reduce(function (a, sl) { return a + (Number(sl.dur) || 0); }, 0);
      return {
        id: l.id,
        name: l.name,
        published: l.pub !== false,
        orientation: l.ori || "land",
        panel: l.panel || "",
        slides: slides.length,
        hiddenSlides: slides.length - active.length,
        duration: total,
        scheduled: slides.some(function (sl) { return sl.sch; }),
        screens: screens.filter(function (x) { return x.loopId === l.id; }).map(function (x) { return x.name; })
      };
    });

    var media = (s.media || []).map(function (m) {
      return {
        id: m.id,
        name: m.name || "soubor",
        size: m.size || 0,
        src: m.src || "",
        type: m.type || ((/\.(mp4|webm|mov)$/i.test(m.name || "")) ? "video" : /\.pdf$/i.test(m.name || "") ? "doc" : "image"),
        loopId: m.pl || null
      };
    });

    return {
      screens: screens,
      loops: loops,
      media: media,
      emergency: !!(s.em && s.em.on),
      emergencyText: (s.em && (s.em.title || s.em.msg)) || "",
      online: onlineCount,
      total: screens.length,
      demo: demoMode,
      now: now
    };
  }

  var lastModel = null;

  function emit() {
    var m = getModel();
    lastModel = m;
    listeners.forEach(function (fn) { try { fn(m); } catch (e) { console.error(e); } });
    renderCommon(m);
  }

  /* hledání a filtry – reagují na psaní i výběr */
  function wireFilters() {
    var bind = function (ids, fn) {
      ids.forEach(function (id) {
        var el = document.getElementById(id);
        if (!el) return;
        ["input", "change"].forEach(function (ev) {
          el.addEventListener(ev, function () { if (lastModel) fn(lastModel); });
        });
      });
    };
    bind(["screen-search", "screen-filter"], renderScreens);
    bind(["loop-search", "loop-filter"], renderLoops);
    bind(["media-search", "media-filter"], renderMedia);
  }

  function setState(nextState, nextRev) {
    state = nextState;
    rev = nextRev == null ? rev : nextRev;
    emit();
  }

  function fetchState() {
    return fetch(API + "?op=state", { headers: HEADERS, credentials: "include", cache: "no-store" })
      .then(function (r) {
        if (r.status === 401) { authFailed = true; throw new Error("unauthorized"); }
        if (!r.ok) throw new Error("http " + r.status);
        return r.json();
      })
      .then(function (j) {
        if (!j || !j.state) throw new Error("empty");
        demoMode = false;
        setState(j.state, j.rev);
        startPolling();
        poll();
      })
      .catch(function () {
        if (authFailed) { redirectToLogin(); return; }
        demoMode = true;
        var demo = window.CS_DEMO ? window.CS_DEMO.state : { lists: [], media: [], scr: [], em: {} };
        var demoStatus = demo.status || {};
        var now = Date.now() / 1000;
        status = {};
        Object.keys(demoStatus).forEach(function (id) {
          var st = demoStatus[id] || {};
          status[id] = st.screen === "online"
            ? { online: true, seen: now - 6, maint: !!st.maint }
            : { online: false, seen: null, maint: !!st.maint };
        });
        setState(demo, 0);
      });
  }

  /* Lehký dotaz op=lite: online/offline + režim údržby pro všechny obrazovky.
     Je menší a rychlejší než plný stav, takže se stavy načtou hned. */
  function poll() {
    if (demoMode || authFailed || !state) return;
    if (polling) return;
    polling = true;
    fetch(API + "?op=lite", { headers: HEADERS, credentials: "include", cache: "no-store" })
      .then(function (r) {
        if (r.status === 401) { authFailed = true; redirectToLogin(); return null; }
        return r.ok ? r.json() : null;
      })
      .then(function (j) {
        if (!j) return;
        var now = Date.now() / 1000;
        var next = {};
        (j.screens || []).forEach(function (s) {
          next[s.id] = { online: !!s.online, maint: !!s.maint, seen: s.online ? now - 2 : null };
        });
        status = next;
        lastSync = now;
        if (j.rev != null && j.rev !== rev) { rev = j.rev; refreshState(); }
        emit();
      })
      .catch(function () { /* offline – zůstane poslední stav */ })
      .then(function () { polling = false; });
  }

  function startPolling() {
    if (pollTimer) clearInterval(pollTimer);
    pollTimer = setInterval(poll, 3000);
  }

  function refreshState() {
    if (refreshing) return;
    refreshing = true;
    fetch(API + "?op=state", { headers: HEADERS, credentials: "include", cache: "no-store" })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) { if (j && j.state) { state = j.state; rev = j.rev == null ? rev : j.rev; emit(); } })
      .catch(function () {})
      .then(function () { refreshing = false; });
  }

  /* Zápis přes op=lite_set – přepnutí smyčky, obnovení obrazovky, údržba, nouzový režim. */
  function liteSet(body) {
    return fetch(API + "?op=lite_set", {
      method: "POST",
      credentials: "include",
      headers: { ...HEADERS, "Content-Type": "application/json" },
      body: JSON.stringify(body)
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (d) {
        if (!r.ok) throw new Error(d.error || ("HTTP " + r.status));
        return d;
      });
    });
  }

  /* Uložení celého stavu (změny médií). */
  function saveFull() {
    if (!state) return Promise.reject(new Error("Stav ještě není načtený."));
    return fetch(API + "?op=save", {
      method: "POST",
      credentials: "include",
      headers: Object.assign({ "Content-Type": "application/json" }, HEADERS),
      body: JSON.stringify({ base: rev, state: state })
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, j: j }; });
    }).then(function (res) {
      if (res.ok) { rev = res.j.rev; return res; }
      if (res.status === 409 && res.j.state) { state = res.j.state; rev = res.j.rev; return res; }
      throw new Error(res.j.error || ("HTTP " + res.status));
    });
  }

  function uploadMedia(file) {
    var fd = new FormData();
    fd.append("file", file);
    return fetch(API + "?op=upload", {
      method: "POST",
      credentials: "include",
      headers: HEADERS,
      body: fd
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
    }).then(function (res) {
      if (!res.ok) throw new Error(res.j.error || "Nahrání selhalo");
      state.media.unshift({
        id: Math.random().toString(36).slice(2, 10),
        name: file.name,
        size: file.size,
        src: res.j.url,
        type: res.j.type,
        pl: null
      });
      return saveFull();
    });
  }

  function deleteMedia(id) {
    state.media = state.media.filter(function (m) { return m.id !== id; });
    return saveFull();
  }

  function initMediaPage() {
    var btn = $("#media-upload-btn");
    var inp = $("#media-upload-input");
    if (btn && inp) {
      btn.addEventListener("click", function () { inp.click(); });
      inp.addEventListener("change", function () {
        var files = Array.prototype.slice.call(inp.files || []);
        if (!files.length) { inp.value = ""; return; }
        btn.disabled = true;
        var chain = Promise.resolve();
        var ok = 0;
        files.forEach(function (f) {
          chain = chain.then(function () {
            return uploadMedia(f).then(function () { ok++; });
          });
        });
        chain.then(function () {
          toast("Nahráno: " + ok + " souborů.", "ok");
          emit();
        }).catch(function (e) {
          toast((e && e.message) || "Nahrání selhalo.", "err", 4500);
        }).then(function () {
          btn.disabled = false;
          inp.value = "";
        });
      });
    }
  }

  function screenAction(label, body, okText) {
    liteSet(body).then(function () {
      toast(okText, "ok");
      setTimeout(poll, 400);
    }).catch(function (err) {
      toast(label + ": " + (err.message || "nepovedlo se"), "err", 4500);
    });
  }

  function currentPage() {
    var file = (location.pathname.split("/").pop() || "").toLowerCase();
    return /^[a-z0-9-]+\.html$/.test(file) && file !== LOGIN_PAGE ? file : "index.html";
  }

  function redirectToLogin() {
    if (authFailed && /prihlaseni\.html$/.test(location.pathname)) return;
    authFailed = true;
    location.replace(LOGIN_PAGE + "?next=" + encodeURIComponent(currentPage()));
  }

  /* ------------------------------------------------------------------------
     Grafy (čisté SVG)
     ------------------------------------------------------------------------ */
  function drawBars(el, items, opts) {
    opts = opts || {};
    if (!el) return;
    var w = 100, pad = 0;
    var max = Math.max.apply(null, items.map(function (i) { return i.value; }).concat([1]));
    el.innerHTML = items.map(function (it) {
      var pct = Math.max(3, Math.round((it.value / max) * 100));
      return (
        '<div class="hbar">' +
          '<div class="hbar-top"><span>' + esc(it.label) + '</span><b>' + esc(it.text) + '</b></div>' +
          '<div class="hbar-track"><div class="hbar-fill' + (it.muted ? " is-muted" : "") + '" style="width:' + pct + '%"></div></div>' +
        '</div>'
      );
    }).join("");
  }

  function drawDonut(el, segments, centerLabel, centerSub) {
    if (!el) return;
    var total = segments.reduce(function (a, s) { return a + s.value; }, 0);
    if (!total) {
      el.innerHTML = '<div class="empty" style="padding:0"><span>Žádná data</span></div>';
      return;
    }
    var r = 54, c = 2 * Math.PI * r, offset = 0;
    var rings = segments.map(function (s) {
      var len = (s.value / total) * c;
      var seg = '<circle class="donut-seg" cx="70" cy="70" r="' + r + '" fill="none" stroke="' + s.color +
        '" stroke-width="16" stroke-dasharray="' + len + " " + (c - len) + '" stroke-dashoffset="' + (-offset) +
        '" stroke-linecap="butt"></circle>';
      offset += len;
      return seg;
    }).join("");
    el.innerHTML =
      '<div class="donut-wrap">' +
        '<svg viewBox="0 0 140 140" class="donut" role="img" aria-label="' + esc(centerLabel) + '">' +
          '<circle cx="70" cy="70" r="' + r + '" fill="none" stroke="var(--surface-3)" stroke-width="16"></circle>' +
          rings +
          '<text x="70" y="66" text-anchor="middle" class="donut-value">' + esc(centerLabel) + "</text>" +
          '<text x="70" y="86" text-anchor="middle" class="donut-sub">' + esc(centerSub || "") + "</text>" +
        "</svg>" +
        '<ul class="donut-legend">' +
          segments.map(function (s) {
            return '<li><i style="background:' + s.color + '"></i><span>' + esc(s.label) + "</span><b>" + s.value + "</b></li>";
          }).join("") +
        "</ul>" +
      "</div>";
  }

  function drawSparkline(el, values, color) {
    if (!el || !values || values.length < 2) return;
    var w = 120, h = 34, min = Math.min.apply(null, values), max = Math.max.apply(null, values);
    var span = max - min || 1;
    var pts = values.map(function (v, i) {
      return [(i / (values.length - 1)) * w, h - ((v - min) / span) * (h - 6) - 3];
    });
    var d = pts.map(function (p, i) { return (i ? "L" : "M") + p[0].toFixed(1) + " " + p[1].toFixed(1); }).join(" ");
    var area = d + " L" + w + " " + h + " L0 " + h + " Z";
    el.innerHTML =
      '<svg viewBox="0 0 ' + w + " " + h + '" preserveAspectRatio="none" aria-hidden="true">' +
      '<path d="' + area + '" fill="' + (color || "var(--brand-500)") + '" opacity=".12"></path>' +
      '<path d="' + d + '" fill="none" stroke="' + (color || "var(--brand-500)") + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>' +
      "</svg>";
  }

  /* ------------------------------------------------------------------------
     Sdílené vykreslení (štítky v hlavičce, počty v menu)
     ------------------------------------------------------------------------ */
  function renderCommon(m) {
    $$("[data-bind]").forEach(function (el) {
      var key = el.getAttribute("data-bind");
      var val;
      switch (key) {
        case "online": val = m.online + " / " + m.total; break;
        case "online-pill": val = m.online === m.total && m.total ? "vše online" : m.online + " online"; break;
        case "screens": val = m.total; break;
        case "loops": val = m.loops.length; break;
        case "media": val = m.media.length; break;
        case "emergency": val = m.emergency ? "zapnut" : "vypnut"; break;
        case "mode": val = m.demo ? "demo" : "live"; break;
        default: val = "";
      }
      el.textContent = val;
    });

    $$("[data-bind-class]").forEach(function (el) {
      var spec = el.getAttribute("data-bind-class").split(":");
      var key = spec[0], cls = spec[1];
      var on = false;
      if (key === "emergency") on = m.emergency;
      if (key === "demo") on = m.demo;
      if (key === "offline") on = m.total > 0 && m.online < m.total;
      el.classList.toggle(cls, on);
    });

    var alertBox = $("#offline-alert");
    if (alertBox) {
      var offline = m.screens.filter(function (s) { return !s.live; });
      alertBox.hidden = offline.length === 0;
      var list = $("#offline-list");
      if (list) list.textContent = offline.map(function (s) { return s.name + " (" + fmtAgo(s.seenAgo) + ")"; }).join(", ");
    }

    var demoBadge = $("#demo-badge");
    if (demoBadge) demoBadge.hidden = !m.demo;
  }

  /* ------------------------------------------------------------------------
     Miniatury obsahu – rychlý náhled bez iframe
     ------------------------------------------------------------------------ */
  var MINI_LAYOUT = {
    single: { cells: ["a"], cols: 1 },
    "2-row": { cells: ["a", "b"], cols: 1 },
    "2x2-grid": { cells: ["a", "b", "c", "d"], cols: 2 },
    "header-content": { cells: ["a", "b"], cols: 1 },
    "content-footer": { cells: ["a", "b"], cols: 1 },
    "2top-2stack": { cells: ["a", "b", "c", "d"], cols: 2 },
    "banner-2col": { cells: ["a", "b", "c"], cols: 2 },
    "2col-banner": { cells: ["a", "b", "c"], cols: 2 }
  };
  var BLOCK_MARK = {
    text: "T", image: "▣", video: "▶", embed: "↗", clock: "◷", timeline: "☰",
    count: "⏳", html: "</>", logos: "▤", gallery: "▦", contact: "☎",
    dtime: "◷", news: "▥", weather: "☁", quote: "❞", marquee: "↔", empty: ""
  };

  function miniPreview(loop, orientation) {
    if (!loop) return '<div class="mini-empty">Bez smyčky</div>';
    var slides = loop.slides || [];
    if (!slides.length) return '<div class="mini-empty">Prázdná smyčka</div>';
    var s = slides[0];
    var lay = MINI_LAYOUT[s.layout] || { cells: Object.keys(s.cells || {}), cols: 1 };
    var cells = s.cells || {};
    var keys = (s.layout === "free" ? Object.keys(cells) : lay.cells).filter(function (k) { return cells[k]; });
    if (!keys.length) return '<div class="mini-empty">Prázdný slide</div>';
    var cols = s.layout === "free" ? 2 : lay.cols;
    return '<div class="mini' + (orientation === "port" ? " is-port" : "") + '" style="grid-template-columns:repeat(' + cols + ',1fr)">' +
      keys.map(function (k) {
        var c = cells[k] || {};
        var d = c.d || {};
        return '<div class="mini-cell" style="background:' + esc(d.bg || "#26262c") + '"><b>' +
          esc(BLOCK_MARK[c.k] != null ? BLOCK_MARK[c.k] : "") + "</b></div>";
      }).join("") + "</div>";
  }

  function loopOf(loopId) {
    var found = null;
    (state && state.lists ? state.lists : []).forEach(function (l) { if (l.id === loopId) found = l; });
    return found;
  }
  /* ------------------------------------------------------------------------
     Stránka: Přehled
     ------------------------------------------------------------------------ */
  function renderDashboard(m) {
    var body = $("#dashboard");
    if (!body) return;

    var onlineEl = $("#kpi-online");
    if (onlineEl) onlineEl.innerHTML = m.online + '<small> / ' + m.total + "</small>";

    var loopsEl = $("#kpi-loops");
    if (loopsEl) loopsEl.textContent = m.loops.length;

    var mediaEl = $("#kpi-media");
    if (mediaEl) mediaEl.textContent = m.media.length;

    var emEl = $("#kpi-emergency");
    if (emEl) emEl.textContent = m.emergency ? "Zapnuto" : "Vypnuto";

    var emCard = $("#emergency-card");
    if (emCard) emCard.hidden = !m.emergency;
    var emText = $("#emergency-text");
    if (emText && m.emergencyText) emText.textContent = m.emergencyText;

    drawDonut(
      $("#screen-donut"),
      [
        { label: "Online", value: m.online, color: "#12b76a" },
        { label: "Offline", value: Math.max(0, m.total - m.online), color: "#f04438" }
      ],
      m.online + "/" + (m.total || 0),
      "obrazovek online"
    );

    var totalOnline = m.online || 1;
    var bars = m.loops.slice(0, 6).map(function (l) {
      return { label: l.name, value: l.duration, text: fmtDuration(l.duration) };
    });
    drawBars($("#loop-bars"), bars);

    var rows = $("#screens-table");
    if (rows) {
      if (!m.screens.length) {
        rows.innerHTML = '<tr><td colspan="5" class="is-empty">Zatím žádné obrazovky.</td></tr>';
      } else {
        rows.innerHTML = m.screens.slice(0, 8).map(function (s) {
          return (
            "<tr>" +
              '<td><div class="cell-media"><span class="thumb">' + svg("screen") + "</span>" +
                '<div><div class="cell-strong">' + esc(s.name) + "</div>" +
                '<div class="cell-muted">' + (s.type === "kiosk" ? "Kiosk" : "Televize") + " · " +
                (s.orientation === "port" ? "na výšku" : "na šířku") + "</div></div></div></td>" +
              "<td>" + statusBadge(s) + "</td>" +
              '<td class="cell-muted">' + esc(s.loopName) + "</td>" +
              '<td class="cell-muted cell-num">' + fmtAgo(s.seenAgo) + "</td>" +
              '<td><div class="cell-actions">' +
                '<button class="btn is-sm" type="button" data-screen-reload="' + esc(s.id) + '" title="Obnovit obrazovku">' + svg("refresh") + "</button>" +
                '<a class="btn is-sm" href="' + esc(screenUrl(s)) + '" target="_blank" rel="noopener">' + svg("external") + "Otevřít</a>" +
              "</div></td>" +
            "</tr>"
          );
        }).join("");
      }
    }

    var events = $("#activity");
    if (events) {
      var items = [];
      m.loops.slice(0, 5).forEach(function (l) {
        items.push({
          icon: l.published ? "check" : "clock",
          tone: l.published ? "is-ok" : "is-warn",
          title: l.name,
          text: l.published ? "Smyčka publikována" : "Smyčka skryta",
          meta: l.slides + " slidů · " + fmtDuration(l.duration)
        });
      });
      m.media.slice(0, 3).forEach(function (x) {
        items.push({ icon: "image", tone: "", title: x.name, text: "Nový soubor v knihovně", meta: fmtSize(x.size) });
      });
      events.innerHTML = items.slice(0, 6).map(function (it) {
        return '<li class="notif"><span class="notif-icon ' + it.tone + '">' + svg(it.icon) + "</span>" +
          '<div class="notif-text"><b>' + esc(it.title) + "</b><span>" + esc(it.text) + "</span><time>" + esc(it.meta) + "</time></div></li>";
      }).join("") || '<li class="empty">Žádná aktivita.</li>';
    }
  }

  function statusBadge(s) {
    if (s.maintenance) return '<span class="badge is-warn" title="Obrazovka je v režimu údržby"><i class="dot"></i>údržba</span>';
    return '<span class="badge ' + (s.live ? "is-ok" : "is-err") + '"><i class="dot' + (s.live ? " is-pulse" : "") + '"></i>' + (s.live ? "online" : "offline") + "</span>";
  }

  var SCREEN_PATHS = { inavi: "/kiosk/" };

  function previewUrl(s) {
    return "/screens/" + encodeURIComponent(s.id) + "/?pv=1";
  }

  function screenUrl(s) {
    return s.url || SCREEN_PATHS[s.id] || ("/" + s.id + "/");
  }

  /* ------------------------------------------------------------------------
     Stránka: Obrazovky
     ------------------------------------------------------------------------ */
  function renderScreens(m) {
    var grid = $("#screens-grid");
    if (!grid) return;
    var q = ($("#screen-search") || {}).value || "";
    var filter = ($("#screen-filter") || {}).value || "all";

    var items = m.screens.filter(function (s) {
      if (q && (s.name + " " + s.loopName).toLowerCase().indexOf(q.toLowerCase()) < 0) return false;
      if (filter === "online" && !s.live) return false;
      if (filter === "offline" && s.live) return false;
      if (filter === "tv" && s.type !== "tv") return false;
      if (filter === "kiosk" && s.type !== "kiosk") return false;
      return true;
    });

    if (!items.length) {
      grid.innerHTML = '<div class="card"><div class="empty"><span class="empty-icon">' + svg("screen") +
        "</span><b>Žádná obrazovka neodpovídá filtru.</b><span>Zkuste jiné hledání nebo zrušte filtr.</span></div></div>";
      return;
    }

    grid.innerHTML = items.map(function (s) {
      var preview = miniPreview(loopOf(s.loopId), s.orientation);
      return (
        '<article class="tile">' +
          '<div class="tile-preview' + (s.orientation === "port" ? " is-portrait" : "") + (m.demo ? "" : " has-frame") + '">' +
            preview +
          "</div>" +
          '<div class="tile-body">' +
            '<div class="tile-title"><b>' + esc(s.name) + "</b>" +
              statusBadge(s) + "</div>" +
            '<div class="tile-meta">' +
              '<span class="chip">' + (s.type === "kiosk" ? "Kiosk" : "Televize") + "</span>" +
              '<span class="chip">' + (s.orientation === "port" ? "na výšku" : "na šířku") + "</span>" +
            "</div>" +
            '<div class="field" style="margin-top:2px">' +
              '<label for="pl-' + esc(s.id) + '">Smyčka</label>' +
              '<select class="select" id="pl-' + esc(s.id) + '" data-screen-loop="' + esc(s.id) + '">' +
                m.loops.map(function (l) {
                  return '<option value="' + esc(l.id) + '"' + (l.id === s.loopId ? " selected" : "") + ">" + esc(l.name) + "</option>";
                }).join("") +
              "</select>" +
            "</div>" +
            '<div class="tile-url" title="' + esc(screenUrl(s)) + '">' + esc(screenUrl(s)) + "</div>" +
            '<div class="tile-actions">' +
              '<a class="btn is-sm is-primary" href="' + esc(isPanelLoopId(s.loopId) && s.loopId === s.id ? "panely.html?p=" + encodeURIComponent(s.id) : "editor.html?s=" + encodeURIComponent(s.id)) + '">' + svg("edit") + (isPanelLoopId(s.loopId) && s.loopId === s.id ? "Upravit panel" : "Upravit smyčku") + "</a>" +
              '<button class="btn is-sm" type="button" data-screen-reload="' + esc(s.id) + '">' + svg("refresh") + "Obnovit</button>" +
              '<button class="btn is-sm' + (s.maintenance ? " is-danger" : "") + '" type="button" data-screen-maint="' + esc(s.id) + '" data-on="' + (s.maintenance ? "0" : "1") + '">' +
                (s.maintenance ? "Vypnout údržbu" : "Údržba") + "</button>" +
              '<a class="btn is-sm is-ghost" href="' + esc(screenUrl(s)) + '" target="_blank" rel="noopener">' + svg("external") + "</a>" +
            "</div>" +
          "</div>" +
        "</article>"
      );
    }).join("");

    $$("iframe", grid).forEach(function (f) {
      f.addEventListener("error", function () { f.style.display = "none"; });
    });
  }

  /* ------------------------------------------------------------------------
     Stránka: Smyčky
     ------------------------------------------------------------------------ */
  /* Áčko / Extra touch: smyčka řídí panel -> otevře se editor bloků panelu; ostatní smyčky se otevřou ve slide editoru */
  function isPanelLoopId(id) {
    return /^(acko|extratouch)$/.test(id) && ((state && state.scr) || []).some(function (x) { return x.id === id && x.pl === id; });
  }
  function editLoopHref(id) {
    return isPanelLoopId(id) ? "panely.html?p=" + encodeURIComponent(id) : "editor.html?pl=" + encodeURIComponent(id);
  }
  function renderLoops(m) {
    var grid = $("#loops-grid");
    if (!grid) return;
    var q = ($("#loop-search") || {}).value || "";
    var filter = ($("#loop-filter") || {}).value || "all";

    var items = m.loops.filter(function (l) {
      if (q && l.name.toLowerCase().indexOf(q.toLowerCase()) < 0) return false;
      if (filter === "pub" && !l.published) return false;
      if (filter === "hidden" && l.published) return false;
      if (filter === "playing" && !l.screens.length) return false;
      if (filter === "free" && l.screens.length) return false;
      return true;
    });

    if (!items.length) {
      grid.innerHTML = '<div class="card"><div class="empty"><span class="empty-icon">' + svg("layers") +
        "</span><b>Žádná smyčka neodpovídá filtru.</b></div></div>";
      return;
    }

    grid.innerHTML = items.map(function (l) {
      return (
        '<article class="tile">' +
          '<div class="tile-preview">' + miniPreview(loopOf(l.id), l.orientation) + "</div>" +
          '<div class="tile-body">' +
            '<div class="tile-title"><b>' + esc(l.name) + "</b>" +
              '<span class="badge ' + (l.published ? "is-ok" : "") + '">' + (l.published ? "publikováno" : "skryto") + "</span></div>" +
            '<div class="tile-meta">' +
              '<span class="chip">' + l.slides + " slidů</span>" +
              '<span class="chip">' + fmtDuration(l.duration) + "</span>" +
              '<span class="chip">' + (l.orientation === "port" ? "na výšku" : "na šířku") + "</span>" +
              (l.hiddenSlides ? '<span class="chip">' + l.hiddenSlides + " vypnuto</span>" : "") +
              (l.scheduled ? '<span class="chip">plánováno</span>' : "") +
            "</div>" +
            '<div class="tile-meta">' +
              (l.screens.length
                ? l.screens.map(function (n) { return '<span class="badge is-brand"><i class="dot"></i>' + esc(n) + "</span>"; }).join("")
                : '<span class="badge is-outline">nehraje na žádné obrazovce</span>') +
            "</div>" +
            '<div class="tile-actions">' +
              '<a class="btn is-sm is-primary" href="' + esc(editLoopHref(l.id)) + '">' + svg("edit") + (isPanelLoopId(l.id) ? "Upravit panel" : "Upravit smyčku") + "</a>" +
              (isPanelLoopId(l.id) ? '<a class="btn is-sm" href="editor.html?pl=' + encodeURIComponent(l.id) + '&slides=1">' + svg("more") + "Slidy</a>" : "") +
            "</div>" +
          "</div>" +
        "</article>"
      );
    }).join("");
  }

  /* ------------------------------------------------------------------------
     Stránka: Média
     ------------------------------------------------------------------------ */
  function renderMedia(m) {
    var grid = $("#media-grid");
    if (!grid) return;
    var q = ($("#media-search") || {}).value || "";
    var filter = ($("#media-filter") || {}).value || "all";

    var items = m.media.filter(function (x) {
      if (q && x.name.toLowerCase().indexOf(q.toLowerCase()) < 0) return false;
      if (filter !== "all" && x.type !== filter) return false;
      return true;
    });

    var count = $("#media-count");
    if (count) count.textContent = items.length + " z " + m.media.length + " souborů";

    if (!items.length) {
      grid.innerHTML = '<div class="card" style="grid-column:1/-1"><div class="empty"><span class="empty-icon">' + svg("image") +
        "</span><b>Knihovna je prázdná.</b><span>Nahrajte obrázky, videa nebo PDF do knihovny.</span></div></div>";
      return;
    }

    grid.innerHTML = items.map(function (x) {
      var thumb = x.type === "image" && x.src
        ? '<img src="' + esc(x.src) + '" alt="" loading="lazy">'
        : svg(x.type === "video" ? "play" : "document");
      return (
        '<figure class="media-card">' +
          '<div class="media-thumb">' + thumb + "</div>" +
          '<figcaption class="media-body">' +
            '<div class="row" style="justify-content:space-between;gap:6px"><b title="' + esc(x.name) + '" style="min-width:0">' + esc(x.name) + "</b>" +
            '<button class="icon-btn" style="width:26px;height:26px;border:0;box-shadow:none" type="button" data-media-del="' + esc(x.id) + '" title="Smazat soubor">' +
            svg("trash") + "</button></div>" +
            "<span>" + fmtSize(x.size) + " · " + (x.type === "video" ? "video" : x.type === "doc" ? "dokument" : "obrázek") + "</span></figcaption>" +
        "</figure>"
      );
    }).join("");
  }

  /* ------------------------------------------------------------------------
     Stránka: Uživatelé (statický seznam + hledání)
     ------------------------------------------------------------------------ */
  function initUserSearch() {
    var input = $("#user-search");
    if (!input) return;
    var rows = $$("#users-table tbody tr");
    input.addEventListener("input", function () {
      var q = input.value.toLowerCase();
      var shown = 0;
      rows.forEach(function (r) {
        var hit = r.textContent.toLowerCase().indexOf(q) >= 0;
        r.hidden = !hit;
        if (hit) shown++;
      });
      var empty = $("#users-empty");
      if (empty) empty.hidden = shown > 0;
    });
  }

  /* ------------------------------------------------------------------------
     Kopírování do schránky
     ------------------------------------------------------------------------ */
  document.addEventListener("click", function (ev) {
    var del = ev.target.closest("[data-media-del]");
    if (del) {
      var id = del.getAttribute("data-media-del");
      if (!confirm("Smazat tento soubor z knihovny?")) return;
      deleteMedia(id).then(function () {
        toast("Soubor smazán.", "ok");
        emit();
      }).catch(function (e) {
        toast(e.message || "Smazání selhalo.", "err", 4500);
      });
      return;
    }

    var refresh = ev.target.closest("[data-refresh]");
    if (refresh) {
      refresh.disabled = true;
      fetchState().then(function () {
        refresh.disabled = false;
        toast("Stav obnoven", "ok", 1800);
      });
      return;
    }

    var btn = ev.target.closest("[data-copy]");
    if (!btn) return;
    var text = btn.getAttribute("data-copy");
    var done = function () { toast("Odkaz zkopírován", "ok"); };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () { fallbackCopy(text, done); });
    } else fallbackCopy(text, done);
  });

  function fallbackCopy(text, done) {
    var ta = document.createElement("textarea");
    ta.value = text;
    ta.style.position = "fixed";
    ta.style.opacity = "0";
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand("copy"); done(); } catch (e) { toast("Kopírování se nepovedlo", "err"); }
    ta.remove();
  }

  /* ------------------------------------------------------------------------
     Stránka: O aplikaci – obsah, scrollspy, tisk
     ------------------------------------------------------------------------ */
  function initDoc() {
    var prose = $("#doc");
    if (!prose) return;

    var heads = $$("h2[id]", prose);
    var links = $$("#toc a");
    if (!heads.length || !links.length) return;

    if ("IntersectionObserver" in window) {
      var visible = {};
      var obs = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { visible[e.target.id] = e.isIntersecting ? e.intersectionRatio : 0; });
        var best = null, bestVal = 0;
        Object.keys(visible).forEach(function (id) {
          if (visible[id] > bestVal) { bestVal = visible[id]; best = id; }
        });
        if (!best) {
          // fallback: poslední nad prvním viditelným
          var y = window.scrollY + 160;
          heads.forEach(function (h) { if (h.offsetTop <= y) best = h.id; });
        }
        links.forEach(function (a) { a.classList.toggle("is-active", a.getAttribute("href") === "#" + best); });
      }, { rootMargin: "-100px 0px -70% 0px", threshold: [0, 0.2, 0.6, 1] });
      heads.forEach(function (h) { obs.observe(h); });
    }

    var printBtn = $("#print-doc");
    if (printBtn) printBtn.addEventListener("click", function () { window.print(); });

    var dateEl = $("#doc-updated");
    if (dateEl) {
      var d = new Date(document.lastModified);
      dateEl.textContent = d.toLocaleDateString("cs-CZ", { day: "numeric", month: "long", year: "numeric" });
    }
  }

  /* ------------------------------------------------------------------------
     Stránka: Nastavení – ukázkové uložení
     ------------------------------------------------------------------------ */
  function initSettings() {
    var form = $("#settings-form");
    if (!form) return;
    form.addEventListener("submit", function (ev) {
      ev.preventDefault();
      toast("Nastavení uloženo (ukázkový režim – napojte na API).", "ok", 4000);
    });
  }

  /* ------------------------------------------------------------------------
     Hodiny v hlavičce
     ------------------------------------------------------------------------ */
  function initClock() {
    var el = $("#clock");
    if (!el) return;
    var tick = function () {
      var d = new Date();
      el.textContent = d.toLocaleTimeString("cs-CZ", { hour: "2-digit", minute: "2-digit" });
      el.setAttribute("datetime", d.toISOString());
    };
    tick();
    setInterval(tick, 20000);
  }

  /* ------------------------------------------------------------------------
     Přihlášený uživatel
     ------------------------------------------------------------------------ */
  var ROLE_LABELS = { superadmin: "SuperAdmin", superadmin_developer: "SuperAdmin – Developer", admin: "Správce", editor: "Editor obsahu" };

  function initialsOf(text) {
    var words = String(text || "").replace(/[._\-]+/g, " ").split(/\s+/).filter(Boolean);
    if (words.length > 1) return (words[0][0] + words[1][0]).toUpperCase();
    return String(text || "?").slice(0, 2).toUpperCase();
  }

  var ME_KEY = "cs-me";
  var PROFILE_API = "/kiosk/api.php?resource=profile";
  var NOTIF_API = "/kiosk/api.php?resource=notifs";
  window.CS_ME = null;

  /* Profilovka: fotka (když je) jinak iniciály; používá se v menu, v postranním panelu i na stránce profilu */
  function paintAvatar(el, url, label) {
    if (!el) return;
    el.textContent = initialsOf(label);
    if (url) { el.classList.add("has-img"); el.style.backgroundImage = 'url("' + url + '")'; }
    else { el.classList.remove("has-img"); el.style.backgroundImage = ""; }
  }

  function applyUser(me) {
    if (!me) return;
    window.CS_ME = me;
    var email = me.email || "";
    var label = me.label || me.name || email.split("@")[0] || "Správce";
    var devices = me.devices || [];
    var values = {
      name: label,
      email: email,
      role: me.developer ? "SuperAdmin – Developer" : me.main ? "Hlavní správce" : (ROLE_LABELS[me.role] || "Přihlášený uživatel"),
      access: devices.length ? devices.join(", ") : "všechny obrazovky"
    };
    Object.keys(values).forEach(function (key) {
      $$("[data-user-" + key + "]").forEach(function (el) { el.textContent = values[key]; });
    });
    $$("[data-user-initial]").forEach(function (el) { paintAvatar(el, me.avatar, label); });
    document.dispatchEvent(new CustomEvent("cs:me", { detail: me }));
  }

  /* Poslední známý uživatel se zobrazí hned (bez probliknutí výchozích údajů), pak se ověří na serveru */
  function applyCachedUser() {
    try { var c = sessionStorage.getItem(ME_KEY); if (c) applyUser(JSON.parse(c)); } catch (e) {}
  }

  function loadUser() {
    fetch(AUTH_API + "&op=me", { credentials: "include", cache: "no-store" })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (me) {
        if (me && me.logged_in) {
          try { sessionStorage.setItem(ME_KEY, JSON.stringify(me)); } catch (e) {}
          applyUser(me);
        }
      })
      .catch(function () {});
  }

  /* Zmenší fotku na čtverec 256 px (JPEG), aby se do databáze nevozily megabajty */
  function fileToAvatar(file) {
    return new Promise(function (resolve, reject) {
      if (!file || !/^image\//.test(file.type)) { reject(new Error("Vyberte obrázek (JPEG, PNG nebo WebP).")); return; }
      var img = new Image(), url = URL.createObjectURL(file);
      img.onload = function () {
        var n = 256, c = document.createElement("canvas"), side = Math.min(img.width, img.height);
        c.width = c.height = n;
        var x = c.getContext("2d");
        x.fillStyle = "#fff"; x.fillRect(0, 0, n, n);
        x.drawImage(img, (img.width - side) / 2, (img.height - side) / 2, side, side, 0, 0, n, n);
        URL.revokeObjectURL(url);
        resolve(c.toDataURL("image/jpeg", 0.86));
      };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error("Obrázek se nepodařilo načíst.")); };
      img.src = url;
    });
  }

  function apiPost(url, body) {
    return fetch(url, { method: "POST", credentials: "include", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body || {}) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.error || "Chyba serveru (" + r.status + ")"); return j; }); });
  }
  function toastMsg(m, kind) { if (window.CS && CS.toast) CS.toast(m, kind || "ok"); }

  /* ------------------------------------------------------------------------
     Oznámení: zprávy mezi správci, u každé je vidět autor; dole se píše nové
     ------------------------------------------------------------------------ */
  var NF = { items: [], unread: 0, open: false, recipients: [], me: null, sig: "" };

  function ago(ts) {
    var d = Math.max(0, Math.round(Date.now() / 1000 - ts));
    if (d < 60) return "právě teď";
    if (d < 3600) return "před " + Math.round(d / 60) + " min";
    if (d < 86400) return "před " + Math.round(d / 3600) + " h";
    if (d < 172800) return "včera";
    return new Date(ts * 1000).toLocaleDateString("cs-CZ", { day: "numeric", month: "numeric" });
  }

  function renderNotifs() {
    var list = $("#nf-list"), badge = document.querySelector('.icon-btn[aria-label="Oznámení"] .dot-badge'), cnt = $("#nf-count");
    if (badge) {
      badge.hidden = !NF.unread;
      badge.classList.toggle("has-count", NF.unread > 0);
      badge.textContent = NF.unread > 9 ? "9+" : (NF.unread || "");
    }
    if (cnt) { cnt.hidden = !NF.unread; cnt.textContent = NF.unread + (NF.unread === 1 ? " nové" : NF.unread < 5 ? " nová" : " nových"); }
    if (!list) return;
    if (!NF.items.length) { list.innerHTML = '<div class="notif-empty">Zatím žádná oznámení.<br>Napište první dole.</div>'; return; }
    list.innerHTML = NF.items.map(function (n) {
      var tone = { ok: "is-ok", warn: "is-warn", err: "is-err", info: "is-info" }[n.kind] || "is-info";
      return '<div class="notif' + (n.new ? " is-new" : "") + '" data-nf="' + n.id + '">' +
        '<span class="avatar is-sm' + (n.avatar ? " has-img" : "") + '"' + (n.avatar ? ' style="background-image:url(\'' + esc(n.avatar) + '\')"' : "") + ">" + esc(initialsOf(n.from)) + '<i class="' + tone + '"></i></span>' +
        '<div class="notif-text"><div class="notif-meta"><b>' + esc(n.mine ? n.from + " (vy)" : n.from) + "</b>" +
        (n.to ? "<span>→ " + esc(n.to) + "</span>" : "<span>→ všem</span>") + "<time>" + esc(ago(n.ts)) + "</time></div>" +
        '<b class="nt">' + esc(n.title) + "</b>" + (n.body ? "<p>" + esc(n.body) + "</p>" : "") + "</div>" +
        (n.can_delete ? '<button class="notif-del" type="button" data-nf-del="' + n.id + '" title="Smazat oznámení" aria-label="Smazat oznámení">✕</button>' : "") +
        "</div>";
    }).join("");
  }

  /* Nastavení → psaní oznámení + historie (se smazáním) */
  function renderNotifPage() {
    var list = $("#nfc-list");
    if (!list) return;
    list.innerHTML = NF.items.length ? NF.items.map(function (n) {
      var tone = { ok: "is-ok", warn: "is-warn", err: "is-err", info: "is-info" }[n.kind] || "is-info";
      return '<div class="notif" data-nf="' + n.id + '">' +
        '<span class="avatar is-sm' + (n.avatar ? " has-img" : "") + '"' + (n.avatar ? ' style="background-image:url(\'' + esc(n.avatar) + '\')"' : "") + ">" + esc(initialsOf(n.from)) + '<i class="' + tone + '"></i></span>' +
        '<div class="notif-text"><div class="notif-meta"><b>' + esc(n.mine ? n.from + " (vy)" : n.from) + "</b><span>→ " + esc(n.to || "všem") + "</span><time>" + esc(ago(n.ts)) + "</time></div>" +
        '<b class="nt">' + esc(n.title) + "</b>" + (n.body ? "<p>" + esc(n.body) + "</p>" : "") + "</div>" +
        (n.can_delete ? '<button class="notif-del" type="button" data-nf-del="' + n.id + '" title="Smazat" aria-label="Smazat oznámení">✕</button>' : "") + "</div>";
    }).join("") : '<div class="notif-empty">Zatím žádná oznámení.</div>';
  }
  function initNotifComposer() {
    var send = $("#nfc-send");
    if (!send) return;
    send.addEventListener("click", function () {
      var t = $("#nfc-title").value.trim(), b = $("#nfc-body").value.trim();
      if (!t && !b) { $("#nfc-body").focus(); toastMsg("Napište text oznámení.", "warn"); return; }
      send.disabled = true;
      apiPost(NOTIF_API + "&op=send", { title: t, body: b, kind: $("#nfc-kind").value, to: +$("#nfc-to").value })
        .then(function () { $("#nfc-title").value = ""; $("#nfc-body").value = ""; toastMsg("Oznámení odesláno.", "ok"); return loadNotifs(); })
        .catch(function (e) { toastMsg(e.message, "err"); })
        .then(function () { send.disabled = false; });
    });
    $("#nfc-list").addEventListener("click", function (ev) {
      var del = ev.target.closest("[data-nf-del]");
      if (!del || !confirm("Smazat toto oznámení?")) return;
      apiPost(NOTIF_API + "&op=delete", { id: +del.getAttribute("data-nf-del") }).then(loadNotifs).catch(function (e) { toastMsg(e.message, "err"); });
    });
    loadNotifs();
  }

  function fillRecipients() {
    var sel2 = $("#nfc-to");
    if (sel2) {
      var k2 = sel2.value;
      sel2.innerHTML = '<option value="0">Všem správcům</option>' + NF.recipients.map(function (r) { return '<option value="' + r.id + '">' + esc(r.name) + "</option>"; }).join("");
      sel2.value = k2 && sel2.querySelector('option[value="' + k2 + '"]') ? k2 : "0";
    }
    var sel = $("#nf-to");
    if (!sel) return;
    if (!sel) return;
    var keep = sel.value;
    sel.innerHTML = '<option value="0">Všem správcům</option>' + NF.recipients.map(function (r) {
      return '<option value="' + r.id + '">' + esc(r.name) + "</option>";
    }).join("");
    sel.value = keep && sel.querySelector('option[value="' + keep + '"]') ? keep : "0";
  }

  function loadNotifs() {
    return fetch(NOTIF_API + "&op=list", { credentials: "include", cache: "no-store" })
      .then(function (r) { if (!r.ok) throw new Error("http " + r.status); return r.json(); })
      .then(function (j) {
        NF.items = j.items || []; NF.unread = j.unread || 0; NF.recipients = j.recipients || []; NF.me = j.me;
        if (NF.open) NF.unread = 0;
        fillRecipients();
        renderNotifs();
        renderNotifPage();
        if (NF.open && (j.unread || 0) > 0) markNotifsSeen();
      })
      .catch(function () {
        var list = $("#nf-list");
        if (list && !NF.items.length) list.innerHTML = '<div class="notif-empty">Oznámení se nepodařilo načíst.</div>';
      });
  }
  function markNotifsSeen() {
    apiPost(NOTIF_API + "&op=seen", {}).then(function () {
      NF.unread = 0;
      NF.items.forEach(function (n) { n.new = false; });
      var badge = document.querySelector('.icon-btn[aria-label="Oznámení"] .dot-badge');
      if (badge) badge.hidden = true;
      var cnt = $("#nf-count"); if (cnt) cnt.hidden = true;
    }).catch(function () {});
  }

  function initNotifs() {
    var btn = document.querySelector('.icon-btn[aria-label="Oznámení"]');
    if (!btn) return;
    var wrap = btn.closest(".dropdown"), panel = wrap && wrap.querySelector(".dropdown-panel");
    if (!panel) return;
    panel.classList.add("notif-panel");
    panel.removeAttribute("role");
    panel.innerHTML =
      '<div class="dropdown-head"><b>Oznámení</b><span class="badge is-brand" id="nf-count" hidden></span></div>' +
      '<div class="notif-list" id="nf-list"><div class="notif-empty">Načítám…</div></div>' +
      '<div class="dropdown-foot" style="padding:10px 16px;border-top:1px solid var(--border)"><a class="btn is-sm is-block" href="nastaveni.html#oznameni">Napsat oznámení</a></div>';
    btn.addEventListener("click", function () {
      /* klik na zvonek přepíná panel (to řeší obecný handler) – po otevření označíme zprávy jako přečtené */
      setTimeout(function () {
        NF.open = panel.classList.contains("is-open");
        if (NF.open) { loadNotifs().then(function () { if (NF.items.some(function (n) { return n.new; }) || NF.unread) markNotifsSeen(); else markNotifsSeen(); }); }
      }, 0);
    });
    panel.addEventListener("click", function (ev) {
      var del = ev.target.closest("[data-nf-del]");
      if (!del) return;
      if (!confirm("Smazat toto oznámení?")) return;
      apiPost(NOTIF_API + "&op=delete", { id: +del.getAttribute("data-nf-del") }).then(loadNotifs).catch(function (e) { toastMsg(e.message, "err"); });
    });
    panel.addEventListener("keydown", function (ev) { ev.stopPropagation(); if (ev.key === "Escape") closeDropdowns(null); });
    loadNotifs();
    setInterval(function () { if (!document.hidden) loadNotifs(); }, 30000);
    document.addEventListener("visibilitychange", function () { if (!document.hidden) loadNotifs(); });
  }

  /* ------------------------------------------------------------------------
     Stránka: Můj profil (skutečné údaje, profilovka, heslo)
     ------------------------------------------------------------------------ */
  function initProfilePage() {
    if (!$("#pf-root")) return;
    var cur = null, pendingAv;   /* pendingAv: undefined = beze změny, "" = smazat, "data:..." = nová */
    function show(p) {
      cur = p;
      var label = p.label || p.email.split("@")[0];
      $("#pf-name-h").textContent = label;
      $("#pf-email-h").textContent = p.email;
      $("#pf-name").value = p.label || "";
      $("#pf-mail").value = p.email;
      paintAvatar($("#pf-avatar"), pendingAv === undefined ? p.avatar : pendingAv, label);
      var main = window.CS_ME && window.CS_ME.main;
      $("#pf-role").textContent = main ? "Hlavní správce" : (ROLE_LABELS[p.role] || p.role || "—");
      $("#sec-role").textContent = main ? "Hlavní správce" : (ROLE_LABELS[p.role] || p.role || "—");
      $("#sec-last").textContent = p.last_used_at ? new Date(p.last_used_at.replace(" ", "T")).toLocaleString("cs-CZ") : "—";
      $("#sec-created").textContent = p.created_at ? new Date(p.created_at.replace(" ", "T")).toLocaleDateString("cs-CZ") : "—";
      var dev = (window.CS_ME && window.CS_ME.devices) || [];
      $("#sec-access").textContent = dev.length ? dev.join(", ") : "všechny obrazovky";
    }
    function load() {
      fetch(PROFILE_API + "&op=get", { credentials: "include", cache: "no-store" })
        .then(function (r) { if (r.status === 401) { location.replace(LOGIN_PAGE); throw new Error("auth"); } return r.json(); })
        .then(show).catch(function () {});
    }
    function refreshMe() {
      return fetch(AUTH_API + "&op=me", { credentials: "include", cache: "no-store" }).then(function (r) { return r.json(); })
        .then(function (me) { if (me && me.logged_in) { try { sessionStorage.setItem(ME_KEY, JSON.stringify(me)); } catch (e) {} applyUser(me); } });
    }
    $("#pf-av-btn").addEventListener("click", function () { $("#pf-av-file").click(); });
    $("#pf-av-file").addEventListener("change", function () {
      var f = this.files && this.files[0]; this.value = "";
      if (!f) return;
      fileToAvatar(f).then(function (data) {
        return apiPost(PROFILE_API + "&op=update", { avatar: data });
      }).then(function () { toastMsg("Profilovka uložena.", "ok"); pendingAv = undefined; load(); return refreshMe(); })
        .catch(function (e) { toastMsg(e.message, "err"); });
    });
    $("#pf-av-del").addEventListener("click", function () {
      apiPost(PROFILE_API + "&op=update", { avatar: "" }).then(function () { toastMsg("Profilovka odstraněna.", "ok"); load(); return refreshMe(); })
        .catch(function (e) { toastMsg(e.message, "err"); });
    });
    $("#pf-save").addEventListener("click", function () {
      apiPost(PROFILE_API + "&op=update", { label: $("#pf-name").value }).then(function () { toastMsg("Profil uložen.", "ok"); load(); return refreshMe(); })
        .catch(function (e) { toastMsg(e.message, "err"); });
    });
    $("#pf-pw").addEventListener("click", function () {
      var o = $("#pf-old").value, n = $("#pf-new").value;
      if (!o || !n) { toastMsg("Vyplňte současné i nové heslo.", "warn"); return; }
      apiPost(PROFILE_API + "&op=password", { current: o, "new": n }).then(function () {
        $("#pf-old").value = ""; $("#pf-new").value = ""; toastMsg("Heslo změněno.", "ok");
      }).catch(function (e) { toastMsg(e.message, "err"); });
    });
    load();
  }

  /* Účty: nový uživatel / úprava. Jméno a fotku kohokoli mění hlavní správce, roli a přístup superadmin. */
  function openUserEditor(u) {
    var isNew = !u, me = window.CS_ME || {}, main = !!me.main, self = !isNew && me.id === u.id;
    var m = document.createElement("div");
    m.className = "mdl";
    m.style.cssText = "position:fixed;inset:0;background:rgba(16,24,40,.6);display:grid;place-items:center;z-index:9999;overflow:auto";
    var label = isNew ? "" : (u.label || (u.email || "").split("@")[0]);
    m.innerHTML = '<div class="card" style="width:min(460px,94vw);padding:22px;margin:16px" role="dialog" aria-label="' + (isNew ? "Nový uživatel" : "Upravit uživatele") + '">' +
      '<h2 class="card-title" style="margin-bottom:14px">' + (isNew ? "Nový uživatel" : "Upravit uživatele") + "</h2>" +
      (isNew ? "" : '<div class="avatar-upload"><span class="avatar is-lg" id="ue-av"></span><div class="btn-row">' +
        (main ? '<button class="btn is-sm" type="button" id="ue-up">Nahrát fotku</button><button class="btn is-sm is-ghost" type="button" id="ue-del">Odebrat</button>' : '<span class="hint">Fotku může změnit jen hlavní správce.</span>') +
        '</div><input type="file" id="ue-file" accept="image/*" hidden></div>') +
      '<div class="field" style="margin-top:12px"><label for="ue-mail">E-mail</label><input class="input" id="ue-mail" type="email" autocomplete="off"' + (isNew ? "" : " readonly") + "></div>" +
      '<div class="field" style="margin-top:12px"><label for="ue-name">Jméno</label><input class="input" id="ue-name" maxlength="80"' + (isNew || main || self ? "" : " readonly") + "></div>" +
      (isNew ? '<div class="field" style="margin-top:12px"><label for="ue-pass">Heslo (min. 8 znaků)</label><input class="input" id="ue-pass" type="password" autocomplete="new-password"></div>' : "") +
      '<div class="field" style="margin-top:12px"><label for="ue-role">Role</label><select class="select" id="ue-role"><option value="admin">Správce (jen vybrané obrazovky)</option><option value="superadmin">SuperAdmin (vše)</option></select></div>' +
      '<div class="field" id="ue-devs-wrap" style="margin-top:12px"><label>Smí spravovat</label><div class="days" id="ue-devs" style="gap:10px"></div></div>' +
      '<div class="row" style="justify-content:space-between;gap:8px;margin-top:18px"><div>' +
      (isNew || self || u.developer ? "" : '<button class="btn is-ghost" type="button" id="ue-rm" style="color:#dc2626">Smazat účet</button>') +
      '</div><div class="row" style="gap:8px"><button class="btn" type="button" id="ue-x">Zavřít</button><button class="btn is-primary" type="button" id="ue-ok">' + (isNew ? "Vytvořit" : "Uložit") + "</button></div></div></div>";
    document.body.appendChild(m);
    var $m = function (s) { return m.querySelector(s); };
    var changed = false;
    function close() { m.remove(); if (changed) initUsersPage(); }
    $m("#ue-x").onclick = close;
    m.addEventListener("click", function (e) { if (e.target === m) close(); });
    $m("#ue-mail").value = isNew ? "" : u.email;
    $m("#ue-name").value = isNew ? "" : (u.label || "");
    $m("#ue-role").value = isNew ? "admin" : (u.developer || u.role === "superadmin_developer" || u.role === "superadmin" ? "superadmin" : "admin");
    if (!isNew) paintAvatar($m("#ue-av"), u.avatar, label);
    if (!me.role || me.role !== "superadmin" || (!isNew && u.developer)) { $m("#ue-role").disabled = true; }
    var DEVS = [["kiosk", "Kiosek"], ["hitparada", "HitParáda"], ["vratnice", "TV Vrátnice"], ["infocentrum", "TV Infocentrum"], ["domovmladeze", "TV Domov mládeže"]];
    var have = isNew ? [] : (u.devices || []);
    $m("#ue-devs").innerHTML = DEVS.map(function (d) {
      return '<label><input type="checkbox" value="' + d[0] + '"' + (have.indexOf(d[0]) >= 0 ? " checked" : "") + "> " + d[1] + "</label>";
    }).join("");
    function syncRole() { $m("#ue-devs-wrap").style.display = ["superadmin","superadmin_developer"].includes($m("#ue-role").value) ? "none" : ""; }
    $m("#ue-role").onchange = syncRole; syncRole();
    function devs() { return [].slice.call(m.querySelectorAll("#ue-devs input:checked")).map(function (x) { return x.value; }); }
    if (!isNew && main) {
      $m("#ue-up").onclick = function () { $m("#ue-file").click(); };
      $m("#ue-file").onchange = function () {
        var f = this.files && this.files[0]; if (!f) return;
        fileToAvatar(f).then(function (d) { return apiPost(PROFILE_API + "&op=update", { id: u.id, avatar: d }).then(function () { paintAvatar($m("#ue-av"), d, label); changed = true; toastMsg("Fotka uložena.", "ok"); }); })
          .catch(function (e) { toastMsg(e.message, "err"); });
      };
      $m("#ue-del").onclick = function () {
        apiPost(PROFILE_API + "&op=update", { id: u.id, avatar: "" }).then(function () { paintAvatar($m("#ue-av"), "", label); changed = true; toastMsg("Fotka odebrána.", "ok"); })
          .catch(function (e) { toastMsg(e.message, "err"); });
      };
    }
    var rm = $m("#ue-rm");
    if (rm) rm.onclick = function () {
      if (!confirm("Opravdu smazat účet " + u.email + "?")) return;
      apiPost(USERS_API.replace(/&op=.*$/, "") + "&op=delete", { id: u.id }).then(function () { changed = true; toastMsg("Účet smazán.", "ok"); close(); })
        .catch(function (e) { toastMsg(e.message, "err"); });
    };
    $m("#ue-ok").onclick = function () {
      var base = USERS_API.replace(/&op=.*$/, "");
      var p;
      if (isNew) {
        p = apiPost(base + "&op=create", { email: $m("#ue-mail").value, label: $m("#ue-name").value, password: $m("#ue-pass").value, role: $m("#ue-role").value, devices: devs() });
      } else {
        p = Promise.resolve();
        if (main || self) p = p.then(function () { return apiPost(PROFILE_API + "&op=update", { id: u.id, label: $m("#ue-name").value }); });
        if (me.role === "superadmin" && !$m("#ue-role").disabled) p = p.then(function () { return apiPost(base + "&op=update_access", { id: u.id, role: $m("#ue-role").value, devices: devs() }); });
      }
      p.then(function () { changed = true; toastMsg(isNew ? "Uživatel vytvořen." : "Uloženo.", "ok"); close(); })
        .catch(function (e) { toastMsg(e.message, "err"); });
    };
    (isNew ? $m("#ue-mail") : $m("#ue-name")).focus();
  }
  document.addEventListener("click", function (ev) { if (ev.target.closest("#user-new")) openUserEditor(null); });

  /* ------------------------------------------------------------------------
     Stránka: Uživatelé (skutečné účty z API)
     ------------------------------------------------------------------------ */
  var USERS_CACHE = [];
  document.addEventListener("click", function (ev) {
    var b = ev.target.closest("[data-user-edit]");
    if (!b) return;
    var u = USERS_CACHE.filter(function (x) { return String(x.id) === b.getAttribute("data-user-edit"); })[0];
    if (u) openUserEditor(u);
  });
  document.addEventListener("cs:me", function () { if (USERS_CACHE.length && $("#users-body")) renderUsers(USERS_CACHE); });
  function renderUsers(list) {
    USERS_CACHE = list;
    var body = $("#users-body");
    if (!body) return;

    var count = $("#users-count");
    if (count) {
      var admins = list.filter(function (u) { return u.role === "superadmin" || u.role === "superadmin_developer" || u.role === "admin"; }).length;
      count.textContent = list.length + " " + (list.length === 1 ? "účet" : list.length < 5 ? "účty" : "účtů") +
        " · " + admins + " " + (admins === 1 ? "správce" : admins < 5 ? "správci" : "správců");
    }

    if (!list.length) {
      body.innerHTML = '<tr><td colspan="5" class="is-empty">Zatím tu nejsou žádné účty.</td></tr>';
      return;
    }

    body.innerHTML = list.map(function (u) {
      var email = u.email || "";
      var label = u.label || u.name || email.split("@")[0];
      var devices = u.devices || [];
      var role = u.developer ? "SuperAdmin – Developer" : ROLE_LABELS[u.role] || u.role || "—";
      var isAdmin = u.role === "superadmin" || u.role === "superadmin_developer" || u.role === "admin";
      var access = devices.length
        ? devices.map(function (d) { return esc(d); }).join(", ")
        : '<span class="badge is-outline">všechny obrazovky</span>';
      return (
        '<tr>' +
          '<td><div class="cell-media"><span class="avatar is-sm' + (isAdmin ? "" : " is-neutral") + (u.avatar ? " has-img" : "") + '" aria-hidden="true"' +
            (u.avatar ? ' style="background-image:url(\'' + esc(u.avatar) + '\')"' : "") + ">" + esc(initialsOf(label)) + "</span>" +
            '<div><div class="cell-strong">' + esc(label) + "</div>" +
            '<div class="cell-muted">' + esc(email) + "</div></div></div></td>" +
          "<td><span class=\"badge " + (isAdmin ? "is-brand" : "") + '">' + esc(role) + "</span></td>" +
          '<td class="cell-muted">' + access + "</td>" +
          '<td><span class="badge is-ok"><i class="dot"></i>aktivní</span></td>' +
          '<td><div class="cell-actions">' +
            '<button class="btn is-sm" type="button" data-user-edit="' + u.id + '">Upravit</button></div></td>' +
        "</tr>"
      );
    }).join("");
  }

  function initUsersPage() {
    if (!$("#users-body")) return;
    fetch(USERS_API, { credentials: "include", cache: "no-store" })
      .then(function (r) {
        if (r.status === 403) { var e = new Error("forbidden"); e.forbidden = true; throw e; }
        if (!r.ok) throw new Error("http " + r.status);
        return r.json();
      })
      .then(function (list) { renderUsers(Array.isArray(list) ? list : []); })
      .catch(function (err) {
        if (window.CS_DEMO && window.CS_DEMO.state && window.CS_DEMO.state.users) {
          renderUsers(window.CS_DEMO.state.users);
          return;
        }
        var body = $("#users-body");
        if (body) {
          body.innerHTML = '<tr><td colspan="5" class="is-empty">' +
            (err && err.forbidden ? "Účty může zobrazit jen správce systému." : "Účty se nepodařilo načíst.") + "</td></tr>";
        }
      });
  }

  /* ------------------------------------------------------------------------
     Stránka: Nastavení – nouzový režim, údržba, obnovení
     ------------------------------------------------------------------------ */
  function renderSettings(m) {
    var emSwitch = $("#em-switch");
    if (emSwitch) emSwitch.checked = m.emergency;
    var emState = $("#em-state");
    if (emState) {
      emState.textContent = m.emergency ? "zapnuto" : "vypnuto";
      emState.className = "badge " + (m.emergency ? "is-warn" : "is-outline");
    }

    var body = $("#settings-screens");
    if (!body) return;
    if (!m.screens.length) {
      body.innerHTML = '<tr><td colspan="5" class="is-empty">Žádné obrazovky.</td></tr>';
      return;
    }
    body.innerHTML = m.screens.map(function (s) {
      return (
        "<tr>" +
          '<td class="cell-strong">' + esc(s.name) + "</td>" +
          "<td>" + statusBadge(s) + "</td>" +
          '<td class="cell-muted">' + esc(s.loopName) + "</td>" +
          "<td><label class=\"switch\"><input type=\"checkbox\" data-screen-maint=\"" + esc(s.id) + '" data-on="' +
            (s.maintenance ? "0" : "1") + '"' + (s.maintenance ? " checked" : "") +
            '><span class="switch-track"></span></label></td>' +
          '<td><div class="cell-actions"><button class="btn is-sm" type="button" data-screen-reload="' + esc(s.id) + '">' +
            svg("refresh") + "Obnovit</button></div></td>" +
        "</tr>"
      );
    }).join("");
  }

  document.addEventListener("click", function (ev) {
    var reload = ev.target.closest("[data-screen-reload]");
    if (reload) { screenAction("Obnovení", { act: "reload", s: reload.getAttribute("data-screen-reload") }, "Obrazovka se obnoví."); return; }
    var all = ev.target.closest("[data-reload-all]");
    if (all) { screenAction("Obnovení všech", { act: "reload", all: true }, "Všechny obrazovky se obnoví."); return; }
  });

  document.addEventListener("change", function (ev) {
    var loop = ev.target.closest("[data-screen-loop]");
    if (loop) {
      screenAction("Přepnutí smyčky", { act: "pl", s: loop.getAttribute("data-screen-loop"), pl: loop.value }, "Smyčka přepnuta.");
      return;
    }
    if (ev.target.matches("[data-screen-maint]")) {
      var id = ev.target.getAttribute("data-screen-maint");
      var on = ev.target.getAttribute("data-on") === "1";
      screenAction("Údržba", { act: "maint", s: id, on: on }, on ? "Údržba zapnuta." : "Údržba vypnuta.");
      return;
    }
    if (ev.target.matches("[data-emergency-toggle]")) {
      var emOn = ev.target.checked;
      screenAction("Nouzový režim", { act: "em", on: emOn }, emOn ? "Nouzový režim zapnut." : "Nouzový režim vypnut.");
    }
  });

  /* ------------------------------------------------------------------------
     Start
     ------------------------------------------------------------------------ */
  function boot() {
    if(!document.querySelector('script[data-target="admin"]')){var guard=document.createElement("script");guard.src="/shared/central-guard.js";guard.dataset.target="admin";document.body.appendChild(guard);}

    renderCommon(getModel());
    initUserSearch();
    wireFilters();
    initMediaPage();
    initUsersPage();
    applyCachedUser();
    loadUser();
    initNotifs();
    initNotifComposer();
    initProfilePage();
    initDoc();
    initSettings();
    initClock();
    fetchState();
    onData(renderDashboard);
    onData(renderScreens);
    onData(renderLoops);
    onData(renderMedia);
    onData(renderSettings);
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();

  // veřejné API pro drobné akce v HTML
  window.CS = { toast: toast, refresh: fetchState, svg: svg };
})();
