/* ==========================================================================
   Editor – nový editor smyček pro Čichnova Screens.
   Plátno se vykresluje ve skutečném rozlišení 1920×1080 (nebo 1080×1920)
   a jen se zmenšuje, takže náhled odpovídá televizi 1 : 1.
   Data: /screens/api.php (op=state / op=save), bloky: /screens/mods.js.
   ========================================================================== */
(function () {
  "use strict";

  var API = "/screens/api.php";
  var HDR = { "X-Requested-With": "screens" };
  var $ = function (id) { return document.getElementById(id); };
  var esc = function (s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  };


  if (!window.csToast) {
    window.csToast = function (text, kind) {
      var stack = document.getElementById("toasts");
      if (!stack) return;
      var el = document.createElement("div");
      el.className = "toast is-" + (kind || "info");
      el.textContent = text;
      stack.appendChild(el);
      setTimeout(function () { el.remove(); }, 3200);
    };
  }
  /* ---------- vlastní SVG ikony ---------- */
  var ICONS = {
    empty: '<rect x="4" y="4" width="16" height="16" rx="2" stroke-dasharray="2 3"/>',
    text: '<path d="M5 6h14M12 6v13M9 19h6"/>',
    image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.6"/><path d="M21 16l-4.5-4.5a2 2 0 00-2.8 0L5 20"/>',
    video: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 9.5l5 2.5-5 2.5z"/>',
    embed: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M7 6.5h.01M10 6.5h.01"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3 2"/>',
    timeline: '<path d="M4 7h16M4 12h10M4 17h13"/>',
    count: '<path d="M7 3h10M7 21h10M8 3v3a4 4 0 004 4 4 4 0 004-4V3M8 21v-3a4 4 0 014-4 4 4 0 014 4v3"/>',
    html: '<path d="M9 8l-4 4 4 4M15 8l4 4-4 4"/>',
    logos: '<rect x="3" y="5" width="8" height="6" rx="1"/><rect x="13" y="5" width="8" height="6" rx="1"/><path d="M3 15h18"/>',
    gallery: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9h.01M11 9h.01M15 9h.01M7 13h.01M11 13h.01M15 13h.01"/>',
    contact: '<path d="M6.5 3.5h3l1.5 4-2 1.5a12 12 0 006 6l1.5-2 4 1.5v3a2 2 0 01-2 2A16.5 16.5 0 014.5 5.5a2 2 0 012-2z"/>',
    dtime: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 11h18"/>',
    news: '<path d="M4 4h13a2 2 0 012 2v13a1 1 0 001 1H6a2 2 0 01-2-2z"/><path d="M8 8h7M8 12h7M8 16h4"/>',
    weather: '<path d="M7 18a4 4 0 011-7.9A5 5 0 0117.5 12 3.5 3.5 0 0117 18z"/>',
    quote: '<path d="M7 7h5v5a4 4 0 01-4 4M14 7h5v5a4 4 0 01-4 4"/>',
    marquee: '<path d="M4 8h16M4 16h16"/><path d="M8 12h8"/>'
  };
  function icon(name, cls) {
    var d = ICONS[name] || ICONS.empty;
    return '<svg class="' + (cls || "") + '" viewBox="0 0 24 24" aria-hidden="true">' + d + "</svg>";
  }

  /* ---------- rozložení ---------- */
  var LAY = {
    single: { a: ["a"], t: "Celá plocha" },
    "2-row": { a: ["a", "b"], t: "Dva řádky" },
    "2x2-grid": { a: ["a b", "c d"], t: "2 × 2" },
    "header-content": { a: ["a", "b"], r: "1fr 4fr", t: "Záhlaví + obsah" },
    "content-footer": { a: ["a", "b"], r: "4fr 1fr", t: "Obsah + zápatí" },
    "2top-2stack": { a: ["a b", "c c", "d d"], t: "2 nahoře + 2 přes šířku" },
    "banner-2col": { a: ["a a", "b c"], r: "1fr 2fr", t: "Banner + 2 sloupce" },
    "2col-banner": { a: ["a b", "c c"], r: "2fr 1fr", t: "2 sloupce + banner" },
    free: { a: ["a"], t: "Volné rozložení" }
  };

  /* ---------- základní bloky ---------- */
  var BASE = {
    empty: { ic: "empty", t: "Prázdná buňka", d: "Vyčistí obsah buňky.", def: {}, f: [] },
    text: {
      ic: "text", t: "Text", d: "Nadpis a odstavec.",
      def: { title: "Nadpis", body: "Text bloku…", bg: "#26262c" },
      f: [["title", "Nadpis", "text"], ["body", "Text", "area"], ["bg", "Pozadí", "color"]]
    },
    image: {
      ic: "image", t: "Obrázek", d: "Fotografie nebo grafika.",
      def: { src: "", fit: "cover", cap: "", bg: "#f9fafc" },
      f: [["src", "Soubor", "file"], ["fit", "Přizpůsobení", "sel", [["cover", "Vyplnit"], ["contain", "Vejít se"]]], ["cap", "Popisek", "text"], ["bg", "Pozadí", "color"]]
    },
    video: {
      ic: "video", t: "Video", d: "Smyčka videa bez zvuku.",
      def: { src: "", fit: "cover" },
      f: [["src", "Soubor", "file"], ["fit", "Přizpůsobení", "sel", [["cover", "Vyplnit"], ["contain", "Vejít se"]]]]
    },
    embed: {
      ic: "embed", t: "Web / stránka", d: "Vloží webovou stránku nebo přehrávač.",
      def: { url: "", nt: false, bg: "#26262c" },
      f: [["url", "Adresa", "text"], ["nt", "Zakázat dotyk", "check"], ["bg", "Pozadí", "color"]]
    },
    clock: {
      ic: "clock", t: "Hodiny", d: "Velký čas a datum.",
      def: { date: true, sec: false, bg: "#26262c" },
      f: [["date", "Zobrazit datum", "check"], ["sec", "Zobrazit sekundy", "check"], ["bg", "Pozadí", "color"]]
    },
    timeline: {
      ic: "timeline", t: "Seznam", d: "Řádky ve tvaru „čas | text“.",
      def: { items: "08:00 | Začátek vyučování\n12:00 | Oběd", bg: "#26262c" },
      f: [["items", "Řádky (čas | text)", "area"], ["bg", "Pozadí", "color"]]
    },
    count: {
      ic: "count", t: "Odpočet", d: "Počet dní do zvoleného data.",
      def: { label: "Zbývá", date: "2027-06-30", bg: "#3b1d3a" },
      f: [["label", "Popisek", "text"], ["date", "Datum", "date"], ["bg", "Pozadí", "color"]]
    },
    html: {
      ic: "html", t: "HTML", d: "Vlastní označení.",
      def: { code: '<div style="padding:4cqw;font-size:4cqw">Vlastní HTML</div>' },
      f: [["code", "HTML", "area"]]
    }
  };

  var S = { state: null, rev: -1, lists: [], media: [], scr: [], em: null, cur: 0, sli: 0, cell: "a", tab: "cell", dirty: false, fileField: null, auto: true, busy: false, again: false, atm: 0 };
  var GUIDE_KEY = "cs-editor-guide";
  var AUTO_KEY = "cs-editor-auto";
  var FIXU = { "/acko/": "/screens/dash/acko.html", "/extratouch/": "/screens/dash/extratouch.html" };
  var CLIP = null;
  var BC = window.BroadcastChannel ? new BroadcastChannel("screens") : null;
  var uid = function () { return Math.random().toString(36).slice(2, 8); };
  var PANELS = /^(acko|extratouch)$/;
  var PANEL_NAME = { acko: "Áčko", extratouch: "Extra touch" };

  function allModules() {
    var out = Object.assign({}, BASE);
    if (window.SCR_X && window.SCR_X.MOD) {
      Object.keys(window.SCR_X.MOD).forEach(function (k) { out[k] = window.SCR_X.MOD[k]; });
    }
    return out;
  }
  function moduleIcon(kind) {
    var m = allModules()[kind];
    return icon(m && m.ic && ICONS[m.ic] ? m.ic : (ICONS[kind] ? kind : "empty"));
  }

  function list() { return S.lists[S.cur]; }
  function defaultCell() {
    var s = slide();
    if (s && s.cells) {
      var keys = Object.keys(s.cells);
      if (keys.length) return keys[0];
    }
    return "a";
  }
  function slide() { var l = list(); return l && l.slides ? l.slides[S.sli] : null; }
  function cell() { var s = slide(); return s && s.cells ? s.cells[S.cell] : null; }

  /* ------------------------------------------------------------------------
     Vykreslení bloku
     ------------------------------------------------------------------------ */
  function cellHTML(c) {
    if (!c) return '<div class="empty">Vyberte blok vlevo</div>';
    if (window.SCR_X && typeof window.SCR_X.html === "function") {
      var x = window.SCR_X.html(c);
      if (x !== undefined) return x;
    }
    var d = c.d || {};
    var bg = "background:" + esc(d.bg || "#26262c");
    switch (c.k) {
      case "text":
        return '<div class="m" style="' + bg + '"><h4>' + esc(d.title) + "</h4><p>" + esc(d.body) + "</p></div>";
      case "image":
        return d.src
          ? '<figure class="m img" style="margin:0;background:' + esc(d.bg || "#f9fafc") + '">' +
              '<img src="' + esc(d.src) + '" style="object-fit:' + esc(d.fit || "cover") + '" alt="">' +
              (d.cap ? "<figcaption>" + esc(d.cap) + "</figcaption>" : "") + "</figure>"
          : '<div class="empty">Obrázek – vyberte soubor</div>';
      case "video":
        return d.src
          ? '<video src="' + esc(d.src) + '" autoplay muted loop playsinline style="width:100%;height:100%;object-fit:' + esc(d.fit || "cover") + ';background:#000"></video>'
          : '<div class="empty">Video – vyberte soubor</div>';
      case "embed":
        return d.url
          ? '<iframe src="' + esc(FIXU[d.url] || d.url) + '" style="border:0;width:100%;height:100%;background:#fff" tabindex="-1" title="" allow="autoplay"></iframe>'
          : '<div class="empty">Zadejte adresu stránky</div>';
      case "clock":
        return '<div class="m clock" style="' + bg + '"><div class="t" data-clk="' + (d.sec ? 1 : 0) + '"></div>' +
          (d.date !== false ? '<div class="d" data-dt></div>' : "") + "</div>";
      case "timeline":
        return '<div class="m tl" style="' + bg + '">' +
          String(d.items || "").split("\n").filter(Boolean).map(function (row) {
            var p = row.split("|");
            return "<div><b>" + esc((p[0] || "").trim()) + "</b><span>" + esc(p.slice(1).join("|").trim()) + "</span></div>";
          }).join("") + "</div>";
      case "count":
        return '<div class="m cd" style="' + bg + '"><div class="d">' + esc(d.label) + '</div><div class="t" data-cd="' + esc(d.date) + '"></div></div>';
      case "html":
        return '<iframe sandbox style="border:0;width:100%;height:100%;background:#26262c" srcdoc="' + esc(d.code) + '"></iframe>';
      default:
        return '<div class="empty">Neznámý blok: ' + esc(c.k) + "</div>";
    }
  }

  /* ------------------------------------------------------------------------
     Plátno ve skutečném rozlišení
     ------------------------------------------------------------------------ */
  function areasOf(layout) {
    var L = LAY[layout] || LAY.single, keys = [];
    L.a.forEach(function (r) { r.split(" ").forEach(function (k) { if (keys.indexOf(k) < 0) keys.push(k); }); });
    return keys;
  }
  function zoneStyle(p) {
    return "left:calc(" + p.x + "% + .6cqw);top:calc(" + p.y + "% + .6cqw);width:calc(" + p.w + "% - 1.2cqw);height:calc(" + p.h + "% - 1.2cqw)";
  }
  function setOf2(l) { return (l && l.set) || {}; }

  /* edit = true jen pro hlavní plátno (výběr buňky, úchyty zón) */
  function paint(stage, s, l, edit) {
    if (!stage) return;
    if (!s) { stage.innerHTML = ""; stage.style.display = "none"; return; }
    var port = (l.ori || "land") === "port";
    var lay = LAY[s.layout] ? s.layout : "single";
    var free = lay === "free";
    var panel = !!l.panel && PANEL_NAME[l.panel];
    var st = setOf2(l);
    stage.style.width = (port ? 1080 : 1920) + "px";
    stage.style.height = (port ? 1920 : 1080) + "px";
    stage.classList.toggle("is-free", free);
    stage.classList.toggle("is-panel", !!panel);
    stage.classList.toggle("is-port", port);
    stage.style.setProperty("--pr", st.main || "#ed6b06");

    var cellsHTML;
    if (free) {
      cellsHTML = Object.keys(s.cells || {}).map(function (k) {
        var pos = (s.pos || {})[k] || { x: 0, y: 0, w: 100, h: 100 };
        return '<div class="cell fz' + (edit && k === S.cell ? " is-sel" : "") + '" data-cell="' + esc(k) + '" style="' + zoneStyle(pos) + '">' +
          cellHTML(s.cells[k]) + (edit ? '<b class="rz" title="Změnit velikost"></b>' : "") + "</div>";
      }).join("");
    } else {
      cellsHTML = areasOf(lay).map(function (k) {
        return '<div class="cell' + (edit && k === S.cell ? " is-sel" : "") + '" data-cell="' + k + '" style="grid-area:' + k + '">' +
          cellHTML((s.cells || {})[k]) + "</div>";
      }).join("");
    }

    var L = LAY[lay];
    var gridCss = function () {
      var cols = L.a[0].split(" ").length;
      return "grid-template-areas:" + L.a.map(function (r) { return "'" + r + "'"; }).join(" ") +
        ";grid-template-columns:repeat(" + cols + ",1fr);grid-template-rows:" + (L.r || "repeat(" + L.a.length + ",1fr)");
    };

    if (panel && window.SCR_X && SCR_X.hd) {
      /* Áčko / Extra touch: hlavička (hodiny, počasí) + obsah + patička (kontakty) */
      stage.style.display = "flex";
      stage.style.flexDirection = "column";
      stage.style.gridTemplateAreas = "none"; stage.style.gridTemplateColumns = "none"; stage.style.gridTemplateRows = "none";
      stage.style.gap = "0"; stage.style.padding = "0";
      var inner = free ? "display:block;position:relative;background:#fff" : gridCss() + ";display:grid;gap:0;padding:0;background:#fff";
      stage.innerHTML = '<div class="pf-h">' + SCR_X.hd() + '</div><div class="pf-c" style="flex:1;min-height:0;' + inner + '">' + cellsHTML + '</div><div class="pf-f">' + SCR_X.ft() + "</div>";
    } else if (free) {
      stage.style.display = "block"; stage.style.position = "absolute";
      stage.style.flexDirection = ""; stage.style.gap = ""; stage.style.padding = "";
      stage.style.gridTemplateAreas = "none"; stage.style.gridTemplateColumns = "none"; stage.style.gridTemplateRows = "none";
      stage.innerHTML = cellsHTML;
    } else {
      stage.style.display = "grid"; stage.style.flexDirection = "";
      stage.style.gap = ""; stage.style.padding = "";
      stage.style.cssText += ";" + gridCss();
      stage.innerHTML = cellsHTML;
    }
    if (window.SCR_X && SCR_X.hydrate) { try { SCR_X.hydrate(stage); } catch (e) {} }
    tick(stage);
  }

  function scaleTo(stage, wrap, pad) {
    if (!stage || !wrap) return;
    var w = parseFloat(stage.style.width) || 1920;
    var h = parseFloat(stage.style.height) || 1080;
    var k = Math.min((wrap.clientWidth - (pad || 24)) / w, (wrap.clientHeight - (pad || 24)) / h);
    if (!isFinite(k) || k <= 0) k = 0.2;
    stage.style.transform = "translate(-50%,-50%) scale(" + k + ")";
  }

  function renderCanvas() {
    var stage = $("stage"), wrap = $("stage-wrap");
    paint(stage, slide(), list(), true);
    scaleTo(stage, wrap, 28);
    updateStageBadge();
  }

  function updateStageBadge() {
    var badge = $("stage-badge");
    var l = list(), s = slide();
    if (!badge) return;
    if (!s) { badge.hidden = true; return; }
    badge.hidden = false;
    var port = (l.ori || "land") === "port";
    badge.textContent = (port ? "1080 × 1920" : "1920 × 1080") + " · slide " + (S.sli + 1);
  }

  function tick(root) {
    var n = new Date();
    root = root || document;
    root.querySelectorAll("[data-clk]").forEach(function (e) {
      e.textContent = n.toLocaleTimeString("cs-CZ", {
        hour: "2-digit", minute: "2-digit",
        second: e.dataset.clk === "1" ? "2-digit" : undefined
      });
    });
    root.querySelectorAll("[data-dt]").forEach(function (e) {
      e.textContent = n.toLocaleDateString("cs-CZ", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
    });
    root.querySelectorAll("[data-cd]").forEach(function (e) {
      var t = new Date(e.dataset.cd + "T00:00:00") - n;
      e.textContent = isNaN(t) ? "—" : t <= 0 ? "Už je tu!" : Math.ceil(t / 864e5) + " dní";
    });
  }
  setInterval(function () { tick(document); }, 1000);

  /* ------------------------------------------------------------------------
     Panely
     ------------------------------------------------------------------------ */
  function renderPlaylists() {
    var box = $("pl-list");
    if (!box) return;
    box.innerHTML = S.lists.map(function (l, i) {
      var n = (l.slides || []).length;
      return '<button class="pl-item' + (i === S.cur ? " is-on" : "") + (l.pub ? "" : " is-hidden") + '" data-pl="' + i + '">' +
        '<i class="dot"></i><span>' + esc(l.name) + "</span><small>" + n + "</small></button>";
    }).join("") || '<p class="hint" style="padding:10px">Žádné smyčky.</p>';
  }

  function renderLib() {
    var box = $("mod-lib");
    if (!box) return;
    var q = (($("mod-q") || {}).value || "").toLowerCase();
    var mods = allModules();
    var html = Object.keys(mods).filter(function (k) {
      var m = mods[k];
      return !q || ((m.t || "") + " " + (m.d || "") + " " + k).toLowerCase().indexOf(q) >= 0;
    }).map(function (k) {
      var m = mods[k];
      return '<button class="mod-item" type="button" draggable="true" data-mod="' + esc(k) + '" title="' + esc(m.d || m.t || k) + '"><i>' +
        moduleIcon(k) + "</i><span><b>" + esc(m.t || k) + "</b><small>" + esc(m.d || "") + "</small></span></button>";
    }).join("");
    box.innerHTML = html || '<p class="hint" style="padding:10px">Nic nenalezeno.</p>';
  }

  function fmtT(t) { return t < 60 ? t + " s" : Math.floor(t / 60) + " min" + (t % 60 ? " " + (t % 60) + " s" : ""); }

  function thumbHTML(s) {
    var mods = allModules();
    var ic = function (c) { var m = c && mods[c.k]; return m && m.ic && ICONS[m.ic] ? icon(m.ic) : ""; };
    if (s.layout === "free") {
      return '<div class="tp is-free">' + Object.keys(s.cells || {}).map(function (k) {
        var p = (s.pos || {})[k] || { x: 0, y: 0, w: 20, h: 20 }, c = s.cells[k];
        return '<i class="fl" style="left:' + p.x + "%;top:" + p.y + "%;width:" + p.w + "%;height:" + p.h + "%;background:" + esc(c && c.d && c.d.bg ? c.d.bg : "#3a3a44") + '">' + ic(c) + "</i>";
      }).join("") + "</div>";
    }
    var L = LAY[s.layout] || LAY.single, cols = L.a[0].split(" ").length;
    var css = "grid-template-areas:" + L.a.map(function (r) { return "'" + r + "'"; }).join(" ") + ";grid-template-columns:repeat(" + cols + ",1fr);grid-template-rows:" + (L.r || "repeat(" + L.a.length + ",1fr)");
    return '<div class="tp" style="' + css + '">' + areasOf(s.layout).map(function (k) {
      var c = (s.cells || {})[k];
      return '<i class="' + (c ? "fl" : "") + '" style="grid-area:' + k + ";background:" + esc(c && c.d && c.d.bg ? c.d.bg : (c ? "#3a3a44" : "transparent")) + '">' + ic(c) + "</i>";
    }).join("") + "</div>";
  }

  function renderStrip() {
    var box = $("strip");
    var l = list();
    if (!box || !l) return;
    var slides = l.slides || [];
    box.innerHTML = slides.map(function (s, i) {
      return '<div class="slide-thumb' + (i === S.sli ? " is-on" : "") + (s.off ? " is-off" : "") + '" role="button" tabindex="0" draggable="true" data-slide="' + i + '" title="Slide ' + (i + 1) + (s.name ? " – " + esc(s.name) : "") + '">' +
        thumbHTML(s) + "<b>" + (i + 1) + "</b>" +
        '<span class="sflags">' + (s.off ? '<em title="Vypnutý – nehraje se">⏸</em>' : "") + (s.sch ? '<em title="Naplánované zobrazení">🕒</em>' : "") + "</span>" +
        '<span class="sq"><button type="button" data-q="dup" title="Duplikovat">⧉</button><button type="button" data-q="tog" title="' + (s.off ? "Zapnout" : "Vypnout") + '">' + (s.off ? "▶" : "⏸") + '</button><button type="button" data-q="del" title="Smazat">✕</button></span></div>';
    }).join("") + '<button class="add-slide" type="button" id="add-slide">' + icon("empty") + "<span>+ slide</span></button>";
    var on = slides.filter(function (x) { return !x.off; });
    var t = on.reduce(function (a, x) { return a + (+x.dur || 0); }, 0);
    var tot = $("tb-total");
    if (tot) tot.textContent = slides.length + " slidů · průchod " + fmtT(t) + (on.length < slides.length ? " · " + (slides.length - on.length) + " vypnuto" : "");
  }

  function layIcon(k) {
    var st = 'fill="none" stroke="currentColor" stroke-width="1.5"';
    if (k === "free") return '<svg class="li" viewBox="0 0 24 18" ' + st + ' stroke-linejoin="round"><rect x="1.5" y="1.5" width="13" height="9" rx="1.5"/><rect x="9.5" y="7.5" width="13" height="9" rx="1.5" stroke-dasharray="2.2 1.8"/></svg>';
    var L = LAY[k], rows = L.a.map(function (r) { return r.split(" "); }), nr = rows.length, nc = rows[0].length;
    var g = 1.6, W = 22, Hh = 16;
    var w = (L.r || "").split(" ").filter(Boolean).map(parseFloat);
    var wt = w.length === nr ? w : Array.apply(null, Array(nr)).map(function () { return 1; });
    var sm = wt.reduce(function (a, b) { return a + b; }, 0);
    var hs = wt.map(function (x) { return x / sm * (Hh - g * (nr - 1)); }), ys = [], y = 1;
    hs.forEach(function (h) { ys.push(y); y += h + g; });
    var cw = (W - g * (nc - 1)) / nc;
    var rc = areasOf(k).map(function (a) {
      var c0 = 9, c1 = -1, r0 = 9, r1 = -1;
      rows.forEach(function (r, ri) { r.forEach(function (n, ci) { if (n === a) { c0 = Math.min(c0, ci); c1 = Math.max(c1, ci); r0 = Math.min(r0, ri); r1 = Math.max(r1, ri); } }); });
      return '<rect x="' + (1 + c0 * (cw + g)).toFixed(2) + '" y="' + ys[r0].toFixed(2) + '" width="' + ((c1 - c0 + 1) * cw + (c1 - c0) * g).toFixed(2) + '" height="' + (ys[r1] + hs[r1] - ys[r0]).toFixed(2) + '" rx="1.4"/>';
    }).join("");
    return '<svg class="li" viewBox="0 0 24 18" ' + st + ">" + rc + "</svg>";
  }

  function renderToolbar() {
    var s = slide();
    var pick = $("lay-pick");
    if (pick) {
      pick.innerHTML = Object.keys(LAY).map(function (k) {
        return '<button type="button" data-lay="' + k + '" title="' + esc(LAY[k].t) + '" class="' + (s && (s.layout || "single") === k ? "is-on" : "") + '">' + layIcon(k) + "</button>";
      }).join("");
    }
    if (!s) return;
    var sel = $("layout");
    if (sel) sel.value = s.layout || "single";
    var d = $("dur");
    if (d) d.value = s.dur || 10;
    var on = $("slide-on");
    if (on) on.checked = !s.off;
  }

  /* přepnutí rozložení; z mřížky do volného rozložení se zachovají pozice */
  function setLayout(nl) {
    var sd = slide();
    if (!sd || !LAY[nl]) return;
    var cur = LAY[sd.layout] ? sd.layout : "single";
    if (nl === cur) return;
    sd.cells = sd.cells || {};
    if (nl === "free" && cur !== "free") {
      var L = LAY[cur], R = L.a.map(function (r) { return r.split(" "); }), rw = R.length, cl = R[0].length;
      sd.pos = {};
      areasOf(cur).forEach(function (k) {
        var x0 = 9, x1 = -1, y0 = 9, y1 = -1;
        R.forEach(function (r, y) { r.forEach(function (c, x) { if (c === k) { x0 = Math.min(x0, x); x1 = Math.max(x1, x); y0 = Math.min(y0, y); y1 = Math.max(y1, y); } }); });
        sd.pos[k] = { x: +(x0 / cl * 100).toFixed(1), y: +(y0 / rw * 100).toFixed(1), w: +((x1 - x0 + 1) / cl * 100).toFixed(1), h: +((y1 - y0 + 1) / rw * 100).toFixed(1) };
      });
      Object.keys(sd.cells).forEach(function (k) { if (!sd.pos[k] || !sd.cells[k]) delete sd.cells[k]; });
    } else if (nl !== "free" && cur === "free") {
      var ok = areasOf(nl);
      Object.keys(sd.cells).forEach(function (k) { if (ok.indexOf(k) < 0) delete sd.cells[k]; });
      delete sd.pos;
    }
    sd.layout = nl;
    ensureCells(sd);
    if (nl === "free") S.cell = Object.keys(sd.cells)[0] || "a";
    else if (areasOf(nl).indexOf(S.cell) < 0) S.cell = areasOf(nl)[0];
    markDirty(); renderAll();
  }

  function fieldRow(def, value) {
    var k = def[0], label = def[1], type = def[2], opts = def[3];
    var v = value == null ? "" : value;
    if (type === "check") {
      return '<label class="check" style="font-size:13px"><input type="checkbox" data-f="' + esc(k) + '"' +
        (v ? " checked" : "") + "> " + esc(label) + "</label>";
    }
    if (type === "color") {
      return '<div class="field"><label>' + esc(label) + '</label><div class="color-row">' +
        '<input type="color" data-f="' + esc(k) + '" value="' + esc(v || "#26262c") + '">' +
        '<input class="input" data-f="' + esc(k) + '" type="text" value="' + esc(v) + '" spellcheck="false"></div></div>';
    }
    if (type === "sel") {
      var options = (opts || []).map(function (o) {
        var val = Array.isArray(o) ? o[0] : o, lab = Array.isArray(o) ? o[1] : o;
        return '<option value="' + esc(val) + '"' + (String(val) === String(v) ? " selected" : "") + ">" + esc(lab) + "</option>";
      }).join("");
      return '<div class="field"><label>' + esc(label) + '</label><select class="select" data-f="' + esc(k) + '">' + options + "</select></div>";
    }
    if (type === "area") {
      return '<div class="field"><label>' + esc(label) + '</label><textarea class="textarea" data-f="' + esc(k) + '" rows="4">' + esc(v) + "</textarea></div>";
    }
    if (type === "file") {
      return '<div class="field"><label>' + esc(label) + '</label><div class="file-row">' +
        '<input class="input" data-f="' + esc(k) + '" type="text" value="' + esc(v) + '" placeholder="/screens/media/…">' +
        '<button class="btn is-sm" type="button" data-media="' + esc(k) + '">Vybrat</button></div></div>';
    }
    if (type === "date") {
      return '<div class="field"><label>' + esc(label) + '</label><input class="input" data-f="' + esc(k) + '" type="date" value="' + esc(v) + '"></div>';
    }
    if (type === "number") {
      return '<div class="field"><label>' + esc(label) + '</label><input class="input" data-f="' + esc(k) + '" type="number" value="' + esc(v) + '"></div>';
    }
    return '<div class="field"><label>' + esc(label) + '</label><input class="input" data-f="' + esc(k) + '" type="text" value="' + esc(v) + '"></div>';
  }


  /* ---------- nastavení smyčky ---------- */
  function defSet() {
    return {
      tpl: "Educo", tz: "Europe/Prague (CET)", pag: "Dole (nad footerem)", nav: "Vypnuto",
      clock: "Zobrazit", weather: "Zobrazit", lat: "49.1913", lon: "16.5849",
      main: "#ed6b06", acc: "#f29100", bg: "#e8edf4", tx: "#0f172a",
      foot: "Střední škola a vyšší odborná škola informatiky a financí Brno",
      footShow: "Zobrazit", ss: "Vypnuto", idle: "30", hide: "5"
    };
  }
  function setOf(l) {
    l.set = l.set || {};
    var d = defSet();
    Object.keys(d).forEach(function (k) { if (l.set[k] == null) l.set[k] = d[k]; });
    return l.set;
  }

  function selRow(label, key, value, options, hint) {
    var opts = options.map(function (o) {
      var val = Array.isArray(o) ? o[0] : o, lab = Array.isArray(o) ? o[1] : o;
      return '<option value="' + esc(val) + '"' + (String(val) === String(value) ? " selected" : "") + ">" + esc(lab) + "</option>";
    }).join("");
    return '<div class="field"><label>' + esc(label) + '</label><select class="select" data-plf="' + esc(key) + '">' + opts + "</select>" +
      (hint ? '<span class="hint">' + esc(hint) + "</span>" : "") + "</div>";
  }
  function textRow(label, key, value, type, hint) {
    return '<div class="field"><label>' + esc(label) + '</label><input class="input" data-plf="' + esc(key) + '" type="' +
      (type || "text") + '" value="' + esc(value == null ? "" : value) + '">' +
      (hint ? '<span class="hint">' + esc(hint) + "</span>" : "") + "</div>";
  }
  function colorRow(label, key, value) {
    return '<div class="field"><label>' + esc(label) + '</label><div class="color-row">' +
      '<input type="color" data-plf="' + esc(key) + '" value="' + esc(value || "#26262c") + '">' +
      '<input class="input" data-plf="' + esc(key) + '" type="text" value="' + esc(value) + '" spellcheck="false"></div></div>';
  }
  function areaRow(label, key, value) {
    return '<div class="field"><label>' + esc(label) + '</label><textarea class="textarea" data-plf="' + esc(key) + '" rows="2">' + esc(value || "") + "</textarea></div>";
  }

  function cellInspector(s) {
    var c = cell();
    var mods = allModules();
    var def = c && mods[c.k] ? mods[c.k] : null;
    var html = "<h3>Slide</h3>";
    html += '<div class="field"><label>Název (nepovinný)</label><input class="input" id="slide-name" type="text" value="' +
      esc(s.name || "") + '" placeholder="Slide ' + (S.sli + 1) + '"></div>';
    html += '<div class="row-2">' +
      '<div class="field"><label>Přechod</label><select class="select" id="slide-trn"><option value="Fade (postupné prolnutí)"' +
      ((s.trn || "").indexOf("Fade") === 0 ? " selected" : "") + '>Prolnutí</option><option value="Žádný"' +
      (s.trn === "Žádný" ? " selected" : "") + '>Žádný</option></select></div>' +
      '<div class="field"><label>Rychlost (ms)</label><input class="input" id="slide-spd" type="number" step="100" min="0" value="' +
      (+s.spd || 500) + '"></div></div>';

    var sc = s.sch || {};
    var dayNames = ["Po", "Út", "St", "Čt", "Pá", "So", "Ne"];
    html += '<div class="row-2"><button class="btn is-sm" type="button" id="dur-all" title="Nastaví dobu tohoto slidu všem slidům ve smyčce">Délka pro všechny</button>' +
      '<button class="btn is-sm" type="button" id="tpl-dash" title="Panel na výšku: loga, hodiny, počasí, galerie, kontakty">Šablona: dashboard</button></div>';
    html += '<details class="sch" id="sch-box"' + (s.sch ? " open" : "") + "><summary>Plánování zobrazení" + (s.sch ? " · aktivní" : "") + "</summary>" +
      '<div class="row-2"><div class="field"><label>Od data</label><input class="input" type="date" data-sch="from" value="' + esc(sc.from || "") + '"></div>' +
      '<div class="field"><label>Do data</label><input class="input" type="date" data-sch="to" value="' + esc(sc.to || "") + '"></div></div>' +
      '<div class="field"><label>Dny v týdnu (nic = každý den)</label><div class="days">' + dayNames.map(function (n, i) {
        return '<label><input type="checkbox" data-sch-day="' + (i + 1) + '"' + (sc.days && sc.days.indexOf(i + 1) >= 0 ? " checked" : "") + ">" + n + "</label>";
      }).join("") + "</div></div>" +
      '<div class="row-2"><div class="field"><label>Čas od</label><input class="input" type="time" data-sch="t1" value="' + esc(sc.t1 || "") + '"></div>' +
      '<div class="field"><label>Čas do</label><input class="input" type="time" data-sch="t2" value="' + esc(sc.t2 || "") + '"></div></div>' +
      '<button class="btn is-sm" type="button" id="sch-clear">Zrušit plán</button></details>';

    html += '<div class="divider"></div><h3>Vybraná ' + (s.layout === "free" ? "zóna" : "buňka " + esc(S.cell.toUpperCase())) + "</h3>";
    if (!c) {
      html += '<div class="help-note" style="margin:0"><b>Buňka je prázdná</b>Klikněte na blok v seznamu vlevo a vloží se sem.</div>';
    } else {
      html += '<div class="block-head"><i>' + moduleIcon(c.k) + "</i><b>" + esc(def ? def.t : c.k) +
        '</b><button class="btn is-sm is-ghost" type="button" id="clear-cell">Odebrat</button></div>';
      (def ? def.f : []).forEach(function (f) { html += fieldRow(f, (c.d || {})[f[0]]); });
      if (s.layout === "free") {
        var pos = (s.pos || {})[S.cell] || { x: 0, y: 0, w: 100, h: 100 };
        html += '<div class="divider"></div><h3>Umístění (% plochy)</h3><div class="row-2">' +
          [["x", "X"], ["y", "Y"], ["w", "Šířka"], ["h", "Výška"]].map(function (k) {
            return '<div class="field"><label>' + k[1] + '</label><input class="input" data-pos="' + k[0] +
              '" type="number" step="0.5" min="0" max="100" value="' + (+pos[k[0]] || 0) + '"></div>';
          }).join("") + '</div><div class="btn-row">' +
          '<button class="btn is-sm" type="button" data-al="w" title="Roztáhnout na celou šířku">↔ šířka</button>' +
          '<button class="btn is-sm" type="button" data-al="h" title="Roztáhnout na celou výšku">↕ výška</button>' +
          '<button class="btn is-sm" type="button" data-al="cx" title="Vystředit vodorovně">⇆ střed</button>' +
          '<button class="btn is-sm" type="button" data-al="cy" title="Vystředit svisle">⇅ střed</button>' +
          '<button class="btn is-sm" type="button" id="z-front">Do popředí</button>' +
          '<button class="btn is-sm" type="button" id="z-back">Do pozadí</button></div>';
      }
    }
    html += '<div class="btn-row" style="margin-top:4px"><button class="btn is-sm" type="button" id="cell-copy"' + (c ? "" : " disabled") + '>Kopírovat</button>' +
      '<button class="btn is-sm" type="button" id="cell-paste"' + (CLIP ? "" : " disabled") + ">Vložit</button></div>";
    return html;
  }

  function plistInspector() {
    var l = list();
    if (!l) return '<p class="hint">Vyberte smyčku vlevo.</p>';
    var st = setOf(l);
    var html = '<div class="field"><label>Název smyčky</label><input class="input" data-plf="name" type="text" value="' + esc(l.name) + '"></div>';
    html += '<div class="row-2">' +
      '<div class="field"><label>Publikováno</label><label class="switch"><input type="checkbox" data-plf="pub"' +
        (l.pub !== false ? " checked" : "") + '><span class="switch-track"></span><span>' + (l.pub !== false ? "ano" : "ne") + "</span></label></div>" +
      '<div class="field"><label>Orientace</label><select class="select" data-plf="ori"><option value="land"' +
        ((l.ori || "land") === "land" ? " selected" : "") + '>Na šířku (1920×1080)</option><option value="port"' +
        (l.ori === "port" ? " selected" : "") + '>Na výšku (1080×1920)</option></select></div></div>';
    html += '<div class="field"><label>Panel (hlavička a patička)</label><select class="select" data-plf="panel">' +
      '<option value=""' + (!l.panel ? " selected" : "") + '>Žádný – celá plocha</option>' +
      '<option value="acko"' + (l.panel === "acko" ? " selected" : "") + '>Áčko</option>' +
      '<option value="extratouch"' + (l.panel === "extratouch" ? " selected" : "") + '>Extra touch</option></select>' +
      '<span class="hint">Přidá hodiny, počasí a kontakty kolem obsahu slidů.</span></div>';
    html += '<div class="divider"></div><h3>Barvy</h3><div class="row-2">' +
      colorRow("Hlavní", "main", st.main) + colorRow("Akcent", "acc", st.acc) +
      colorRow("Pozadí", "bg", st.bg) + colorRow("Text", "tx", st.tx) + "</div>";
    html += '<div class="divider"></div><h3>Záhlaví a patička</h3>' +
      selRow("Hodiny + datum", "clock", st.clock, ["Zobrazit", "Skrýt"]) +
      selRow("Počasí", "weather", st.weather, ["Zobrazit", "Skrýt"]) +
      selRow("Patička", "footShow", st.footShow, ["Zobrazit", "Skrýt"]) +
      areaRow("Text patičky", "foot", st.foot);
    html += '<div class="divider"></div><h3>Funkce</h3>' +
      selRow("Paginace", "pag", st.pag, ["Dole (nad footerem)", "Nahoře", "Skrytá"]) +
      selRow("Tlačítka ‹ • ›", "nav", st.nav, ["Vypnuto", "Zapnuto"], "Dotykem se přepínají slidy.") +
      selRow("Spořič obrazovky", "ss", st.ss, ["Vypnuto", "Zapnuto"], "Po nečinnosti překryje obsah výzvou.") +
      '<div class="row-2">' +
      textRow("Spustit po (min)", "idle", st.idle, "number") +
      textRow("Skrýt po (min)", "hide", st.hide, "number") + "</div>";

    S.em = S.em || {};
    html += '<div class="divider"></div><h3>Nouzový režim</h3><p class="hint">Text, který se zobrazí na všech obrazovkách.</p>';
    html += '<div class="field"><label>Nadpis</label><input class="input" data-emf="title" type="text" value="' + esc(S.em.title || "") + '"></div>';
    html += '<div class="field"><label>Zpráva</label><textarea class="textarea" data-emf="msg" rows="2">' + esc(S.em.msg || "") + '</textarea></div>';
    html += '<div class="row-2">' +
      '<div class="field"><label>Nouzové číslo</label><input class="input" data-emf="num" type="text" value="' + esc(S.em.num || "") + '"></div>' +
      '<div class="field"><label>Kontaktní osoba</label><input class="input" data-emf="contact" type="text" value="' + esc(S.em.contact || "") + '"></div></div>';
    return html;
  }

  function renderInspector() {
    var box = $("inspector");
    if (!box) return;
    var s = slide();
    if (!s) { box.innerHTML = '<p class="hint">Vyberte smyčku vlevo.</p>'; return; }
    var tabs = '<div class="insp-tabs">' +
      '<button type="button" class="' + (S.tab === "cell" ? "is-on" : "") + '" data-tab="cell">Buňka</button>' +
      '<button type="button" class="' + (S.tab === "plist" ? "is-on" : "") + '" data-tab="plist">Smyčka</button></div>';
    box.innerHTML = tabs + '<div class="insp-body">' + (S.tab === "plist" ? plistInspector() : cellInspector(s)) + "</div>";
    bindInspector(s);
  }

  function bindInspector(s) {
    var box = $("inspector");
    if (!box) return;

    box.querySelectorAll("[data-tab]").forEach(function (b) {
      b.addEventListener("click", function () {
        S.tab = b.getAttribute("data-tab");
        renderInspector();
      });
    });

    /* pole smyčky */
    box.querySelectorAll("[data-plf]").forEach(function (el) {
      var key = el.getAttribute("data-plf");
      el.addEventListener(el.tagName === "SELECT" || el.type === "checkbox" || el.type === "color" ? "change" : "input", function () {
        var l = list();
        if (!l) return;
        if (key === "name") l.name = el.value || "Smyčka";
        else if (key === "pub") l.pub = el.checked;
        else if (key === "ori") { l.ori = el.value; }
        else if (key === "panel") { if (el.value) l.panel = el.value; else delete l.panel; }
        else {
          var st = setOf(l);
          st[key] = el.type === "checkbox" ? el.checked : (el.type === "number" ? +el.value : el.value);
        }
        markDirty();
        renderCanvas();
        renderStrip();
        renderPlaylists();
        if (el.type === "color") {
          box.querySelectorAll('[data-plf="' + key + '"]').forEach(function (o) { if (o !== el) o.value = el.value; });
        }
      });
    });

    /* nouzový režim */
    box.querySelectorAll("[data-emf]").forEach(function (el) {
      var key = el.getAttribute("data-emf");
      el.addEventListener("input", function () {
        S.em = S.em || {};
        S.em[key] = el.value;
        markDirty();
      });
    });

    var nm = $("slide-name");
    if (nm) nm.addEventListener("input", function () { s.name = nm.value; markDirty(); renderStrip(); });
    var trn = $("slide-trn");
    if (trn) trn.addEventListener("change", function () { s.trn = trn.value; markDirty(); });
    var spd = $("slide-spd");
    if (spd) spd.addEventListener("input", function () { s.spd = +spd.value || 0; markDirty(); });
    var clr = $("clear-cell");
    if (clr) clr.addEventListener("click", function () {
      if (s.cells) delete s.cells[S.cell];
      markDirty(); renderCanvas(); renderInspector(); renderStrip();
    });

    box.querySelectorAll("[data-f]").forEach(function (el) {
      var key = el.getAttribute("data-f");
      el.addEventListener(el.tagName === "SELECT" || el.type === "checkbox" || el.type === "color" ? "change" : "input", function () {
        var c2 = cell();
        if (!c2) return;
        c2.d = c2.d || {};
        c2.d[key] = el.type === "checkbox" ? el.checked : (el.type === "number" ? +el.value : el.value);
        markDirty();
        renderCanvas();
        renderStrip();
        if (el.type === "color") {
          box.querySelectorAll('[data-f="' + key + '"]').forEach(function (o) { if (o !== el) o.value = el.value; });
        }
      });
    });

    box.querySelectorAll("[data-pos]").forEach(function (el) {
      el.addEventListener("input", function () {
        s.pos = s.pos || {};
        s.pos[S.cell] = s.pos[S.cell] || { x: 0, y: 0, w: 100, h: 100 };
        s.pos[S.cell][el.getAttribute("data-pos")] = +el.value;
        markDirty(); renderCanvas();
      });
    });

    box.querySelectorAll("[data-media]").forEach(function (btn) {
      btn.addEventListener("click", function () { openMedia(btn.getAttribute("data-media")); });
    });

    /* plánování zobrazení slidu */
    var schBox = $("sch-box");
    function schSet() {
      var c = {
        from: (box.querySelector('[data-sch="from"]') || {}).value || "",
        to: (box.querySelector('[data-sch="to"]') || {}).value || "",
        days: [].slice.call(box.querySelectorAll("[data-sch-day]:checked")).map(function (x) { return +x.getAttribute("data-sch-day"); }),
        t1: (box.querySelector('[data-sch="t1"]') || {}).value || "",
        t2: (box.querySelector('[data-sch="t2"]') || {}).value || ""
      };
      if (c.from && c.to && c.from > c.to && window.csToast) csToast("Datum „od“ je po datu „do“ – slide se nikdy nezobrazí.", "warn");
      if (!c.from) delete c.from;
      if (!c.to) delete c.to;
      if (!c.days.length) delete c.days;
      if (!(c.t1 && c.t2)) { delete c.t1; delete c.t2; }
      if (Object.keys(c).length) s.sch = c; else delete s.sch;
      markDirty(); renderStrip();
      var sm = schBox && schBox.querySelector("summary");
      if (sm) sm.textContent = "Plánování zobrazení" + (s.sch ? " · aktivní" : "");
    }
    if (schBox) schBox.addEventListener("change", schSet);
    var sclr = $("sch-clear");
    if (sclr) sclr.addEventListener("click", function () { delete s.sch; markDirty(); renderAll(); });

    var durAll = $("dur-all");
    if (durAll) durAll.addEventListener("click", function () {
      var l = list(), d = s.dur || 10;
      (l.slides || []).forEach(function (x) { x.dur = d; });
      markDirty(); renderStrip();
      if (window.csToast) csToast("Doba " + d + " s nastavena všem slidům.", "ok");
    });
    var tpl = $("tpl-dash");
    if (tpl) tpl.addEventListener("click", function () {
      if (!confirm("Nahradit aktuální slide šablonou dashboard (na výšku)?")) return;
      applyDashTemplate();
    });

    var cc = $("cell-copy"); if (cc) cc.addEventListener("click", copyCell);
    var cp = $("cell-paste"); if (cp) cp.addEventListener("click", pasteCell);
    box.querySelectorAll("[data-al]").forEach(function (b) {
      b.addEventListener("click", function () {
        var p = s.pos && s.pos[S.cell];
        if (!p) return;
        var a = b.getAttribute("data-al");
        if (a === "w") { p.x = 0; p.w = 100; } else if (a === "h") { p.y = 0; p.h = 100; }
        else if (a === "cx") p.x = +((100 - p.w) / 2).toFixed(1);
        else p.y = +((100 - p.h) / 2).toFixed(1);
        markDirty(); renderCanvas(); renderInspector(); renderStrip();
      });
    });
    ["z-front", "z-back"].forEach(function (id) {
      var b = $(id);
      if (!b) return;
      b.addEventListener("click", function () {
        var c2 = s.cells[S.cell];
        if (!c2) return;
        var o = {};
        delete s.cells[S.cell];
        if (id === "z-back") o[S.cell] = c2;
        Object.keys(s.cells).forEach(function (k) { o[k] = s.cells[k]; });
        if (id === "z-front") o[S.cell] = c2;
        s.cells = o;
        markDirty(); renderCanvas();
      });
    });
  }

  /* ---------- kopírování / mazání bloků, šablona ---------- */
  function copyCell() {
    var sd = slide(), c = sd && sd.cells[S.cell];
    if (!c) { if (window.csToast) csToast("Vybraná buňka je prázdná.", "warn"); return; }
    CLIP = { c: JSON.parse(JSON.stringify(c)), p: sd.pos && sd.pos[S.cell] ? JSON.parse(JSON.stringify(sd.pos[S.cell])) : null };
    if (window.csToast) csToast("Blok zkopírován.", "ok");
    renderInspector();
  }
  function pasteCell() {
    if (!CLIP) { if (window.csToast) csToast("Schránka je prázdná – nejdřív blok zkopírujte.", "warn"); return; }
    var sd = slide();
    if (!sd) return;
    var c = JSON.parse(JSON.stringify(CLIP.c));
    sd.cells = sd.cells || {};
    if (sd.layout === "free") {
      var id = "z" + uid(), p = CLIP.p || { x: 10, y: 10, w: 40, h: 20 };
      sd.pos = sd.pos || {};
      sd.pos[id] = { x: Math.min(100 - p.w, p.x + 3), y: Math.min(100 - p.h, p.y + 3), w: p.w, h: p.h };
      sd.cells[id] = c; S.cell = id;
    } else sd.cells[S.cell] = c;
    markDirty(); renderCanvas(); renderInspector(); renderStrip();
  }
  function removeCell() {
    var sd = slide();
    if (!sd || !sd.cells[S.cell]) return;
    delete sd.cells[S.cell];
    if (sd.pos) delete sd.pos[S.cell];
    if (sd.layout === "free") S.cell = Object.keys(sd.cells)[0] || "a";
    markDirty(); renderCanvas(); renderInspector(); renderStrip();
  }
  function dupSlide() {
    var l = list(), s = slide();
    if (!l || !s) return;
    var copy = JSON.parse(JSON.stringify(s));
    copy.id = uid();
    l.slides.splice(S.sli + 1, 0, copy);
    S.sli++;
    markDirty(); renderAll();
  }
  function delSlide() {
    var l = list();
    if (!l || !(l.slides || []).length) return;
    if (l.slides.length > 1) { l.slides.splice(S.sli, 1); S.sli = Math.max(0, S.sli - 1); }
    else l.slides[0] = newSlide();
    S.cell = defaultCell();
    markDirty(); renderAll();
    if (window.csToast) csToast("Slide smazán – vrátíte ho tlačítkem Zpět.", "info");
  }
  function toggleSlide(i) {
    var l = list(), s = l && l.slides[i];
    if (!s) return;
    if (s.off) delete s.off; else s.off = true;
    markDirty(); renderAll();
  }
  function applyDashTemplate() {
    var sd = slide(), l = list();
    if (!sd) return;
    var z = function (x, y, w, h, k, d) { return { pos: { x: x, y: y, w: w, h: h }, c: { k: k, d: Object.assign({}, (allModules()[k] || {}).def || {}, d || {}) } }; };
    var Z = [z(0, 0, 100, 8, "logos"), z(0, 8, 50, 11, "dtime"), z(50, 8, 50, 11, "weather"), z(0, 19, 100, 67, "gallery"), z(0, 86, 100, 14, "contact")];
    Z = Z.filter(function (o) { return allModules()[o.c.k]; });
    sd.layout = "free"; sd.pos = {}; sd.cells = {};
    Z.forEach(function (o) { var id = "z" + uid(); sd.pos[id] = o.pos; sd.cells[id] = o.c; });
    S.cell = Object.keys(sd.cells)[0] || "a";
    l.ori = "port";
    markDirty(); renderAll();
  }
  function bindCounts() {
    var m = { screens: S.scr.length, loops: S.lists.length, media: S.media.length };
    document.querySelectorAll("[data-bind]").forEach(function (el) {
      var k = el.getAttribute("data-bind");
      if (m[k] != null) el.textContent = m[k];
    });
  }

  function loadUser() {
    fetch("/kiosk/api.php?resource=auth&op=me", { credentials: "include", cache: "no-store" })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (me) {
        if (!me || !me.logged_in) return;
        var email = me.email || "";
        var label = me.name || me.label || email.split("@")[0] || "Správce";
        var initials = label.replace(/[._-]+/g, " ").split(/\s+/).filter(Boolean).map(function (w) { return w[0]; }).join("").slice(0, 2).toUpperCase();
        document.querySelectorAll("[data-user-name]").forEach(function (el) { el.textContent = label; });
        document.querySelectorAll("[data-user-email]").forEach(function (el) { el.textContent = email; });
        document.querySelectorAll("[data-user-initial]").forEach(function (el) { el.textContent = initials; });
      })
      .catch(function () {});
  }

  function isPanelLoop(l) {
    return !!l && PANELS.test(l.id) && S.scr.some(function (x) { return x.id === l.id && x.pl === l.id; });
  }
  function renderBanner() {
    var b = $("panel-banner"), l = list();
    if (!b) return;
    var on = isPanelLoop(l);
    b.hidden = !on;
    if (!on) return;
    $("panel-banner-title").textContent = "Tato smyčka řídí panel " + PANEL_NAME[l.id];
    $("panel-banner-link").setAttribute("href", "panely.html?p=" + encodeURIComponent(l.id));
  }
  function renderAll() {
    bindCounts();
    renderPlaylists();
    renderBanner();
    renderToolbar();
    renderCanvas();
    renderStrip();
    renderInspector();
    updUR();
  }
  function remember() {
    var l = list();
    if (!l || !window.history || !history.replaceState) return;
    try { history.replaceState(null, "", "editor.html?pl=" + encodeURIComponent(l.id) + (PANELS.test(l.id) ? "&slides=1" : "")); } catch (e) {}
  }

  /* ------------------------------------------------------------------------
     Stav uložení
     ------------------------------------------------------------------------ */
  function setState(text, cls) {
    var el = $("save-state");
    if (!el) return;
    el.textContent = text;
    el.className = "save-state" + (cls ? " " + cls : "");
  }
  /* ---------- historie (zpět / znovu), po smyčkách ---------- */
  var H = { u: [], r: [], last: "", t: 0, tm: 0, skip: 0 };
  function snap() { var l = list(); return l ? JSON.stringify(l) : ""; }
  function updUR() {
    var u = $("undo"), r = $("redo");
    if (u) u.disabled = !H.u.length;
    if (r) r.disabled = !H.r.length;
  }
  function histReset() { clearTimeout(H.tm); H.u = []; H.r = []; H.last = snap(); H.t = 0; updUR(); }

  function markDirty() {
    if (!H.skip && H.last) {
      var n = Date.now();
      if (n - H.t > 700) { H.u.push(H.last); if (H.u.length > 80) H.u.shift(); H.r = []; }
      H.t = n;
      clearTimeout(H.tm);
      H.tm = setTimeout(function () { H.last = snap(); updUR(); }, 700);
    }
    S.dirty = true;
    if (S.auto) {
      setState("Ukládám…");
      clearTimeout(S.atm);
      S.atm = setTimeout(save, 900);
    } else {
      setState("Neuloženo", "is-dirty");
    }
    updUR();
  }

  function undo(redo) {
    var from = redo ? H.r : H.u, to = redo ? H.u : H.r;
    if (!from.length) { if (window.csToast) csToast(redo ? "Není co vrátit znovu." : "Není co vrátit zpět.", "info"); return; }
    to.push(snap());
    var o = JSON.parse(from.pop());
    var i = S.lists.findIndex(function (l) { return l.id === o.id; });
    if (i < 0) return;
    H.skip = 1;
    S.lists[i] = o;
    S.cur = i;
    if (S.sli >= o.slides.length) S.sli = Math.max(0, o.slides.length - 1);
    markDirty();
    H.skip = 0;
    clearTimeout(H.tm);
    H.last = snap();
    renderAll();
  }

  function save(manual) {
    if (!S.state) return;
    clearTimeout(S.atm);
    if (S.busy) { S.again = true; return; }
    S.busy = true;
    setState("Ukládám…");
    S.dirty = false;
    fetch(API + "?op=save", {
      method: "POST",
      credentials: "include",
      headers: Object.assign({ "Content-Type": "application/json" }, HDR),
      body: JSON.stringify({ base: S.rev, state: { lists: S.lists, media: S.media, em: S.em, scr: S.scr } })
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, j: j }; });
    }).then(function (res) {
      S.busy = false;
      if (res.ok) {
        S.rev = res.j.rev;
        if (BC) { try { BC.postMessage(1); } catch (e) {} }
        if (S.again) { S.again = false; S.dirty = true; save(); return; }
        if (!S.dirty) setState(S.auto ? "Autosave zapnut" : "Uloženo", "is-saved");
        if (manual === true && window.csToast) csToast("Uloženo. Obrazovky se změní do pár sekund.", "ok");
        return;
      }
      S.again = false;
      if (res.status === 409 && res.j.state) {
        S.dirty = false;
        adopt(res.j.state, res.j.rev);
        setState("Načteno znovu", "is-dirty");
        if (window.csToast) csToast("Někdo mezitím uložil změny – načteno znovu.", "warn", 5000);
        return;
      }
      S.dirty = true;
      if (res.status === 401) {
        setState("Přihlášení vypršelo", "is-dirty");
        if (window.csToast) csToast("Přihlášení vypršelo – přihlaste se znovu (editor.html se po přihlášení otevře sám).", "err", 6000);
        setTimeout(function () { location.replace("prihlaseni.html?next=editor.html"); }, 2500);
        return;
      }
      setState("Neuloženo", "is-dirty");
      if (window.csToast) csToast(res.j.error || "Uložení selhalo.", "err", 5000);
    }).catch(function () {
      S.busy = false; S.dirty = true;
      setState("Neuloženo", "is-dirty");
      if (window.csToast) csToast("Server neodpovídá – zkusím to znovu za 5 s.", "err", 5000);
      clearTimeout(S.atm);
      S.atm = setTimeout(function () { if (S.dirty && !S.busy) save(); }, 5000);
    });
  }

  function adopt(state, rev) {
    S.state = state;
    S.rev = rev == null ? S.rev : rev;
    S.lists = state.lists || [];
    S.lists.forEach(function (l) {
      l.slides = Array.isArray(l.slides) ? l.slides : [];
      if (!l.slides.length) l.slides.push(newSlide());
      l.slides.forEach(function (sd) { sd.cells = sd.cells || {}; });
    });
    S.media = state.media || [];
    S.scr = state.scr || [];
    S.em = state.em || { on: false, title: "NOUZOVÝ STAV", msg: "", num: "112", contact: "" };
    if (S.cur >= S.lists.length) S.cur = 0;
    if (S.sli >= (list() && list().slides ? list().slides.length : 0)) S.sli = 0;
    S.cell = defaultCell();
    histReset();
    renderAll();
  }

  /* ------------------------------------------------------------------------
     Slidy
     ------------------------------------------------------------------------ */
  function ensureCells(s) {
    var lay = LAY[s.layout] ? s.layout : "single";
    s.cells = s.cells || {};
    if (lay === "free") return;
    LAY[lay].a.forEach(function (row) {
      row.split(" ").forEach(function (k) { if (!s.cells[k]) s.cells[k] = null; });
    });
  }

  function newSlide(dur) {
    return { id: uid(), dur: dur || 10, layout: "single", cells: { a: { k: "text", d: JSON.parse(JSON.stringify(BASE.text.def)) } } };
  }
  function addSlide() {
    var l = list();
    if (!l) return;
    var cur = slide();
    l.slides = l.slides || [];
    l.slides.splice(S.sli + 1, 0, newSlide(cur && cur.dur));
    S.sli = S.sli + 1;
    S.cell = "a";
    markDirty();
    renderAll();
  }

  function move(dir) {
    var l = list();
    if (!l || !(l.slides || []).length) return;
    var i = S.sli + dir;
    if (i < 0 || i >= l.slides.length) return;
    var s = l.slides.splice(S.sli, 1)[0];
    l.slides.splice(i, 0, s);
    S.sli = i;
    markDirty();
    renderAll();
  }

  /* ------------------------------------------------------------------------
     Média
     ------------------------------------------------------------------------ */
  function openMedia(key) {
    S.fileField = key;
    $("media-modal").hidden = false;
    renderMediaGrid("");
    var s = $("media-search");
    if (s) { s.value = ""; s.focus(); }
  }
  function closeMedia() { var m = $("media-modal"); if (m) m.hidden = true; S.fileField = null; }

  function renderMediaGrid(q) {
    var grid = $("media-grid");
    if (!grid) return;
    var items = (S.media || []).filter(function (m) { return !q || String(m.name || "").toLowerCase().indexOf(q) >= 0; });
    grid.innerHTML = items.map(function (m) {
      var isImg = (m.type || /\.(png|jpe?g|webp|gif|svg)$/i.test(m.name || "")) === "image";
      return '<button type="button" data-src="' + esc(m.src) + '" title="' + esc(m.name) + '">' +
        (isImg ? '<img src="' + esc(m.src) + '" alt="" loading="lazy">' : "<span>" + esc(m.name) + "</span>") + "</button>";
    }).join("") || '<p class="hint">Knihovna je prázdná – nahrajte soubor.</p>';
  }

  function uploadFile(file) {
    var fd = new FormData();
    fd.append("file", file);
    $("media-note").textContent = "Nahrávám…";
    fetch(API + "?op=upload", { method: "POST", credentials: "include", headers: HDR, body: fd })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok) throw new Error(res.j.error || "Nahrání selhalo");
        var m = { id: Math.random().toString(36).slice(2, 10), name: file.name, size: file.size, src: res.j.url, type: res.j.type, pl: null };
        S.media.unshift(m);
        markDirty();
        renderMediaGrid("");
        $("media-note").textContent = "Nahráno.";
        pickMedia(m.src);
      })
      .catch(function (e) {
        $("media-note").textContent = e.message;
        if (window.csToast) csToast(e.message, "err");
      });
  }

  function pickMedia(src) {
    if (!S.fileField) return;
    var c = cell();
    var key = S.fileField;
    if (c) { c.d = c.d || {}; c.d[key] = src; markDirty(); renderCanvas(); renderStrip(); }
    closeMedia();
    var el = document.querySelector('#inspector [data-f="' + key + '"]');
    if (el) el.value = src;
  }

  /* ------------------------------------------------------------------------
     Náhled a nápověda
     ------------------------------------------------------------------------ */
  function openPreview() {
    var s = slide(), l = list();
    if (!s) { if (window.csToast) csToast("Nejdřív vyberte smyčku.", "warn"); return; }
    var modal = $("preview-modal");
    modal.hidden = false;
    paint($("pv-stage"), s, l, false);
    scaleTo($("pv-stage"), $("pv-wrap"), 32);

    var sc = (S.scr || []).filter(function (x) { return x.pl === (l && l.id); })[0];
    var live = $("pv-live");
    if (sc) { live.hidden = false; live.href = "/screens/" + encodeURIComponent(sc.id) + "/?pv=1"; }
    else { live.hidden = true; }
  }
  function closePreview() { var m = $("preview-modal"); if (m) m.hidden = true; }

  function openHelp() { var m = $("help-modal"); if (m) m.hidden = false; }
  function closeHelp() { var m = $("help-modal"); if (m) m.hidden = true; }

  /* ------------------------------------------------------------------------
     Události
     ------------------------------------------------------------------------ */
  function on(id, ev, fn) { var el = $(id); if (el) el.addEventListener(ev, fn); }

  function putCell(key, kind) {
    var sd = slide(), m = allModules()[kind];
    if (!sd || !m) return;
    sd.cells = sd.cells || {};
    if (kind === "empty") { delete sd.cells[key]; if (sd.pos) delete sd.pos[key]; }
    else sd.cells[key] = { k: kind, d: JSON.parse(JSON.stringify(m.def || {})) };
    S.cell = key;
    markDirty();
    renderCanvas(); renderInspector(); renderStrip();
  }
  function addZone(kind, at) {
    var sd = slide(), m = allModules()[kind];
    if (!sd || !m || kind === "empty") return;
    var id = "z" + uid();
    sd.pos = sd.pos || {};
    sd.pos[id] = at || { x: 10, y: 10, w: 40, h: 20 };
    sd.cells = sd.cells || {};
    sd.cells[id] = { k: kind, d: JSON.parse(JSON.stringify(m.def || {})) };
    S.cell = id;
    markDirty();
    renderCanvas(); renderInspector(); renderStrip();
  }
  function insertBlock(kind) {
    var sd = slide();
    if (!sd) return;
    if (sd.layout === "free") addZone(kind); else putCell(S.cell, kind);
  }
  function selectLoop(i) {
    S.cur = i; S.sli = 0; S.cell = defaultCell();
    histReset(); remember();
    renderAll();
  }
  function anyModalOpen() {
    return ["media-modal", "preview-modal", "help-modal"].some(function (id) { var m = $(id); return m && !m.hidden; });
  }

  function bind() {
    on("pl-list", "click", function (e) {
      var b = e.target.closest("[data-pl]");
      if (!b) return;
      selectLoop(+b.getAttribute("data-pl"));
    });

    /* knihovna bloků: klik = vložit, přetažení do buňky */
    on("mod-lib", "click", function (e) {
      var b = e.target.closest("[data-mod]");
      if (b) insertBlock(b.getAttribute("data-mod"));
    });
    on("mod-lib", "dragstart", function (e) {
      var b = e.target.closest("[data-mod]");
      if (!b) return;
      e.dataTransfer.setData("text/plain", "mod:" + b.getAttribute("data-mod"));
      e.dataTransfer.effectAllowed = "copy";
    });
    on("mod-q", "input", renderLib);

    /* plátno: výběr buňky, drop bloku, tažení a změna velikosti zón */
    on("stage", "click", function (e) {
      var c = e.target.closest("[data-cell]");
      if (!c) return;
      S.cell = c.getAttribute("data-cell");
      renderCanvas();
      renderInspector();
    });
    on("stage", "dragover", function (e) {
      var c = e.target.closest("[data-cell]"), sd = slide();
      if (c || (sd && sd.layout === "free")) {
        e.preventDefault();
        $("stage").querySelectorAll(".cell.is-over").forEach(function (x) { x.classList.remove("is-over"); });
        if (c) c.classList.add("is-over");
      }
    });
    on("stage", "dragleave", function (e) {
      var c = e.target.closest && e.target.closest("[data-cell]");
      if (c) c.classList.remove("is-over");
    });
    on("stage", "drop", function (e) {
      var raw = e.dataTransfer.getData("text/plain") || "";
      if (raw.indexOf("mod:") !== 0) return;
      var kind = raw.slice(4), sd = slide(), c = e.target.closest("[data-cell]");
      e.preventDefault();
      $("stage").querySelectorAll(".cell.is-over").forEach(function (x) { x.classList.remove("is-over"); });
      if (c) { putCell(c.getAttribute("data-cell"), kind); return; }
      if (sd && sd.layout === "free") {
        var st = $("stage"), cont = st.querySelector(".pf-c") || st, r = cont.getBoundingClientRect();
        addZone(kind, {
          x: Math.max(0, Math.min(60, Math.round((e.clientX - r.left) / r.width * 100))),
          y: Math.max(0, Math.min(80, Math.round((e.clientY - r.top) / r.height * 100))), w: 40, h: 20
        });
      }
    });
    on("stage", "pointerdown", function (e) {
      var z = e.target.closest(".cell.fz"), sd = slide();
      if (!z || !sd || sd.layout !== "free") return;
      var id = z.getAttribute("data-cell"), p = sd.pos && sd.pos[id];
      if (!p) return;
      var st = $("stage"), cont = st.querySelector(".pf-c") || st, r = cont.getBoundingClientRect();
      var rs = !!e.target.closest(".rz"), sx = e.clientX, sy = e.clientY, o = { x: p.x, y: p.y, w: p.w, h: p.h }, moved = false;
      S.cell = id;
      st.querySelectorAll(".cell.is-sel").forEach(function (x) { x.classList.remove("is-sel"); });
      z.classList.add("is-sel");
      var sn = function (v) { return Math.round(v * 2) / 2; };
      function mv(ev) {
        moved = true;
        var dx = (ev.clientX - sx) / r.width * 100, dy = (ev.clientY - sy) / r.height * 100;
        if (rs) {
          p.w = Math.max(4, Math.min(100 - p.x, sn(o.w + dx)));
          p.h = Math.max(3, Math.min(100 - p.y, sn(o.h + dy)));
        } else {
          p.x = Math.max(0, Math.min(100 - p.w, sn(o.x + dx)));
          p.y = Math.max(0, Math.min(100 - p.h, sn(o.y + dy)));
        }
        z.style.cssText = zoneStyle(p);
      }
      function up() {
        removeEventListener("pointermove", mv);
        removeEventListener("pointerup", up);
        removeEventListener("pointercancel", up);
        if (moved) markDirty();
        renderCanvas(); renderInspector(); renderStrip();
      }
      addEventListener("pointermove", mv);
      addEventListener("pointerup", up);
      addEventListener("pointercancel", up);
      e.preventDefault();
    });

    /* pás slidů: výběr, rychlé akce, přeřazení přetažením */
    var dragI = -1;
    on("strip", "click", function (e) {
      if (e.target.closest("#add-slide")) { addSlide(); return; }
      var t = e.target.closest("[data-slide]");
      if (!t) return;
      var i = +t.getAttribute("data-slide"), q = e.target.closest("[data-q]");
      S.sli = i; S.cell = defaultCell();
      if (q) {
        var a = q.getAttribute("data-q");
        if (a === "dup") dupSlide(); else if (a === "tog") toggleSlide(i); else if (a === "del") delSlide();
        return;
      }
      renderAll();
    });
    on("strip", "keydown", function (e) {
      if (e.key !== "Enter" && e.key !== " ") return;
      var t = e.target.closest && e.target.closest("[data-slide]");
      if (!t || e.target !== t) return;
      e.preventDefault();
      S.sli = +t.getAttribute("data-slide"); S.cell = defaultCell(); renderAll();
    });
    on("strip", "dragstart", function (e) {
      var t = e.target.closest("[data-slide]");
      if (!t) return;
      dragI = +t.getAttribute("data-slide");
      e.dataTransfer.setData("application/x-slide", String(dragI));
      e.dataTransfer.effectAllowed = "move";
    });
    on("strip", "dragover", function (e) {
      if (dragI < 0) return;
      var t = e.target.closest("[data-slide]");
      if (!t) return;
      e.preventDefault();
      $("strip").querySelectorAll(".slide-thumb.is-drop").forEach(function (x) { x.classList.remove("is-drop"); });
      t.classList.add("is-drop");
    });
    on("strip", "drop", function (e) {
      if (dragI < 0) return;
      e.preventDefault();
      var t = e.target.closest("[data-slide]"), l = list();
      if (t && l) {
        var j = +t.getAttribute("data-slide");
        if (j !== dragI) {
          var x = l.slides.splice(dragI, 1)[0];
          l.slides.splice(j, 0, x);
          S.sli = j;
          markDirty();
        }
      }
      dragI = -1;
      renderAll();
    });
    on("strip", "dragend", function () {
      dragI = -1;
      $("strip").querySelectorAll(".slide-thumb.is-drop").forEach(function (x) { x.classList.remove("is-drop"); });
    });

    on("lay-pick", "click", function (e) {
      var b = e.target.closest("[data-lay]");
      if (b) setLayout(b.getAttribute("data-lay"));
    });
    on("layout", "change", function () { setLayout(this.value); });
    on("dur", "input", function () {
      var s = slide();
      if (!s) return;
      s.dur = Math.max(2, +this.value || 10);
      markDirty(); renderStrip();
    });
    on("slide-on", "change", function () {
      var s = slide();
      if (!s) return;
      s.off = !this.checked;
      markDirty(); renderStrip();
    });
    on("move-left", "click", function () { move(-1); });
    on("move-right", "click", function () { move(1); });
    on("dup-slide", "click", dupSlide);
    on("del-slide", "click", function () { if (confirm("Smazat tento slide?")) delSlide(); });

    on("new-playlist", "click", function () {
      var name = prompt("Název nové smyčky:");
      if (!name || !name.trim()) return;
      var l = { id: "pl-" + uid(), name: name.trim(), pub: false, ori: "land", slides: [newSlide()] };
      S.lists.push(l);
      markDirty();
      selectLoop(S.lists.length - 1);
    });
    on("dup-playlist", "click", function () {
      var l = list();
      if (!l) return;
      var c = JSON.parse(JSON.stringify(l));
      c.id = "pl-" + uid(); c.name = l.name + " (kopie)"; c.pub = false; delete c.mig;
      c.slides.forEach(function (x) { x.id = uid(); });
      S.lists.push(c);
      markDirty();
      selectLoop(S.lists.length - 1);
    });
    on("del-playlist", "click", function () {
      var l = list();
      if (!l) return;
      if (S.scr.some(function (x) { return x.pl === l.id; })) {
        if (window.csToast) csToast("Smyčka právě hraje na obrazovce – nejdřív ji přepněte jinam (Obrazovky).", "warn", 5000);
        return;
      }
      if (S.lists.length < 2) { if (window.csToast) csToast("Musí zůstat aspoň jedna smyčka.", "warn"); return; }
      if (!confirm("Smazat smyčku „" + l.name + "“ včetně všech slidů?")) return;
      S.lists.splice(S.cur, 1);
      markDirty();
      selectLoop(Math.max(0, S.cur - 1));
    });

    on("save-btn", "click", function () { save(true); });
    on("auto", "change", function () {
      S.auto = this.checked;
      try { localStorage.setItem(AUTO_KEY, S.auto ? "1" : "0"); } catch (e) {}
      if (S.auto && S.dirty) markDirty(); else setState(S.dirty ? "Neuloženo" : (S.auto ? "Autosave zapnut" : "Uloženo"), S.dirty ? "is-dirty" : "is-saved");
    });
    on("undo", "click", function () { undo(false); });
    on("redo", "click", function () { undo(true); });
    on("preview-btn", "click", openPreview);
    on("pv-close", "click", closePreview);
    on("preview-modal", "click", function (e) { if (e.target === this) closePreview(); });
    on("pv-wrap", "click", function (e) { if (e.target === this) closePreview(); });
    on("help-btn", "click", openHelp);
    on("help-close", "click", closeHelp);
    on("help-modal", "click", function (e) { if (e.target === this) closeHelp(); });
    on("guide-close", "click", function () {
      var g = $("guide");
      if (g) g.hidden = true;
      try { localStorage.setItem(GUIDE_KEY, "1"); } catch (e) {}
    });

    on("media-close", "click", closeMedia);
    on("media-modal", "click", function (e) { if (e.target === this) closeMedia(); });
    on("media-grid", "click", function (e) {
      var b = e.target.closest("[data-src]");
      if (!b) return;
      pickMedia(b.getAttribute("data-src"));
    });
    on("media-search", "input", function () { renderMediaGrid(this.value.toLowerCase()); });
    on("media-upload", "click", function () { var f = $("media-file"); if (f) f.click(); });
    on("media-file", "change", function () { if (this.files && this.files[0]) uploadFile(this.files[0]); this.value = ""; });

    document.addEventListener("keydown", function (e) {
      var m = e.ctrlKey || e.metaKey, k = (e.key || "").toLowerCase();
      if (e.key === "Escape") { closePreview(); closeHelp(); closeMedia(); return; }
      if (m && k === "s") { e.preventDefault(); save(true); return; }
      var tg = e.target;
      if (/INPUT|TEXTAREA|SELECT/.test(tg.tagName) || tg.isContentEditable || anyModalOpen()) return;
      if (m && k === "z") { e.preventDefault(); undo(e.shiftKey); return; }
      if (m && k === "y") { e.preventDefault(); undo(true); return; }
      if (m && k === "d") { e.preventDefault(); dupSlide(); return; }
      if (m && k === "c" && !String(window.getSelection()).length) { e.preventDefault(); copyCell(); return; }
      if (m && k === "v") { e.preventDefault(); pasteCell(); return; }
      if (e.key === "Delete" || e.key === "Backspace") { e.preventDefault(); removeCell(); return; }
      var l = list();
      if (e.altKey && (e.key === "ArrowLeft" || e.key === "ArrowRight") && l) {
        e.preventDefault();
        var j = S.sli + (e.key === "ArrowLeft" ? -1 : 1);
        if (j >= 0 && j < l.slides.length) { S.sli = j; S.cell = defaultCell(); renderAll(); }
        return;
      }
      var sd = slide(), p = sd && sd.layout === "free" && sd.pos && sd.pos[S.cell];
      if (p && /^Arrow/.test(e.key)) {
        e.preventDefault();
        var step = e.shiftKey ? 2 : 0.5;
        var d = { ArrowLeft: ["x", -step], ArrowRight: ["x", step], ArrowUp: ["y", -step], ArrowDown: ["y", step] }[e.key];
        p[d[0]] = Math.max(0, Math.min(100 - (d[0] === "x" ? p.w : p.h), +(p[d[0]] + d[1]).toFixed(1)));
        markDirty();
        clearTimeout(window._edNudge);
        window._edNudge = setTimeout(function () { renderCanvas(); renderInspector(); renderStrip(); }, 120);
        var z = document.querySelector('#stage .cell[data-cell="' + S.cell + '"]');
        if (z) z.style.cssText = zoneStyle(p);
      }
    });
    window.addEventListener("resize", function () {
      scaleTo($("stage"), $("stage-wrap"), 28);
      if (!$("preview-modal").hidden) scaleTo($("pv-stage"), $("pv-wrap"), 32);
    });
    window.addEventListener("beforeunload", function (e) {
      if (!S.dirty && !S.busy) return;
      e.preventDefault();
      e.returnValue = "";
    });
  }

  /* ------------------------------------------------------------------------
     Start
     ------------------------------------------------------------------------ */
  function fillLayouts() {
    var sel = $("layout");
    if (!sel) return;
    sel.innerHTML = Object.keys(LAY).map(function (k) {
      return '<option value="' + k + '">' + LAY[k].t + "</option>";
    }).join("");
  }

  function boot() {
    fillLayouts();
    renderLib();
    loadUser();
    renderAll();
    bind();
    setState(S.auto ? "Autosave zapnut" : "Uloženo", "is-saved");
    try { if (localStorage.getItem(GUIDE_KEY) === "1") { var g = $("guide"); if (g) g.hidden = true; } } catch (e) {}
  }

  /* ?pl=<id smyčky> nebo ?s=<id obrazovky>; panel Áčko / Extra touch se otevře ve vlastním editoru (panely.html) */
  function pickFromUrl() {
    var q = new URLSearchParams(location.search);
    var id = q.get("pl"), sid = q.get("s"), forceSlides = q.get("slides") === "1";
    if (!id && sid) {
      var sc = S.scr.filter(function (x) { return x.id === sid; })[0];
      if (sc) {
        if (PANELS.test(sc.id) && sc.pl === sc.id && !forceSlides) { location.replace("panely.html?p=" + encodeURIComponent(sc.id)); return true; }
        id = sc.pl;
      }
    }
    if (!id) return false;
    var i = S.lists.findIndex(function (l) { return l.id === id; });
    if (i < 0) {
      if (window.csToast) csToast("Smyčka „" + id + "“ neexistuje – vyberte jinou vlevo.", "warn", 5000);
      return false;
    }
    if (isPanelLoop(S.lists[i]) && !forceSlides) { location.replace("panely.html?p=" + encodeURIComponent(S.lists[i].id)); return true; }
    S.cur = i; S.sli = 0; S.cell = defaultCell();
    return false;
  }

  try { S.auto = localStorage.getItem(AUTO_KEY) !== "0"; } catch (e) {}
  var autoBox = $("auto");
  if (autoBox) autoBox.checked = S.auto;

  fetch(API + "?op=state", { headers: HDR, credentials: "include", cache: "no-store" })
    .then(function (r) {
      if (r.status === 401) { location.replace("prihlaseni.html?next=editor.html"); throw new Error("auth"); }
      if (!r.ok) throw new Error("HTTP " + r.status);
      return r.json();
    })
    .then(function (j) {
      if (!j || !j.state) throw new Error("empty");
      S.state = j.state; S.rev = j.rev;
      S.lists = j.state.lists || []; S.scr = j.state.scr || [];
      if (pickFromUrl()) throw new Error("redirect");
      adopt(j.state, j.rev);
      boot();
      remember();
    })
    .catch(function (e) {
      if (e && (e.message === "auth" || e.message === "redirect")) return;
      setState("Nepodařilo se načíst", "is-dirty");
      var st = $("stage");
      if (st) st.innerHTML = '<div class="empty" style="grid-column:1/-1;color:#8d8d99">Data se nepodařilo načíst (' + esc(e && e.message) + '). Obnovte stránku nebo se přihlaste znovu.</div>';
      if (window.console) console.error("editor:", e);
    });
})();
