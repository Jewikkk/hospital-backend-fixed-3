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

  function escapeHtml(s) {
    return String(s == null ? "" : s).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;");
  }

  function resolvePrintMeta(btn, src) {
    var cfg = window.HIMS_PRINT_CONFIG || {};
    // Official titles per selector / data-print-title attribute
    var titleMap = {
      "#lab-preview-card": "LABORATORY RESULT REPORT",
      "#rx-preview-card": "PRESCRIPTION ORDER",
      "#mh-printable": "MEDICAL HISTORY SUMMARY",
      "#pr-printable": "PATIENT MEDICAL RECORD",
      "#bill-summary-printable": "BILLING INVOICE SUMMARY",
      "#pay-details-printable": "PAYMENT RECEIPT",
      "#rc-details-printable": "OFFICIAL RECEIPT",
      "#dc-details-printable": "DISCHARGE CLEARANCE REPORT",
      "#ledger-printable": "PATIENT LEDGER",
      "#soa-printable": "STATEMENT OF ACCOUNT",
      "#al-table-printable": "ACTIVITY LOG REPORT"
    };
    var selector = btn ? btn.getAttribute("data-print-target") : "";
    var title = (btn && btn.getAttribute("data-print-title")) || (selector && titleMap[selector]) || (src && src.getAttribute("data-print-title")) || "HOSPITAL REPORT";
    // Try to extract doc/request number from src if present
    var docNo = "";
    try {
      var rn = src ? src.querySelector("[id*='request-no'],[id*='rx-no'],[id*='receipt-no'],.bill-fact-value") : null;
      // also check for invoice_no / receipt_no text near top
      var txt = src ? (src.textContent || "") : "";
      // keep short: first match like LR-xxx, RX-xxx, RC-xxx, INV-xxx
      var m = txt.match(/(?:LR-|RX-|INV-|RC-|R-|P-|ADM-)[A-Z0-9\-]+/);
      if (m) docNo = m[0];
    } catch (e) {}
    return { cfg: cfg, title: title, docNo: docNo };
  }

  function buildLetterhead(meta) {
    var c = meta.cfg;
    var logo = c.logoUrl || c.logo || "";
    var name = c.hospital_name || "CITY CARE HOSPITAL";
    var addr = c.hospital_address || "123 Healthcare Ave., Medical City, PH 1000";
    var phone = c.hospital_phone || "(02) 8123-4567";
    var email = c.hospital_email || "info@citycare.ph";
    var tin = c.hospital_tin || c.tin || "000-123-456-000";
    var phil = c.hospital_philhealth_no || c.philhealth || "";
    var doh = c.hospital_doh_license_no || c.doh || "";
    var legal = "TIN: " + escapeHtml(tin);
    if (phil) legal += " &nbsp;|&nbsp; PhilHealth: " + escapeHtml(phil);
    if (doh) legal += " &nbsp;|&nbsp; DOH License: " + escapeHtml(doh);
    var logoImg = logo
      ? '<img src="' + escapeHtml(logo) + '" alt="Hospital Logo" onerror="this.style.display=\'none\'">'
      : '<div style="width:52px;height:52px;border-radius:8px;background:#0AA66A;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:18px;flex-shrink:0;">CC</div>';
    return ''
      + '<div class="print-letterhead">'
      + logoImg
      + '<div class="lh-text">'
      +   '<h1 class="lh-hospital">' + escapeHtml(name) + '</h1>'
      +   '<p class="lh-sub">' + escapeHtml(addr) + ' &nbsp;|&nbsp; Tel: ' + escapeHtml(phone) + ' &nbsp;|&nbsp; ' + escapeHtml(email) + '</p>'
      +   '<p class="lh-legal">' + legal + '</p>'
      + '</div>'
      + '</div>';
  }

  function buildMetaBar(meta) {
    var c = meta.cfg;
    var now = new Date();
    var pad = function(n){ return String(n).padStart(2,"0"); };
    var printedAt = now.toLocaleString("en-PH", { timeZone: "Asia/Manila", year:"numeric", month:"long", day:"numeric", hour:"2-digit", minute:"2-digit", hour12:true }) + " (Asia/Manila)";
    var by = c.printedBy || c.user_name || "";
    var role = c.printedByRole ? " — " + escapeHtml(c.printedByRole) : "";
    var ver = c.app_version ? "HIMS " + escapeHtml(c.app_version) : "";
    var left = by ? "Printed by: <strong>" + escapeHtml(by) + "</strong>" + role : "Printed: <strong>" + escapeHtml(printedAt) + "</strong>";
    var right = escapeHtml(printedAt);
    if (by) left += ' <span style="color:#64748b;">|</span> ' + escapeHtml(printedAt);
    else right = ver;
    var doc = meta.docNo ? "Document: <strong>" + escapeHtml(meta.docNo) + "</strong>" : ver;
    return '<div class="print-meta-bar"><span>' + left + '</span><span>' + doc + '</span></div>';
  }

  function buildDocTitle(meta) {
    return '<div class="print-doc-title-wrap"><div class="print-doc-title">' + escapeHtml(meta.title) + '</div></div>';
  }

  function buildFooter(meta) {
    var c = meta.cfg;
    // Try to pull prepared/verified names from the printed card if present (typed signatures)
    // Fallback to printedBy / generic roles
    var src = document.querySelector(meta.selector || "");
    var prepared = "";
    var verified = "";
    try {
      if (src) {
        // Look for sign-off persons inside the card (lab signoff, etc.)
        var names = [];
        src.querySelectorAll(".lab-signoff-person h6, .cd-card-body strong, .rc-received-from-name, .pay-patient-block h6").forEach(function(el){
          var t = (el.textContent||"").trim();
          if (t && t !== "—" && t !== "-" && names.indexOf(t)===-1) names.push(t);
        });
        if (names[0]) prepared = names[0];
        if (names[1]) verified = names[1];
      }
    } catch(e){}
    if (!prepared) prepared = c.printedBy || "Authorized Personnel";
    if (!verified) verified = c.verifiedBy || "Attending Physician / Finance Officer";
    return ''
      + '<div class="print-footer">'
      +   '<div class="pf-col"><div class="pf-label">Prepared / Released By</div><div class="pf-line">' + escapeHtml(prepared) + '</div><div class="pf-sub">Medical Technologist / Billing Officer</div></div>'
      +   '<div class="pf-col"><div class="pf-label">Verified / Approved By</div><div class="pf-line">' + escapeHtml(verified) + '</div><div class="pf-sub">Pathologist / Attending Physician</div></div>'
      + '</div>'
      + '<div class="print-footer-note">'
      +   'This is a system-generated document from HIMS. No wet signature required if validated electronically. &nbsp;|&nbsp; '
      +   'Document ID: ' + escapeHtml(meta.docNo || (meta.title.replace(/\s+/g,"-").toLowerCase() + "-" + Date.now())) + ' &nbsp;|&nbsp; '
      +   'Page 1 of 1 &nbsp;|&nbsp; '
      +   escapeHtml(c.hospital_name || "City Care Hospital") + ' &copy; ' + new Date().getFullYear()
      + '</div>';
  }

  function printSection(selector) {
    var btn = document.activeElement && document.activeElement.closest ? document.activeElement.closest("[data-print-target]") : null;
    // Fallback: find the button that triggered via recent click if activeElement not reliable
    if (!btn || btn.getAttribute("data-print-target") !== selector) {
      // search for any button with that target (last clicked)
      var cand = document.querySelector('[data-print-target="' + selector + '"]');
      if (cand) btn = cand;
    }
    var src = document.querySelector(selector);
    if (!src) {
      // No scoped target — fallback to full page (existing behavior) but with clean shell
      document.body.classList.add("print-mode-active");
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
    var meta = resolvePrintMeta(btn, src);
    meta.selector = selector;
    var letterhead = buildLetterhead(meta);
    var metaBar = buildMetaBar(meta);
    var docTitle = buildDocTitle(meta);
    var footer = buildFooter(meta);
    var watermark = '<div class="print-watermark">' + escapeHtml((meta.cfg.hospital_name || "CITY CARE").split(" ")[0]) + '</div>';

    var iframe = document.createElement("iframe");
    iframe.style.cssText = "position:fixed;left:-9999px;top:-9999px;width:0;height:0;border:0;visibility:hidden;";
    iframe.setAttribute("aria-hidden", "true");
    document.body.appendChild(iframe);

    var doc = iframe.contentDocument || iframe.contentWindow.document;
    doc.open();
    doc.write('<!doctype html><html><head><meta charset="utf-8">');
    doc.write('<meta name="viewport" content="width=device-width,initial-scale=1">');
    doc.write('<style>' + styles + '</style>');
    doc.write('<style>@page{margin:12mm;size:A4} body{margin:0;padding:16px;background:#fff;font-family:Poppins,system-ui,sans-serif;color:#0f172a} .printable{box-shadow:none!important;border:none!important} </style>');
    doc.write('</head><body>');
    doc.write(letterhead);
    doc.write(docTitle);
    doc.write(metaBar);
    doc.write(watermark);
    doc.write(html);
    doc.write(footer);
    doc.write('</body></html>');
    doc.close();

    // Let fonts/images settle, then print — wait for logo to load if present
    var doPrint = function() {
      try {
        var win = iframe.contentWindow;
        win.focus();
        win.print();
      } catch (e) {
        window.print();
      }
      setTimeout(function () { if (iframe.parentNode) iframe.parentNode.removeChild(iframe); }, 1200);
    };
    var logoImg = doc.querySelector(".print-letterhead img");
    if (logoImg && logoImg.src) {
      var done = false;
      var finish = function(){ if(done) return; done=true; setTimeout(doPrint, 180); };
      logoImg.addEventListener("load", finish);
      logoImg.addEventListener("error", finish);
      setTimeout(finish, 650);
    } else {
      setTimeout(doPrint, 450);
    }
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
