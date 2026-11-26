// ==========================================
// HIMS — Billing & Discharge / Discharge Clearance
// ==========================================

// Real chart data injected from BillingController (falls back to zeros).
const dischargeChart = window.dischargeChartData || {};

const fallbackSeries = [0, 0, 0, 0, 0, 0, 0];
const seriesOf = function (value) {
    return Array.isArray(value) && value.length > 0 ? value : fallbackSeries;
};

// ---- Small helper to build sparkline (mini line) charts ----

function buildDcSparkline(canvasId, data, color) {

    const ctx = document.getElementById(canvasId);

    if (!ctx) return;

    const gradient = ctx.getContext("2d").createLinearGradient(0, 0, 0, 32);

    gradient.addColorStop(0, color + "33");
    gradient.addColorStop(1, color + "00");

    new Chart(ctx, {

        type: "line",

        data: {
            labels: data.map((_, i) => i),
            datasets: [{
                data: data,
                borderColor: color,
                backgroundColor: gradient,
                borderWidth: 2,
                pointRadius: 0,
                tension: 0.4,
                fill: true
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { enabled: false } },
            scales: {
                x: { display: false },
                y: { display: false }
            },
            elements: { line: { borderJoinStyle: "round" } }
        }

    });

}

buildDcSparkline("sparkWaiting", seriesOf(dischargeChart.waiting), "#7C5CFC");
buildDcSparkline("sparkReady", seriesOf(dischargeChart.ready), "#0AA66A");
buildDcSparkline("sparkBilling", seriesOf(dischargeChart.waiting), "#F59E0B");
buildDcSparkline("sparkInsurance", seriesOf(dischargeChart.insurance), "#2563EB");
buildDcSparkline("sparkPharmacy", seriesOf(dischargeChart.pharmacy), "#D62828");
buildDcSparkline("sparkAvgTime", seriesOf(dischargeChart.avgTimeHours), "#0AA6C9");

// ---- Clearance Status Overview — Donut Chart ----

const statusSlices = Array.isArray(window.dischargeChartData && window.dischargeChartData.statusDonut)
    ? window.dischargeChartData.statusDonut
    : [];
const statusDonutLabels = statusSlices.length > 0 ? statusSlices.map(function (s) { return s.name; }) : ["No clearances"];
const statusDonutValues = statusSlices.length > 0 ? statusSlices.map(function (s) { return s.value; }) : [0];
const statusDonutColors = statusSlices.length > 0
    ? statusSlices.map(function (s) { return s.color; })
    : ["#94A3B8"];

const clearanceStatusCtx = document.getElementById("clearanceStatusDonut");

if (clearanceStatusCtx) {

    new Chart(clearanceStatusCtx, {

        type: "doughnut",

        data: {
            labels: statusDonutLabels,
            datasets: [{
                data: statusDonutValues,
                backgroundColor: statusDonutColors,
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "68%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}

// ---- Average Clearance Time (line chart) ----

const clearanceTimeLabels = Array.isArray(dischargeChart.labels) && dischargeChart.labels.length > 0
    ? dischargeChart.labels
    : ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

const avgClearanceCtx = document.getElementById("avgClearanceTimeChart");

if (avgClearanceCtx) {

    new Chart(avgClearanceCtx, {

        type: "line",

        data: {
            labels: clearanceTimeLabels,
            datasets: [{
                data: seriesOf(dischargeChart.avgTimeHours),
                borderColor: "#0AA66A",
                backgroundColor: "rgba(10,166,106,0.06)",
                borderWidth: 3,
                tension: 0.4,
                pointRadius: 3,
                pointBackgroundColor: "#0AA66A",
                pointBorderColor: "#fff",
                pointBorderWidth: 2,
                fill: true
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: (v) => v + " hrs",
                        font: { size: 10 },
                        color: "#64748B"
                    },
                    grid: { color: "#E5ECEB", drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 10 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                }
            }
        }

    });

}

// ---- Live search, filters, and pagination (AJAX) ----
// ---- Patient row selection -> updates the Patient Clearance Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    let tableWrap = document.getElementById("dcTableWrap");
    let panelSlot = document.getElementById("dcPanelSlot");
    const filterForm = document.getElementById("dischargeFilters");

    let searchTimer = null;
    let loadCounter = 0;
    let currentPage = 1;
    let selectedClearanceId = null;

    // The server returns the table and the detail panel in one payload, so the
    // highlighted row, the panel and its Finalize action always describe the
    // same patient. Previously row click only toggled a CSS class, leaving the
    // panel (and the header's Finalize button) pointing at the first row.
    function applyClearanceResults(html) {
        const parsed = new DOMParser().parseFromString(html, "text/html");

        [["dcTableWrap", "tableWrap"], ["dcPanelSlot", "panelSlot"]].forEach(function (pair) {
            const incoming = parsed.getElementById(pair[0]);
            const current = pair[0] === "dcTableWrap" ? tableWrap : panelSlot;
            if (incoming && current && current.parentNode) {
                current.replaceWith(document.importNode(incoming, true));
                if (pair[0] === "dcTableWrap") tableWrap = document.getElementById("dcTableWrap");
                else panelSlot = document.getElementById("dcPanelSlot");
            }
        });
    }

    function loadClearances(page, clearanceId) {

        if (!tableWrap || !filterForm) return;

        const params = new URLSearchParams(new FormData(filterForm));

        for (const [key, value] of Array.from(params.entries())) {
            if (value === "") params.delete(key);
        }

        // undefined = keep the current page (row click); a number = go there.
        if (page !== undefined) {
            currentPage = (page && page > 1) ? page : 1;
        }

        if (currentPage > 1) {
            params.set("page", currentPage);
        } else {
            params.delete("page");
        }

        // A filter change drops the selection: the previously selected row may
        // no longer be in the result set.
        if (page !== undefined) {
            if (clearanceId) params.set("clearance_id", clearanceId);
            else params.delete("clearance_id");
        } else {
            if (clearanceId) params.set("clearance_id", clearanceId);
        }
        selectedClearanceId = clearanceId || null;

        const url = filterForm.action + (params.toString() ? "?" + params.toString() : "");
        const requestId = ++loadCounter;

        var skel = window.HIMSkeleton ? window.HIMSkeleton.table(tableWrap, 6, 6) : null;

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                if (requestId !== loadCounter) return;
                applyClearanceResults(html);
            })
            .catch(function () {})
            .finally(function () {
                if (skel) skel.stop();
                if (requestId === loadCounter) {
                    tableWrap.classList.remove("table-loading");
                }
            });

    }

    // Search input: live results as you type (debounce 300ms)
    const searchInput = filterForm ? filterForm.querySelector('input[name="search"]') : null;

    if (searchInput) {
        searchInput.addEventListener("input", function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { loadClearances(1); }, 300);
        });
    }

    // Filter fields: apply instantly on change
    if (filterForm) {
        filterForm.querySelectorAll('select[name="status"], select[name="physician"], select[name="department"], input[name="date_from"], input[name="date_to"]')
            .forEach(function (field) {
                field.addEventListener("change", function () { loadClearances(1); });
            });
    }

    // Prevent full form submit
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            loadClearances(1);
        });
    }

    // Pagination (delegated, since buttons are re-rendered by AJAX)
    document.addEventListener("click", function (e) {

        const btn = e.target.closest(".dc-pagination button");

        if (!btn || btn.disabled || btn.classList.contains("disabled")) return;

        const page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadClearances(page);

    });

    // Patient row selection: re-render the panel from the server so the
    // details and the Finalize action follow the row that was clicked.
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".dc-table tbody tr[data-clearance-id]");

        if (!row) return;
        if (e.target.closest("button, a, form")) return;

        const clearanceId = row.getAttribute("data-clearance-id");
        if (!clearanceId || clearanceId === selectedClearanceId) return;

        document.querySelectorAll(".dc-table tbody tr").forEach(function (r) {
            r.classList.remove("selected");
        });
        row.classList.add("selected");

        loadClearances(undefined, clearanceId);

    });

});