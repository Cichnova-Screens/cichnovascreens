/* ==========================================================================
   Ukázková data pro režim bez připojeného API.
   Struktura záměrně odpovídá tomu, co vrací /screens/api.php?op=state,
   takže po přihlášení stačí stejné komponenty – jen se naplní živými daty.
   ========================================================================== */
(function () {
  "use strict";

  function poster(title, from, to) {
    var svg =
      '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="400">' +
      '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">' +
      '<stop offset="0" stop-color="' + from + '"/><stop offset="1" stop-color="' + to + '"/>' +
      "</linearGradient></defs>" +
      '<rect width="640" height="400" fill="url(#g)"/>' +
      '<circle cx="540" cy="80" r="120" fill="#ffffff" opacity=".12"/>' +
      '<circle cx="90" cy="330" r="90" fill="#ffffff" opacity=".10"/>' +
      '<text x="40" y="200" font-family="Inter,Segoe UI,sans-serif" font-size="40" font-weight="700" fill="#ffffff">' +
      title +
      "</text>" +
      '<text x="42" y="238" font-family="Inter,Segoe UI,sans-serif" font-size="19" fill="#ffffff" opacity=".8">' +
      "Čichnova Brno · ukázkový obsah" +
      "</text></svg>";
    return "data:image/svg+xml;charset=utf-8," + encodeURIComponent(svg);
  }

  function slides(count, dur) {
    var out = [];
    for (var i = 0; i < count; i++) out.push({ off: false, dur: dur || 12 });
    return out;
  }


  function demoCell(k, d) { return { k: k, d: d }; }

  var DEMO_SLIDES = {
    acko: [{ layout: "header-content", cells: { a: demoCell("logos", { a: "/logo.jpg", t: "Áčko", bg: "#ffffff" }), b: demoCell("text", { title: "Dnes ve škole", body: "Program dne", bg: "#26262c" }) } }],
    extratouch: [{ layout: "2x2-grid", cells: {
      a: demoCell("clock", { date: true, bg: "#26262c" }),
      b: demoCell("text", { title: "Aktuality", body: "Novinky ze školy", bg: "#12163a" }),
      c: demoCell("weather", { label: "Brno", bg: "#0f3a5c" }),
      d: demoCell("image", { src: "", bg: "#f9fafc" }) } }],
    infocentrum: [{ layout: "single", cells: { a: demoCell("embed", { url: "/tv-infocentrum/", bg: "#26262c" }) } }],
    vratnice: [{ layout: "single", cells: { a: demoCell("embed", { url: "/tv-vratnice/", bg: "#26262c" }) } }],
    domovmladeze: [{ layout: "single", cells: { a: demoCell("embed", { url: "/tv-domovmladeze/", bg: "#26262c" }) } }],
    kiosk: [{ layout: "2col-banner", cells: {
      a: demoCell("text", { title: "Vítejte", body: "Kiosek iNavi", bg: "#12163a" }),
      b: demoCell("clock", { date: true, bg: "#12163a" }),
      c: demoCell("marquee", { text: "Střední škola a VOŠ informatiky a financí Brno", bg: "#ed6b06" }) } }],
    letak: [{ layout: "single", cells: { a: demoCell("image", { src: "", bg: "#f9fafc" }) } }],
    hitparada: [{ layout: "2-row", cells: { a: demoCell("text", { title: "HitParáda", body: "Hlasování", bg: "#3b1d3a" }), b: demoCell("count", { label: "Do konce", date: "2027-06-30", bg: "#26262c" }) } }]
  };
  window.CS_DEMO = {
    rev: 0,
    state: {
      lists: [
        { id: "acko", name: "Áčko", pub: true, ori: "port", panel: "acko", slides: DEMO_SLIDES.acko },
        { id: "extratouch", name: "Extra touch", pub: true, ori: "port", panel: "extratouch", slides: DEMO_SLIDES.extratouch },
        { id: "infocentrum", name: "Infocentrum", pub: true, ori: "land", slides: DEMO_SLIDES.infocentrum },
        { id: "vratnice", name: "Vrátnice", pub: true, ori: "land", slides: DEMO_SLIDES.vratnice },
        { id: "domovmladeze", name: "Domov mládeže", pub: true, ori: "land", slides: DEMO_SLIDES.domovmladeze },
        { id: "kiosk", name: "Kiosek iNavi", pub: true, ori: "land", slides: DEMO_SLIDES.kiosk },
        { id: "letak", name: "Leták – den otevřených dveří", pub: false, ori: "land", slides: DEMO_SLIDES.letak },
        { id: "hitparada", name: "HitParáda", pub: false, ori: "land", slides: DEMO_SLIDES.hitparada }
      ],
      media: [
        { id: "m1", name: "plakat-dod-2027.png", size: 842000, src: poster("Den otevřených dveří", "#ed6b06", "#b34c03"), type: "image", pl: "letak" },
        { id: "m2", name: "kyber-bezpecnost.png", size: 512000, src: poster("Kyberbezpečnost", "#0f172a", "#00a0dd"), type: "image", pl: "infocentrum" },
        { id: "m3", name: "obory-2027.png", size: 934000, src: poster("Studijní obory", "#7c3aed", "#ec4899"), type: "image", pl: "acko" },
        { id: "m4", name: "rozvrh-zmeny.png", size: 204000, src: poster("Rozvrh a změny", "#16a34a", "#84cc16"), type: "image", pl: "vratnice" },
        { id: "m5", name: "menu-jidelna.png", size: 188000, src: poster("Jídelna – menu", "#f59e0b", "#ef4444"), type: "image", pl: "domovmladeze" },
        { id: "m6", name: "logo-cichnova.png", size: 96000, src: poster("Čichnova Brno", "#1d2939", "#475467"), type: "image", pl: null },
        { id: "m7", name: "promo-skola.mp4", size: 18400000, src: "", type: "video", pl: "extratouch" },
        { id: "m8", name: "skolni-rad-2027.pdf", size: 640000, src: "", type: "doc", pl: "kiosk" }
      ],
      em: {
        on: false,
        title: "Nouzový režim",
        msg: "Zobrazení bylo přerušeno. Postupujte podle pokynů školy.",
        num: "541 123 111",
        contact: "Sekretariát školy"
      },
      scr: [
        { id: "acko", name: "Áčko", type: "tv", ori: "port", pl: "acko", nt: true },
        { id: "extratouch", name: "Extra touch", type: "tv", ori: "port", pl: "extratouch", nt: true },
        { id: "infocentrum", name: "Infocentrum", type: "tv", ori: "land", pl: "infocentrum", nt: false },
        { id: "vratnice", name: "Vrátnice", type: "tv", ori: "land", pl: "vratnice", nt: false },
        { id: "domovmladeze", name: "Domov mládeže", type: "tv", ori: "land", pl: "domovmladeze", nt: false },
        { id: "inavi", name: "Kiosek iNavi", type: "kiosk", ori: "land", pl: "kiosk", nt: true }
      ],
      // ukázkové účty (v režimu API je nahradí odpověď /kiosk/api.php?resource=users)
      users: [
        { id: 1, email: "prochazka@cichnovabrno.cz", role: "superadmin", devices: [] },
        { id: 2, email: "kolarova@cichnovabrno.cz", role: "admin", devices: ["vratnice", "infocentrum"] },
        { id: 3, email: "vavra@cichnovabrno.cz", role: "editor", devices: ["infocentrum"] },
        { id: 4, email: "horakova@cichnovabrno.cz", role: "editor", devices: ["domovmladeze"] },
        { id: 5, email: "cerny@cichnovabrno.cz", role: "editor", devices: [] }
      ],
      // stavy obrazovek (v režimu API je dodává op=poll)
      status: {
        acko: { screen: "online", slide: 2 },
        extratouch: { screen: "online", slide: 0 },
        infocentrum: { screen: "online", slide: 5 },
        vratnice: { screen: "offline" },
        domovmladeze: { screen: "online", slide: 3 },
        inavi: { screen: "offline" }
      }
    }
  };
})();
