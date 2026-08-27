// ==========================================
// HIMS — Administration / Activity Logs
// ==========================================

function buildAlSparkline(canvasId, data, color) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    const gradient = ctx.getContext("2d").createLinearGradient(0, 0, 0, 32);
    gradient.addColorStop(0, color + "33");
    gradient.addColorStop(1, color + "00");
    new Chart(ctx, {
        type: "line",
        data: { labels: data.map((_, i) => i), datasets: [{ data: data, borderColor: color, backgroundColor: gradient, borderWidth: 2, pointRadius: 0, tension: 0.4, fill: true }] },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { enabled: false } },
            scales: { x: { display: false }, y: { display: false } },
            elements: { line: { borderJoinStyle: "round" } }
        }
    });
}

const alData = window.alChartData || {};
buildAlSparkline("sparkTotalActivities", alData.total || [10200, 10600, 11000, 11400, 11800, 12100, 12458], "#0AA66A");
buildAlSparkline("sparkSuccessful", alData.successful || [9200, 9500, 9800, 10200, 10600, 10900, 11237], "#2563EB");
buildAlSparkline("sparkWarning", alData.warning || [960, 940, 920, 910, 895, 885, 876], "#D97706");
buildAlSparkline("sparkCritical", alData.critical || [400, 390, 380, 370, 360, 352, 345], "#E0538A");
buildAlSparkline("sparkUniqueUsers", alData.uniqueUsers || [155, 162, 168, 172, 178, 182, 186], "#8B5CF6");
buildAlSparkline("sparkFailedAttempts", alData.failed || [280, 270, 260, 252, 245, 238, 234], "#0FA98A");

const alSeverityData = window.alSeverityData || [];
const activityDonutCtx = document.getElementById("activityOverviewDonut");
if (activityDonutCtx) {
    new Chart(activityDonutCtx, {
        type: "doughnut",
        data: {
            datasets: [{
                data: alSeverityData.length ? alSeverityData : [90.2, 7.0, 2.8],
                backgroundColor: ["#2563EB", "#D97706", "#DC2626"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, cutout: "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

// ---- AJAX filtering & pagination ----

document.addEventListener("DOMContentLoaded", function () {

    var tableBody = document.getElementById("al-table-body");
    var paginationFooter = document.getElementById("al-pagination-footer");
    var filterForm = document.getElementById("al-filter-form");
    var perPageSelect = document.getElementById("al-per-page");
    var refreshBtn = document.getElementById("al-refresh");
    var ajaxUrl = filterForm ? filterForm.dataset.ajaxUrl : null;

    function fetchLogs(page) {
        if (!ajaxUrl) return;
        var params = new URLSearchParams(filterForm.serialize());
        if (page) params.set("page", page);
        if (perPageSelect) params.set("per_page", perPageSelect.value);

        fetch(ajaxUrl + "?" + params.toString(), {
            headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (tableBody) tableBody.innerHTML = data.html;
            if (paginationFooter) paginationFooter.innerHTML = data.pagination;
            bindPagination();
            bindRowSelection();
        });
    }

    function bindPagination() {
        if (!paginationFooter) return;
        paginationFooter.querySelectorAll(".al-pagination button[data-page]:not([disabled])").forEach(function (btn) {
            btn.addEventListener("click", function () {
                fetchLogs(btn.dataset.page);
            });
        });
    }

    function bindRowSelection() {
        if (!tableBody) return;
        tableBody.querySelectorAll("tr").forEach(function (row) {
            row.addEventListener("click", function () {
                tableBody.querySelectorAll("tr").forEach(function (r) { r.classList.remove("selected"); });
                row.classList.add("selected");
            });
        });
    }

    // Filter form submit via AJAX
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            fetchLogs(1);
        });
    }

    // Per-page change
    if (perPageSelect) {
        perPageSelect.addEventListener("change", function () {
            fetchLogs(1);
        });
    }

    // Refresh button
    if (refreshBtn) {
        refreshBtn.addEventListener("click", function () {
            fetchLogs(1);
        });
    }

    bindPagination();
    bindRowSelection();
});
