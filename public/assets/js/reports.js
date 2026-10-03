// ==========================================
// HIMS — Healthcare Analytics / Reports
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    var routes = window.reportsRoutes || {};
    var urls = window.reportsUrls || {};
    var csrfToken = routes.csrfToken || "";

    // ==========================================
    // Quick Report cards — click to generate
    // ==========================================
    var quickCards = document.querySelectorAll(".rp-quick-report-card");
    quickCards.forEach(function (card) {
        card.addEventListener("click", function () {
            var reportName = card.getAttribute("data-report-name");
            var category = card.getAttribute("data-category");
            if (!reportName) return;

            card.classList.add("rp-generating");
            HIMS.toast("Generating " + reportName + "...", { type: "success" });

            fetch(routes.generate, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json"
                },
                body: JSON.stringify({
                    report_name: reportName,
                    category: category || "General",
                    format: "PDF"
                })
            })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                card.classList.remove("rp-generating");
                if (data.success) {
                    HIMS.toast(reportName + " generated successfully.", { type: "success" });
                    setTimeout(function () { location.reload(); }, 1000);
                } else {
                    HIMS.toast("Failed to generate report.", { type: "danger" });
                }
            })
            .catch(function () {
                card.classList.remove("rp-generating");
                HIMS.toast("Error generating report.", { type: "danger" });
            });
        });
    });

    // ==========================================
    // Category sidebar filter
    // ==========================================
    var categoryItems = document.querySelectorAll(".rp-category-list li");
    categoryItems.forEach(function (item) {
        item.addEventListener("click", function () {
            categoryItems.forEach(function (c) { c.classList.remove("active"); });
            item.classList.add("active");
            var filter = item.getAttribute("data-filter") || "";
            // Keep the dropdown in step with the sidebar, then filter on all
            // three controls at once.
            if (catSelect) catSelect.value = filter;
            applyFilters();
        });
    });

    // ==========================================
    // Search box filter
    // ==========================================
    var searchBox = document.getElementById("rpSearchBox");
    if (searchBox) {
        searchBox.addEventListener("input", function () {
            applyFilters();
        });
    }

    // ==========================================
    // Filter selects
    // ==========================================
    // Both selects drive the same row filter. They were previously reset by
    // "Clear Filters" but never read, so choosing a category or a format looked
    // like it worked and did nothing.
    var catSelect = document.getElementById("rpFilterCategory");
    var typeSelect = document.getElementById("rpFilterType");

    function activeFilters() {
        return {
            category: catSelect ? (catSelect.value || "") : "",
            format: typeSelect ? (typeSelect.value || "") : "",
            search: searchBox ? (searchBox.value || "") : ""
        };
    }

    function applyFilters() {
        var f = activeFilters();
        filterReportRows(f.category, f.search, f.format);
    }

    if (catSelect) catSelect.addEventListener("change", applyFilters);
    if (typeSelect) typeSelect.addEventListener("change", applyFilters);

    function filterReportRows(category, search, format) {
        var rows = document.querySelectorAll("#rpReportsBody tr[data-category]");
        var term = (search || "").toLowerCase();
        var fmt = (format || "").toUpperCase();
        var shown = 0;
        rows.forEach(function (row) {
            var rowCat = row.getAttribute("data-category") || "";
            var rowName = row.getAttribute("data-name") || "";
            var rowFmt = row.getAttribute("data-format") || "";
            var matchCat = !category || rowCat === category;
            var matchSearch = !term || rowName.indexOf(term) !== -1;
            var matchFmt = !fmt || rowFmt === fmt;
            var visible = matchCat && matchSearch && matchFmt;
            row.style.display = visible ? "" : "none";
            if (visible) shown++;
        });
        var empty = document.getElementById("rpNoMatches");
        if (empty) empty.style.display = shown === 0 ? "" : "none";
    }

    // ==========================================
    // Clear filters
    // ==========================================
    var clearBtn = document.getElementById("rpClearFilters");
    if (clearBtn) {
        clearBtn.addEventListener("click", function () {
            var catSelect = document.getElementById("rpFilterCategory");
            var typeSelect = document.getElementById("rpFilterType");
            if (catSelect) catSelect.selectedIndex = 0;
            if (typeSelect) typeSelect.selectedIndex = 0;
            if (searchBox) searchBox.value = "";
            categoryItems.forEach(function (c) { c.classList.remove("active"); });
            var allItem = document.querySelector(".rp-category-list li[data-filter='']");
            if (allItem) allItem.classList.add("active");
            applyFilters();
            HIMS.toast("Filters cleared.", { type: "success" });
        });
    }

    // ==========================================
    // Schedule Report modal
    // ==========================================
    var scheduleModal = document.getElementById("rpScheduleModal");
    var addScheduleBtn = document.getElementById("rpAddScheduleBtn");
    var scheduleCancel = document.getElementById("rpScheduleCancel");
    var scheduleForm = document.getElementById("rpScheduleForm");

    if (addScheduleBtn && scheduleModal) {
        addScheduleBtn.addEventListener("click", function () {
            scheduleModal.classList.add("active");
        });
    }
    if (scheduleCancel && scheduleModal) {
        scheduleCancel.addEventListener("click", function () {
            scheduleModal.classList.remove("active");
        });
    }
    if (scheduleModal) {
        scheduleModal.addEventListener("click", function (e) {
            if (e.target === scheduleModal) scheduleModal.classList.remove("active");
        });
    }

    if (scheduleForm) {
        scheduleForm.addEventListener("submit", function (e) {
            e.preventDefault();
            var formData = new FormData(scheduleForm);

            fetch(routes.scheduleStore, {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json"
                },
                body: formData
            })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.success) {
                    HIMS.toast("Report scheduled successfully.", { type: "success" });
                    scheduleModal.classList.remove("active");
                    scheduleForm.reset();
                    setTimeout(function () { location.reload(); }, 1000);
                } else {
                    HIMS.toast("Failed to schedule report.", { type: "danger" });
                }
            })
            .catch(function () {
                HIMS.toast("Error scheduling report.", { type: "danger" });
            });
        });
    }

    // ==========================================
    // Schedule toggle (pause/resume)
    // ==========================================
    document.addEventListener("click", function (e) {
        var toggleBtn = e.target.closest(".rp-schedule-toggle");
        if (!toggleBtn) return;
        var id = toggleBtn.getAttribute("data-id");
        if (!id) return;

        fetch(urls.scheduleBase + "/" + id + "/toggle", {
            method: "PATCH",
            headers: {
                "X-CSRF-TOKEN": csrfToken,
                "Accept": "application/json"
            }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data.success) {
                HIMS.toast(data.message, { type: "success" });
                setTimeout(function () { location.reload(); }, 800);
            }
        })
        .catch(function () {
            HIMS.toast("Error updating schedule.", { type: "danger" });
        });
    });

    // ==========================================
    // Schedule archive (soft delete — restorable from Analytics > Archive)
    // ==========================================
    document.addEventListener("click", function (e) {
        var deleteBtn = e.target.closest(".rp-schedule-delete");
        if (!deleteBtn) return;
        var id = deleteBtn.getAttribute("data-id");
        if (!id) return;
        if (!confirm("Archive this scheduled report? It can be restored from Analytics > Archive.")) return;

        fetch(urls.scheduleBase + "/" + id + "/archive", {
            method: "POST",
            headers: {
                "X-CSRF-TOKEN": csrfToken,
                "Accept": "application/json"
            }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data.success) {
                HIMS.toast("Schedule archived.", { type: "success" });
                var row = deleteBtn.closest("tr");
                if (row) row.remove();
            }
        })
        .catch(function () {
            HIMS.toast("Error archiving schedule.", { type: "danger" });
        });
    });

});
