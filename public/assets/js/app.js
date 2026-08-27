(function () {

    "use strict";

    function getAccordionItems() {

        return Array.from(document.querySelectorAll("[data-accordion]"));

    }

    function setOpen(accordionEl, isOpen) {

        const toggleBtn = accordionEl.querySelector("[data-accordion-toggle]");

        const panelEl = accordionEl.querySelector("[data-accordion-panel]");

        if (!toggleBtn || !panelEl) return;

        accordionEl.dataset.accordionState = isOpen ? "open" : "closed";

        toggleBtn.setAttribute("aria-expanded", isOpen ? "true" : "false");

    }

    function closeAll(exceptEl) {

        const items = getAccordionItems();

        items.forEach(function (el) {

            if (exceptEl && el === exceptEl) return;

            setOpen(el, false);

        });

    }

    function initAccordions() {

        const items = getAccordionItems();

        // Default: every accordion closed EXCEPT one already marked
        // data-accordion-state="open" in the page markup (the section
        // containing the current page). This keeps the active page's
        // submenu item visible on load instead of collapsing it shut.
        items.forEach(function (el) {

            const toggleBtn = el.querySelector("[data-accordion-toggle]");
            const shouldStayOpen = el.dataset.accordionState === "open";

            if (toggleBtn) toggleBtn.setAttribute("aria-expanded", shouldStayOpen ? "true" : "false");
            el.dataset.accordionState = shouldStayOpen ? "open" : "closed";
        });

        items.forEach(function (accordionEl) {

            const toggleBtn = accordionEl.querySelector("[data-accordion-toggle]");
            const panelEl = accordionEl.querySelector("[data-accordion-panel]");
            if (!toggleBtn || !panelEl) return;

            toggleBtn.addEventListener("click", function () {

                // If the sidebar is collapsed, clicking a module icon should
                // first expand the sidebar back to full width so the
                // submenu is actually visible, then open that accordion.
                const sidebarEl = document.querySelector(".sidebar");
                if (sidebarEl && sidebarEl.classList.contains("collapsed")) {
                    setSidebarCollapsed(false);
                }

                const isOpen = accordionEl.dataset.accordionState === "open";

                if (isOpen) {
                    setOpen(accordionEl, false);
                    return;
                }

                // Only one open at a time
                closeAll(accordionEl);

                setOpen(accordionEl, true);

            });
        });
    }

    // ==========================================
    // Sidebar collapse (desktop minimize / maximize)
    // ==========================================

    const SIDEBAR_COLLAPSE_KEY = "hims-sidebar-collapsed";
    const MOBILE_BREAKPOINT = 991;

    function setSidebarCollapsed(collapsed) {

        document.body.classList.toggle("sidebar-collapsed", collapsed);

        const sidebarEl = document.querySelector(".sidebar");
        if (sidebarEl) sidebarEl.classList.toggle("collapsed", collapsed);

        const toggleBtn = document.getElementById("sidebarToggleBtn");
        if (toggleBtn) toggleBtn.setAttribute("aria-expanded", collapsed ? "false" : "true");

        try {
            window.localStorage.setItem(SIDEBAR_COLLAPSE_KEY, collapsed ? "1" : "0");
        } catch (e) {
            // localStorage unavailable (e.g. private browsing) — degrade silently
        }

    }

    function initSidebarToggle() {

        const toggleBtn = document.getElementById("sidebarToggleBtn");
        const sidebarEl = document.querySelector(".sidebar");
        if (!toggleBtn || !sidebarEl) return;

        toggleBtn.addEventListener("click", function () {

            // On mobile, the sidebar is an off-canvas drawer (".show"),
            // not a collapse-to-icon-rail. Above the breakpoint it's
            // the icon-rail collapse behavior.
            if (window.innerWidth <= MOBILE_BREAKPOINT) {
                setMobileSidebarOpen(!sidebarEl.classList.contains("show"));
                return;
            }

            const isCollapsed = sidebarEl.classList.contains("collapsed");
            setSidebarCollapsed(!isCollapsed);

        });

    }

    // ==========================================
    // Mobile off-canvas sidebar: backdrop, outside-click /
    // Escape-key / nav-link-tap to close, and body scroll lock
    // so the page behind the drawer can't be scrolled.
    // ==========================================

    function getSidebarBackdrop() {
        let backdrop = document.querySelector(".sidebar-backdrop");
        if (!backdrop) {
            backdrop = document.createElement("div");
            backdrop.className = "sidebar-backdrop";
            document.body.appendChild(backdrop);
        }
        return backdrop;
    }

    function setMobileSidebarOpen(open) {

        const sidebarEl = document.querySelector(".sidebar");
        const toggleBtn = document.getElementById("sidebarToggleBtn");
        const backdrop = getSidebarBackdrop();

        if (sidebarEl) sidebarEl.classList.toggle("show", open);
        backdrop.classList.toggle("show", open);
        document.body.classList.toggle("sidebar-open", open);
        if (toggleBtn) toggleBtn.setAttribute("aria-expanded", open ? "true" : "false");

    }

    function initMobileSidebarDismiss() {

        const sidebarEl = document.querySelector(".sidebar");
        if (!sidebarEl) return;

        const backdrop = getSidebarBackdrop();

        // Tap the dimmed area behind the drawer to close it
        backdrop.addEventListener("click", function () {
            setMobileSidebarOpen(false);
        });

        // Tapping a nav link inside the drawer closes it too,
        // so the next page load doesn't inherit an open drawer
        sidebarEl.addEventListener("click", function (e) {
            if (window.innerWidth > MOBILE_BREAKPOINT) return;
            const link = e.target.closest("a.menu-item, a.submenu-item");
            if (link) setMobileSidebarOpen(false);
        });

        // Escape key closes the drawer
        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape") setMobileSidebarOpen(false);
        });

        // Resizing past the mobile breakpoint (e.g. rotating a
        // tablet, or a desktop dev-tools resize) clears any
        // leftover open/backdrop/scroll-lock state
        window.addEventListener("resize", function () {
            if (window.innerWidth > MOBILE_BREAKPOINT) setMobileSidebarOpen(false);
        });

    }

    function restoreSidebarState() {

        if (window.innerWidth <= MOBILE_BREAKPOINT) return;

        let stored = null;
        try {
            stored = window.localStorage.getItem(SIDEBAR_COLLAPSE_KEY);
        } catch (e) {
            stored = null;
        }

        if (stored === "1") setSidebarCollapsed(true);

    }

    // ==========================================
    // Toast notifications
    // Small, self-contained feedback bubbles any script on
    // any page can call: HIMS.toast("message", { type })
    // ==========================================

    function getToastStack() {

        let stack = document.querySelector(".hims-toast-stack");

        if (!stack) {
            stack = document.createElement("div");
            stack.className = "hims-toast-stack";
            document.body.appendChild(stack);
        }

        return stack;

    }

    function toast(message, options) {

        const opts = options || {};
        const type = opts.type || "success"; // success | warning | danger
        const duration = opts.duration || 3200;

        const icons = {
            success: "fa-solid fa-circle-check",
            warning: "fa-solid fa-triangle-exclamation",
            danger: "fa-solid fa-circle-xmark"
        };

        const stack = getToastStack();

        const el = document.createElement("div");
        el.className = "hims-toast " + type;
        el.innerHTML =
            '<span class="hims-toast-icon"><i class="' + (icons[type] || icons.success) + '"></i></span>' +
            '<span class="hims-toast-body"></span>' +
            '<button type="button" class="hims-toast-close" aria-label="Dismiss"><i class="fa-solid fa-xmark"></i></button>';

        el.querySelector(".hims-toast-body").textContent = message;

        stack.appendChild(el);

        // Force a reflow so the transition actually plays
        requestAnimationFrame(function () {
            el.classList.add("show");
        });

        function dismiss() {
            el.classList.remove("show");
            el.classList.add("hide");
            setTimeout(function () {
                if (el.parentNode) el.parentNode.removeChild(el);
            }, 250);
        }

        el.querySelector(".hims-toast-close").addEventListener("click", dismiss);

        setTimeout(dismiss, duration);

    }

    window.HIMS = window.HIMS || {};
    window.HIMS.toast = toast;

    // ==========================================
    // Global button actions
    // Every button in the app should DO something when
    // clicked. Page-specific scripts (billing.js, payments.js,
    // etc.) handle their own bespoke behavior — this delegated
    // handler is the safety net underneath: it recognizes common
    // action patterns (print, export, reset, search, pagination,
    // row-level view/more) by icon + label and gives them a real,
    // consistent response so nothing is ever a dead click.
    // ==========================================

    const HANDLED_SELECTOR = [
        "[data-bs-toggle]",
        "[data-bs-dismiss]",
        "[data-accordion-toggle]",
        "[data-tab]",
        "[data-goto-tab]",
        "[data-no-global-action]",
        "[data-ss-tab]",
        "[data-card]",
        "[data-quick-action]",
        "[data-apt-goto-form]",
        ".apt-day-chip",
        "#sidebarToggleBtn"
    ].join(",");

    function isPaginationControl(el) {

        let node = el;

        while (node && node !== document.body) {
            if (node.classList) {
                for (let i = 0; i < node.classList.length; i++) {
                    if (node.classList[i].toLowerCase().indexOf("pagination") !== -1) return true;
                }
            }
            node = node.parentElement;
        }

        return false;

    }

    function handlePaginationClick(btn) {

        // Arrow/chevron buttons (prev/next) don't represent a page
        // number, so they shouldn't steal the "active" state.
        const isArrow = !!btn.querySelector(".fa-chevron-left, .fa-chevron-right, .fa-angle-left, .fa-angle-right");
        if (isArrow) return;

        const parent = btn.parentElement;
        if (!parent) return;

        Array.from(parent.children).forEach(function (sib) {
            if (sib.tagName === "BUTTON" || sib.tagName === "A") sib.classList.remove("active");
        });

        btn.classList.add("active");

    }

    function classifyAndRun(btn) {

        const icon = btn.querySelector("i");
        const iconClass = icon ? icon.className.toLowerCase() : "";
        const label = btn.textContent.trim().toLowerCase();

        function has(text) { return label.indexOf(text) !== -1; }
        function hasIcon(text) { return iconClass.indexOf(text) !== -1; }

        // --- Print ---
        if (hasIcon("fa-print") || has("print")) {
            window.print();
            return;
        }

        // --- Export / Download ---
        if (hasIcon("fa-download") || hasIcon("fa-file-export") || hasIcon("fa-arrow-down-to-line") ||
            hasIcon("fa-cloud-arrow-down") || has("export") || has("download")) {
            var exportUrl = btn.getAttribute("data-export-url");
            if (exportUrl && exportUrl !== "#") {
                window.location.href = exportUrl;
            } else {
                toast("No export URL configured for this button.", { type: "warning" });
            }
            return;
        }

        // --- Reset filters ---
        if ((hasIcon("fa-arrows-rotate") || hasIcon("fa-rotate-left")) && (has("reset") || has("clear") || label === "")) {
            var container = btn.closest(".pay-filters, .bill-filters, .dc-filters, .rc-filters, .br-filters, .lab-filter-card, .filter-grid, form") || document;
            container.querySelectorAll("input[type=text], input[type=number], input:not([type])").forEach(function (i) { i.value = ""; });
            container.querySelectorAll("select").forEach(function (s) { s.selectedIndex = 0; });
            // Trigger reload on AJAX pages
            var form = btn.closest("form");
            if (form) {
                form.dispatchEvent(new Event("submit", { cancelable: true }));
            }
            toast("Filters have been reset.", { type: "success" });
            return;
        }

        // --- Refresh ---
        if (has("refresh") || (hasIcon("fa-rotate") && !hasIcon("fa-arrows-rotate") && !hasIcon("fa-rotate-left") && label === "")) {
            window.location.reload();
            return;
        }

        // --- Search / Apply filters ---
        if (hasIcon("fa-magnifying-glass") && (has("search") || has("apply"))) {
            var searchForm = btn.closest("form");
            if (searchForm) {
                searchForm.dispatchEvent(new Event("submit", { cancelable: true }));
            }
            toast("Filters applied.", { type: "success" });
            return;
        }

        // --- Finalize discharge ---
        if (has("finalize")) {
            toast("Discharge finalization is not yet implemented.", { type: "warning" });
            return;
        }

        // --- Refund / Void ---
        if (has("refund") || has("void")) {
            toast("This action requires confirmation before it can proceed.", { type: "warning" });
            return;
        }

        // --- Notify patient ---
        if (has("notify")) {
            toast("Patient notification is not yet implemented.", { type: "warning" });
            return;
        }

        // --- Save / Record / Create / Add / Schedule ---
        if (has("save") || has("record payment") || has("create invoice") || has("add ") || has("schedule report")) {
            toast("This action requires a form submission.", { type: "warning" });
            return;
        }

        // --- Cancel ---
        if (has("cancel")) {
            return; // let bootstrap / closest modal handle dismissal if any
        }

        // --- View detail (eye icon) ---
        if (hasIcon("fa-eye")) {
            var viewUrl = btn.getAttribute("data-url") || btn.closest("[data-url]")?.getAttribute("data-url");
            if (viewUrl && viewUrl !== "#") {
                window.location.href = viewUrl;
            } else {
                toast("No destination configured for this button.", { type: "warning" });
            }
            return;
        }

        // --- More actions ---
        if (hasIcon("fa-ellipsis")) {
            toast("More actions coming soon.", { type: "warning" });
            return;
        }

        // --- Settings / Manage ---
        if (hasIcon("fa-gear") || has("manage")) {
            var settingsUrl = btn.getAttribute("data-url");
            if (settingsUrl && settingsUrl !== "#") {
                window.location.href = settingsUrl;
            } else {
                window.location.href = "/admin/system-settings";
            }
            return;
        }

        // Fallback: still give the user feedback instead of silence.
        toast("This feature is not yet implemented.", { type: "warning" });

    }

    function initGlobalButtonActions() {

        document.addEventListener("click", function (e) {

            const btn = e.target.closest("button, .btn, [role='button']");
            if (!btn) return;

            // Real links with an actual destination navigate normally.
            const link = e.target.closest("a[href]");
            if (link) {
                const href = link.getAttribute("href");
                if (href && href !== "#" && href.trim() !== "") return;
            }

            if (btn.closest(HANDLED_SELECTOR)) return;
            if (btn.disabled) return;

            if (isPaginationControl(btn)) {
                handlePaginationClick(btn);
                return;
            }

            classifyAndRun(btn);

        });

    }

    document.addEventListener("DOMContentLoaded", function () {
        restoreSidebarState();
        initAccordions();
        initSidebarToggle();
        initMobileSidebarDismiss();
        initGlobalButtonActions();
    });

}());
