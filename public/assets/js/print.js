// ==========================================
// HIMS — Print helper: scoped preview-card printing
// Keeps Export labels until post-defense, plain-card style
// ==========================================
(function () {
  "use strict";

  function collectStyles() {
    var css = "";
    document.querySelectorAll('link[rel="stylesheet"], style').forEach(function (el) {
      if (el.tagName === "LINK" && el.href) {
        css += '@import url("' + el.href + '");\n';
      } else if (el.tagName === "STYLE") {
        css += el.textContent + "\n";
      }
    });
    return css;
  }

  function printSection(selector) {
    var src = document.querySelector(selector);
    if (!src) {
      // No scoped target — fallback to full page (existing behavior) but with clean shell
      document.body.classList.add("print-mode-active");
      // If no explicit printable was marked, treat whole page-content as printable so hiding doesn't blank everything
      var pc = document.querySelector(".page-content");
      if (pc) pc.classList.add("printable");
      window.print();
      setTimeout(function () {
        document.body.classList.remove("print-mode-active");
        if (pc) pc.classList.remove("printable");
      }, 800);
      return;
    }

    var html = src.outerHTML;
    var styles = collectStyles();

    var iframe = document.createElement("iframe");
    iframe.style.cssText = "position:fixed;left:-9999px;top:-9999px;width:0;height:0;border:0;visibility:hidden;";
    iframe.setAttribute("aria-hidden", "true");
    document.body.appendChild(iframe);

    var doc = iframe.contentDocument || iframe.contentWindow.document;
    doc.open();
    doc.write('<!doctype html><html><head><meta charset="utf-8">');
    doc.write('<meta name="viewport" content="width=device-width,initial-scale=1">');
    doc.write('<style>' + styles + '</style>');
    // Minimal print overrides inside iframe: plain card, no shell
    doc.write('<style>@page{margin:12mm;size:A4} body{margin:0;padding:16px;background:#fff;font-family:Poppins,system-ui,sans-serif} .printable{box-shadow:none!important;border:none!important}</style>');
    doc.write('</head><body>');
    doc.write(html);
    doc.write('</body></html>');
    doc.close();

    // Let fonts/images settle, then print
    setTimeout(function () {
      try {
        var win = iframe.contentWindow;
        win.focus();
        win.print();
      } catch (e) {
        window.print();
      }
      setTimeout(function () { if (iframe.parentNode) iframe.parentNode.removeChild(iframe); }, 1200);
    }, 450);
  }

  // Expose
  window.HIMS = window.HIMS || {};
  window.HIMS.printSection = printSection;

  // Delegate: any button with data-print-target uses scoped print
  document.addEventListener("click", function (e) {
    var btn = e.target.closest("[data-print-target]");
    if (!btn) return;
    // Allow Bootstrap/modal triggers to still work if they also have data-bs-toggle
    if (btn.hasAttribute("data-bs-toggle") && !btn.getAttribute("data-print-target")) return;
    var sel = btn.getAttribute("data-print-target");
    if (!sel) return;
    e.preventDefault();
    e.stopPropagation();
    // Mark as handled so app.js global doesn't also fire window.print
    btn.setAttribute("data-no-global-action", "");
    printSection(sel);
    if (window.HIMS && typeof window.HIMS.toast === "function") {
      // Plain card: no extra toast, keep Export label until post-defense
    }
  });
})();
