// ==========================================
// HIMS — Administration / System Settings
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    const navItems = document.querySelectorAll(".ss-nav-item[data-ss-tab]");
    const panels = document.querySelectorAll(".ss-panel");

    function activateTab(tabName) {

        if (!tabName) return;

        navItems.forEach(function (item) {
            item.classList.toggle("active", item.dataset.ssTab === tabName);
        });

        panels.forEach(function (panel) {
            panel.classList.toggle("active", panel.id === "ss-panel-" + tabName);
        });

        window.scrollTo({ top: 0, behavior: "smooth" });

    }

    navItems.forEach(function (item) {
        item.addEventListener("click", function () {
            activateTab(item.dataset.ssTab);
        });
    });

    // "Manage..." shortcut links elsewhere on the page that should
    // jump straight to a specific settings section (data-ss-goto="security" etc.)

    document.querySelectorAll("[data-ss-goto]").forEach(function (el) {
        el.addEventListener("click", function (e) {
            e.preventDefault();
            activateTab(el.dataset.ssGoto);
        });
    });

    // Color swatch selection (Appearance panel)

    var accentInput = document.getElementById("ss-accent-color");

    document.querySelectorAll(".ss-color-swatches .swatch").forEach(function (swatch) {
        swatch.addEventListener("click", function () {
            document.querySelectorAll(".ss-color-swatches .swatch").forEach(function (s) {
                s.classList.remove("active");
            });
            swatch.classList.add("active");
            if (accentInput && swatch.dataset.color) {
                accentInput.value = swatch.dataset.color;
            }
        });
    });

    // Reset to Default — reload the page to discard unsaved changes
    var resetBtn = document.getElementById("ss-reset-btn");
    if (resetBtn) {
        resetBtn.addEventListener("click", function () {
            if (confirm("Discard all unsaved changes and reload?")) {
                window.location.reload();
            }
        });
    }

});
