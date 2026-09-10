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

    // Keep duplicated toggles (General <-> Integrations / Maintenance) in sync:
    // both checkboxes share data-sync="feature_api_access" etc. so saving
    // from any tab submits a consistent value.
    document.querySelectorAll('input[type="checkbox"][data-sync]').forEach(function (box) {
        box.addEventListener('change', function () {
            var key = box.getAttribute('data-sync');
            document.querySelectorAll('input[type="checkbox"][data-sync="' + key + '"]').forEach(function (other) {
                if (other !== box) other.checked = box.checked;
            });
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

    // General Settings: show selected file name for logo / favicon + drag-and-drop
    function bindFileInput(inputId, nameId) {
        var input = document.getElementById(inputId);
        var nameEl = document.getElementById(nameId);
        if (!input || !nameEl) return;
        input.addEventListener("change", function () {
            var file = input.files && input.files[0];
            nameEl.textContent = file ? file.name + " (" + (file.size/1024).toFixed(1) + " KB)" : "";
        });
        var box = input.closest(".ss-upload-box");
        if (box) {
            ["dragenter","dragover"].forEach(function (evt) {
                box.addEventListener(evt, function (e) { e.preventDefault(); box.style.borderColor = "#0AA66A"; });
            });
            ["dragleave","drop"].forEach(function (evt) {
                box.addEventListener(evt, function (e) { e.preventDefault(); box.style.borderColor = ""; });
            });
            box.addEventListener("drop", function (e) {
                if (e.dataTransfer.files.length) {
                    input.files = e.dataTransfer.files;
                    input.dispatchEvent(new Event("change", { bubbles: true }));
                }
            });
        }
    }
    bindFileInput("ss-logo-input", "ss-logo-name");
    bindFileInput("ss-favicon-input", "ss-favicon-name");

});
