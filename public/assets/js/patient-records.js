// ==========================================
// HIMS — Electronic Medical Records / Patient Records
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    const tabs = document.querySelectorAll(".record-tab[data-tab]");
    const panels = document.querySelectorAll(".record-tab-panel");

    function activateTab(tabName) {

        if (!tabName) return;

        tabs.forEach(function (t) {
            t.classList.toggle("active", t.dataset.tab === tabName);
        });

        panels.forEach(function (p) {
            p.classList.toggle("active", p.id === "panel-" + tabName);
        });

        // Scroll the tab strip into view so the newly active tab is visible
        const activeTab = document.querySelector('.record-tab[data-tab="' + tabName + '"]');
        if (activeTab) {
            activeTab.scrollIntoView({ behavior: "smooth", block: "nearest", inline: "center" });
        }

    }

    // Wire up the main tab bar

    tabs.forEach(function (tab) {

        tab.addEventListener("click", function () {
            activateTab(tab.dataset.tab);
        });

    });

    // Wire up any "View All" / shortcut links elsewhere on the page
    // that should jump straight to a specific tab (e.g. data-goto-tab="medications")

    document.querySelectorAll("[data-goto-tab]").forEach(function (el) {

        el.addEventListener("click", function (e) {
            e.preventDefault();
            activateTab(el.dataset.gotoTab);
            window.scrollTo({ top: 0, behavior: "smooth" });
        });

    });

});