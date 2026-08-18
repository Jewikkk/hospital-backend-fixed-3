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

    document.querySelectorAll(".ss-color-swatches .swatch").forEach(function (swatch) {
        swatch.addEventListener("click", function () {
            document.querySelectorAll(".ss-color-swatches .swatch").forEach(function (s) {
                s.classList.remove("active");
            });
            swatch.classList.add("active");
        });
    });

});
