/* ======================================================
   HIMS — shared skeleton loading controller
   ------------------------------------------------------
   Loaded by every layout. Does two things:

   1. Shows the page skeleton for slow FULL navigations.
      A link/form click arms a 200ms timer and stores a short-lived
      flag in sessionStorage. The incoming document's inline head
      snippet paints the skeleton immediately from that flag, and
      this script hides it once the new page is ready.

   2. Exposes window.HIMSkeleton.table() / .rows() so AJAX table
      pages can replace their old opacity-dim with skeleton rows.
====================================================== */

(function () {

    "use strict";

    var FLAG_KEY = "hims_page_loading";
    var PAGE_DELAY_MS = 200;
    var TABLE_DELAY_MS = 120;
    var MAX_FLAG_AGE_MS = 10000;

    function setFlag() {
        try { sessionStorage.setItem(FLAG_KEY, String(Date.now())); } catch (e) {}
    }

    // The inline head snippet only READS the flag; this is the sole consumer
    // that removes it, so the incoming page keeps painting until we hide.
    function takeFlag() {
        try {
            var value = sessionStorage.getItem(FLAG_KEY);
            sessionStorage.removeItem(FLAG_KEY);
            if (!value) return false;
            var stamp = Number(value);
            return stamp > 0 && (Date.now() - stamp) < MAX_FLAG_AGE_MS;
        } catch (e) {
            return false;
        }
    }

    function clearFlag() {
        try { sessionStorage.removeItem(FLAG_KEY); } catch (e) {}
    }

    function skeletonEl() {
        return document.getElementById("hims-page-skeleton");
    }

    function show() {
        document.documentElement.classList.add("hims-page-loading");
        var el = skeletonEl();
        if (el) el.setAttribute("aria-hidden", "false");
    }

    function hide() {
        document.documentElement.classList.remove("hims-page-loading");
        var el = skeletonEl();
        if (el) el.setAttribute("aria-hidden", "true");
        clearFlag();
    }

    // Resume the state painted by the head snippet (or clear a stale one).
    if (takeFlag()) {
        show();
    } else {
        hide();
    }

    function onReady() {
        // Two frames guarantees the new page has painted before we remove
        // the placeholder, avoiding a flash of unstyled content. The timeout
        // is a safety net for background tabs where rAF is throttled.
        requestAnimationFrame(function () {
            requestAnimationFrame(hide);
        });
        setTimeout(hide, 1000);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", onReady, { once: true });
    } else {
        onReady();
    }

    // Back/forward restored from bfcache: no navigation is pending.
    window.addEventListener("pageshow", function (event) {
        if (event.persisted) hide();
    });

    // ---- Navigation arming ----
    var navTimer = null;

    function arm() {
        setFlag();
        if (navTimer) clearTimeout(navTimer);
        navTimer = setTimeout(function () {
            navTimer = null;
            show();
        }, PAGE_DELAY_MS);
    }

    function disarm() {
        if (navTimer) {
            // Fast navigation: nothing was painted on the old page, so drop
            // the flag too. If the skeleton is already visible the flag must
            // survive so the incoming document can resume it.
            clearTimeout(navTimer);
            navTimer = null;
            clearFlag();
        }
    }

    function sameOriginUrl(raw) {
        try {
            var url = new URL(raw, window.location.href);
            return url.origin === window.location.origin ? url : null;
        } catch (e) {
            return null;
        }
    }

    document.addEventListener("click", function (event) {
        if (event.defaultPrevented || event.button !== 0) return;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        var anchor = event.target && event.target.closest
            ? event.target.closest("a[href]")
            : null;
        if (!anchor || anchor.hasAttribute("data-no-skeleton")) return;
        if (anchor.target && anchor.target !== "_self") return;
        if (anchor.hasAttribute("download")) return;

        var href = anchor.getAttribute("href") || "";
        if (!href || href.charAt(0) === "#") return;
        if (/^(mailto:|tel:|javascript:|data:)/i.test(href)) return;

        var url = sameOriginUrl(href);
        if (!url) return;
        // In-page anchors, hash jumps and same-page reloads need no skeleton.
        if (url.pathname === window.location.pathname &&
            url.search === window.location.search) return;

        arm();
    });

    document.addEventListener("submit", function (event) {
        if (event.defaultPrevented) return;
        var form = event.target;
        if (!form || form.tagName !== "FORM") return;
        if (form.hasAttribute("data-no-skeleton")) return;
        if (form.target && form.target !== "_self") return;

        var action = form.getAttribute("action") || window.location.href;
        if (!sameOriginUrl(action)) return;

        // Bubble phase: page scripts that preventDefault for AJAX submits
        // have already run, so only real navigations reach this point.
        arm();
    });

    window.addEventListener("beforeunload", disarm);

    // ---- Reusable in-page table skeleton ----
    var BAR_WIDTHS = [72, 46, 58, 40, 64, 50, 55];

    function cellsMarkup(columns) {
        var html = "";
        for (var i = 0; i < columns; i++) {
            html += '<span class="hims-skel-line" style="width:' + BAR_WIDTHS[i % BAR_WIDTHS.length] + '%"></span>';
        }
        return html;
    }

    function tableHandle(element, columns, rows, delay, asTableRows) {
        var timer = null;
        var shown = false;

        if (!element) {
            return { stop: function () {} };
        }

        function paint() {
            var html = asTableRows
                ? ""
                : '<div class="hims-table-skel" aria-hidden="true">';

            for (var i = 0; i < rows; i++) {
                if (asTableRows) {
                    html += '<tr class="hims-table-skel-tr"><td colspan="' + columns + '">' +
                        '<div class="hims-table-skel-cells">' + cellsMarkup(columns) + '</div></td></tr>';
                } else {
                    html += '<div class="hims-table-skel-row">' +
                        '<div class="hims-table-skel-cells">' + cellsMarkup(columns) + '</div></div>';
                }
            }

            if (!asTableRows) html += "</div>";

            element.innerHTML = html;
            element.setAttribute("data-hims-skeleton", "1");
            shown = true;
        }

        if (delay > 0) {
            timer = setTimeout(paint, delay);
        } else {
            paint();
        }

        return {
            stop: function () {
                if (timer) {
                    clearTimeout(timer);
                    timer = null;
                }
                if (shown) {
                    element.removeAttribute("data-hims-skeleton");
                    shown = false;
                }
            }
        };
    }

    window.HIMSkeleton = {
        show: show,
        hide: hide,
        /** Skeleton rows for a div-based table wrapper. */
        table: function (element, columns, rows, delay) {
            return tableHandle(element, columns || 6, rows || 6,
                delay == null ? TABLE_DELAY_MS : delay, false);
        },
        /** Skeleton <tr> rows for a <tbody> element. */
        rows: function (element, columns, rows, delay) {
            return tableHandle(element, columns || 6, rows || 6,
                delay == null ? TABLE_DELAY_MS : delay, true);
        }
    };

})();
