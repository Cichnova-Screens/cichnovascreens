/* ==========================================================================
   Editor – drobná vylepšení po načtení původní administrace:
   odkaz zpět do nové administrace a výchozí otevření editoru.
   ========================================================================== */
(function () {
  "use strict";

  function addBackLink() {
    var side = document.querySelector(".side");
    if (!side || side.querySelector(".cs-back")) return;
    var link = document.createElement("a");
    link.className = "cs-back";
    link.href = "/admin/";
    link.innerHTML =
      '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>' +
      "<span>Zpět do administrace</span>";
    var logo = side.querySelector(".logo");
    if (logo && logo.nextSibling) side.insertBefore(link, logo.nextSibling);
    else side.insertBefore(link, side.firstChild);
  }

  function openEditorByDefault() {
    var hash = location.hash.replace("#", "");
    if (!hash || hash === "dashboard") {
      // editor je hlavní důvod, proč sem uživatel chodí
      if (location.hash !== "#editor") location.replace("#editor");
    }
  }

  function boot() {
    addBackLink();
    openEditorByDefault();
    document.body.classList.add("cs-editor-page");
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();

  // při každé změně pohledu znovu doplníme odkaz (SPA překresluje sidebar)
  window.addEventListener("hashchange", addBackLink);
})();
