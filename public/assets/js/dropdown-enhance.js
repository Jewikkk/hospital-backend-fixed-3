/* ======================================================
   DROPDOWN-ENHANCE.JS — Tom Select progressive enhancement
   Applies to ALL single-select dropdowns (any option count): replaces
   the OS-rendered popup (uncapped, inconsistent) with a capped
   scrollable + searchable floating list. The original <select> stays
   in the form (submit, validation, required all work) and a native
   'change' event is re-dispatched so existing handlers (filter
   auto-submit, data-combo-select "Other" boxes, inline onchange
   navigation) keep working.
    If the Tom Select CDN fails, everything stays native (still styled
    by dropdown-enhance.css).
    Positioning: main-page panels stay INLINE inside .ts-wrapper (glued to
    the field, zero drift on page scroll, immune to html{zoom}); only selects
    inside .modal/.modal-box/.offcanvas use dropdownParent:'body' to escape
    modal clipping, and only those are re-anchored on scroll (rAF-throttled).
 ====================================================== */
(function () {
    'use strict';

    var MIN_OPTIONS = 2; // enhance every real dropdown (placeholder + 1 choice and up)

    var registry = []; // live Tom Select instances parented to <body> (modals only), for re-anchoring

    // Only dropdowns inside a Bootstrap/custom modal need dropdownParent:'body'
    // (to escape the modal-body's overflow clipping). Everywhere else the panel
    // stays inline inside .ts-wrapper, so it scrolls naturally with its field
    // and can NEVER detach/drift when the main page scrolls — no JS
    // repositioning needed, immune to the html{zoom} scale factor too.
    function inModal(sel) {
        return !!(sel && sel.closest && sel.closest('.modal, .modal-box, .offcanvas'));
    }

    function shouldEnhance(sel) {
        if (!sel || sel.tagName !== 'SELECT') return false;
        if (sel.tomselect) return false; // already enhanced
        if (sel.multiple || sel.disabled) return false;
        if (sel.hasAttribute('data-no-tomselect')) return false; // opt-out escape hatch
        if (sel.closest && sel.closest('.ts-dropdown')) return false;
        var size = sel.getAttribute('size');
        if (size !== null && parseInt(size, 10) > 1) return false; // intentional listbox
        return sel.options && sel.options.length >= MIN_OPTIONS;
    }

    function placeholderFor(sel) {
        var empty = sel.querySelector('option[value=""]');
        var text = (empty && empty.textContent ? empty.textContent.trim() : '')
            || sel.getAttribute('data-placeholder')
            || sel.getAttribute('placeholder')
            || 'Select...';
        return text;
    }

    function enhanceOne(sel) {
        if (!shouldEnhance(sel)) return null;
        if (typeof TomSelect === 'undefined') return null; // CDN failed -> stay native
        try {
            var modal = inModal(sel);
            var ts = new TomSelect(sel, {
                allowEmptyOption: true, // empty "All ..." / "Select ..." stays a real choice, like native
                create: false,
                persist: false,
                maxOptions: null, // never truncate long lists (e.g. patients)
                maxItems: 1,
                openOnFocus: true,
                closeAfterSelect: true,
                hideSelected: false,
                highlight: true,
                diacritics: true,
                // Modal clipping escape ONLY inside modals. Main-page panels
                // stay inline (default) so they are glued to their field.
                ...(modal ? { dropdownParent: 'body' } : {}),
                placeholder: placeholderFor(sel),
                copyClassesToDropdown: false,
                render: {
                    no_results: function (data, escape) {
                        return '<div class="no-results">No matches for &ldquo;' + escape(data.input) + '&rdquo;</div>';
                    }
                },
                onChange: function () {
                    // Tom Select only fires its own callback system, not a DOM
                    // event — re-dispatch so delegated document handlers work.
                    this.input.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
            if (modal) {
                hookCenteredBodyDropdown(ts); // fixed + centered under field, zoom-proof
                registry.push(ts); // body-parented (modal) only — inline page panels need no re-anchor
            }
            return ts;
        } catch (e) {
            return null; // stay native on any failure
        }
    }

    // html{zoom} scale factor (see variables.css --ui-scale). getBoundingClientRect
    // and window.innerWidth/Height are in VISUAL (post-zoom) pixels, while
    // position:fixed left/top/width declarations are in CSS (pre-zoom) pixels,
    // so assigning rect values directly shifts the panel left/up by
    // (1 - zoom) * distance-from-origin (exactly the off-center + overlap
    // seen in modals). Divide visual measurements by the zoom when writing
    // styles. Unsupported browsers report no zoom -> factor 1 (no-op).
    function htmlZoom() {
        try {
            var z = parseFloat(window.getComputedStyle(document.documentElement).zoom);
            if (z && isFinite(z) && z > 0) return z;
        } catch (e) {}
        return 1;
    }

    // Center a BODY-parented (modal) panel under its field.
    // position:fixed is viewport-anchored (immune to modal scroll containers),
    // and all math is done in visual pixels then converted by htmlZoom() so it
    // stays exact under html{zoom}. The panel is content-sized (min = field
    // width, max = 90vw/520px) and horizontally centered on the field,
    // flipping above it when there is no room below.
    function centerBodyDropdown(ts) {
        if (!ts || !ts.isOpen) return;
        try {
            var control = ts.control, dd = ts.dropdown;
            if (!control || !dd) return;
            var zoom = htmlZoom();
            var r = control.getBoundingClientRect(); // visual px
            var vw = window.innerWidth || document.documentElement.clientWidth || 1024;
            var vh = window.innerHeight || document.documentElement.clientHeight || 768;
            dd.style.position = 'fixed';
            dd.style.margin = '0';
            dd.style.marginTop = '0';
            dd.style.transform = 'translateX(-50%)';
            dd.style.width = 'max-content';
            dd.style.minWidth = (r.width / zoom) + 'px';
            dd.style.maxWidth = (Math.min(vw * 0.9, 520) / zoom) + 'px';
            dd.style.zIndex = '2055';
            // Measure the panel in visual px (offsetWidth is CSS px -> scale up).
            var w = (dd.offsetWidth || r.width / zoom) * zoom || r.width;
            var cx = r.left + r.width / 2; // field center, visual px
            cx = Math.min(Math.max(cx, w / 2 + 8), vw - w / 2 - 8); // keep on screen
            dd.style.left = (cx / zoom) + 'px';
            var h = (dd.offsetHeight || 0) * zoom;
            var top = r.bottom + 4;
            if (top + h > vh - 8 && r.top - 4 - h > 8) top = r.top - 4 - h; // flip above
            dd.style.top = (top / zoom) + 'px';
        } catch (e) {}
    }

    // Route every positioning pass through our centering: wrap
    // positionDropdown (covers scroll/resize re-anchors) and listen for
    // open (covers the first paint). All guarded — worst case the stock
    // Tom Select placement applies.
    function hookCenteredBodyDropdown(ts) {
        try {
            if (ts && typeof ts.positionDropdown === 'function') {
                var basePosition = ts.positionDropdown.bind(ts);
                ts.positionDropdown = function () {
                    try { basePosition(); } catch (e) {}
                    centerBodyDropdown(ts);
                };
            }
            if (ts && typeof ts.on === 'function') {
                ts.on('dropdown_open', function () { centerBodyDropdown(ts); });
            }
        } catch (e) {}
    }

    function enhanceAll(root) {
        if (typeof TomSelect === 'undefined') return;
        var scope = (root && root.querySelectorAll) ? root : document;
        if (scope !== document && scope.tagName === 'SELECT') enhanceOne(scope);
        scope.querySelectorAll('select').forEach(enhanceOne);
    }

    // Public hook for dynamically injected content (also auto-covered
    // by the MutationObserver below, e.g. billing line-item rows).
    window.enhanceDropdowns = enhanceAll;

    document.addEventListener('DOMContentLoaded', function () { enhanceAll(document); });

    // Selects injected just before a modal opens (validation re-open, AJAX).
    document.addEventListener('shown.bs.modal', function (e) { enhanceAll(e.target || document); });

    // Keep MODAL choice lists (the only body-parented ones) glued AND centered
    // under their field. Tom Select only re-anchors on window scroll/resize,
    // but modals scroll inner containers (.modal-body) — those scroll events
    // never reach window, so without this the panel would detach from its
    // field. Capture phase catches all of them. Main-page panels are inline
    // and move with their field automatically, so they are never in the
    // registry. Each pass runs through the centering hook (fixed positioning).
    // rAF-throttled: continuous scroll fires dozens of events/sec and each
    // positionDropdown() forces layout — batching kills the visible jitter.
    function reanchorOpen() {
        registry.forEach(function (ts) {
            try { if (ts && ts.isOpen) ts.positionDropdown(); } catch (e) {}
        });
    }
    var reanchorQueued = false;
    function scheduleReanchor() {
        if (reanchorQueued || !registry.length) return;
        reanchorQueued = true;
        var run = function () { reanchorQueued = false; reanchorOpen(); };
        if (window.requestAnimationFrame) window.requestAnimationFrame(run);
        else window.setTimeout(run, 16);
    }
    window.addEventListener('resize', scheduleReanchor);
    document.addEventListener('scroll', function (e) {
        // Scrolling inside the choice list itself is normal — skip it.
        if (e.target && e.target.closest && e.target.closest('.ts-dropdown')) return;
        scheduleReanchor();
    }, true);

    // Auto-enhance selects added later (invoice item rows, prescription
    // rows, AJAX-rendered content) without touching per-page scripts.
    // Also catches <option> nodes added to an existing select (AJAX-filled
    // lists that started with only a placeholder): the parent select is
    // enhanced once its full option set arrives.
    if (window.MutationObserver) {
        var pending = [];
        var scheduled = false;
        function queueSelectFor(sel) {
            if (!sel || sel.tagName !== 'SELECT') return;
            enhanceOne(sel);
        }
        function flush() {
            scheduled = false;
            if (typeof TomSelect === 'undefined') { pending = []; return; }
            var nodes = pending;
            pending = [];
            nodes.forEach(function (node) {
                if (!node || node.nodeType !== 1) return;
                var tag = node.tagName;
                if (tag === 'SELECT') { queueSelectFor(node); return; }
                if (tag === 'OPTION' || tag === 'OPTGROUP') {
                    var parent = node.parentElement && node.parentElement.closest
                        ? node.parentElement.closest('select') : null;
                    if (parent) queueSelectFor(parent);
                    return;
                }
                if (node.querySelectorAll) node.querySelectorAll('select').forEach(queueSelectFor);
            });
        }
        var observer = new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                m.addedNodes.forEach(function (n) { pending.push(n); });
            });
            if (pending.length && !scheduled) {
                scheduled = true;
                if (window.requestAnimationFrame) window.requestAnimationFrame(flush);
                else window.setTimeout(flush, 0);
            }
        });
        document.addEventListener('DOMContentLoaded', function () {
            if (document.body) observer.observe(document.body, { childList: true, subtree: true });
        });
    }
})();
