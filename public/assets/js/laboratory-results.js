// ==========================================
// HIMS — Laboratory Results
// ==========================================

// Real chart data injected from EmrController (falls back to zeros).
const labChart = window.labChartData || {};

const fallbackSeries = [0, 0, 0, 0, 0, 0, 0];
const seriesOf = function (value) {
    return Array.isArray(value) && value.length > 0 ? value : fallbackSeries;
};

const labDayLabels = Array.isArray(labChart.dailyLabels) && labChart.dailyLabels.length > 0
    ? labChart.dailyLabels
    : ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
const dailyLabTotals = seriesOf(labChart.dailyTotals);

// ---- Daily Laboratory Tests (bar) ----

const dailyLabTestsCtx = document.getElementById("dailyLabTestsChart");

if (dailyLabTestsCtx) {

    new Chart(dailyLabTestsCtx, {

        type: "bar",

        data: {
            labels: labDayLabels,
            datasets: [{
                data: dailyLabTotals,
                backgroundColor: "#0AA66A",
                borderRadius: 6,
                maxBarThickness: 42
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                datalabels: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    suggestedMax: Math.max(...dailyLabTotals, 4),
                    ticks: { precision: 0, font: { size: 11 }, color: "#64748B" },
                    grid: { color: "#E5ECEB", drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 11 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                }
            }
        }

    });

}

// ---- Test Category Distribution (donut) ----

const testCategoryDonutCtx = document.getElementById("testCategoryDonutChart");
const donutData = labChart.donut || {};
const donutLabels = Array.isArray(donutData.labels) && donutData.labels.length > 0 ? donutData.labels : ["No requests"];
const donutCounts = seriesOf(donutData.counts);
const donutColors = Array.isArray(donutData.colors) && donutData.colors.length > 0 ? donutData.colors : ["#94A3B8"];

if (testCategoryDonutCtx) {

    new Chart(testCategoryDonutCtx, {

        type: "doughnut",

        data: {
            labels: donutLabels,
            datasets: [{
                data: donutCounts,
                backgroundColor: donutColors,
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: true,
            cutout: "72%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}

// ---- Small helper to build sparkline (mini line) charts ----

function buildLabSparkline(canvasId, data, color) {

    const ctx = document.getElementById(canvasId);

    if (!ctx) return;

    const gradient = ctx.getContext("2d").createLinearGradient(0, 0, 0, 40);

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

buildLabSparkline("totalTestsSparkline", seriesOf(labChart.sparkTotal), "#0AA66A");
buildLabSparkline("pendingTestsSparkline", seriesOf(labChart.sparkPending), "#F59E0B");
buildLabSparkline("processingSparkline", seriesOf(labChart.sparkProcessing), "#8B5CF6");
buildLabSparkline("releasedSparkline", seriesOf(labChart.sparkReleased), "#0AA66A");
buildLabSparkline("criticalSparkline", seriesOf(labChart.sparkCritical), "#D62828");

// ---- Live search + filter + pagination (AJAX) ----

document.addEventListener("DOMContentLoaded", function () {

    var tableWrap = document.getElementById("labTableWrap");
    var previewSlot = document.getElementById("labPreviewSlot");
    var filterForm = document.getElementById("labListFilters");

    if (!tableWrap || !filterForm) return;

    var searchTimer = null;
    var loadCounter = 0;
    var selectedRequestId = null;

    function loadLabResults(page, previewRequest) {

        var params = new URLSearchParams(new FormData(filterForm));

        if (page && page > 1) {
            params.set("page", page);
        } else {
            params.delete("page");
        }

        // Keep the selected request in the URL so a filter or page change
        // re-renders the preview for it server-side rather than leaving the
        // card describing a request the filtered table is no longer showing.
        if (previewRequest) {
            params.set("preview_lab", previewRequest);
        } else if (selectedRequestId) {
            params.set("preview_lab", selectedRequestId);
        } else {
            params.delete("preview_lab");
        }

        var url = filterForm.action + (params.toString() ? "?" + params.toString() : "");
        var requestId = ++loadCounter;

        var skel = window.HIMSkeleton ? window.HIMSkeleton.table(tableWrap, 6, 6) : null;

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                if (requestId !== loadCounter) return;

                // The server returns the table and the preview card as two
                // sibling fragments. Splitting them is what stops a click from
                // showing the new patient's identity over the previous
                // patient's results.
                var doc = new DOMParser().parseFromString(html, "text/html");
                var tableFragment = doc.querySelector("#labTableFragment");
                var previewFragment = doc.querySelector("#labPreviewFragment");

                if (tableFragment) {
                    tableWrap.innerHTML = "";
                    tableWrap.appendChild(document.importNode(tableFragment, true));
                }

                var renderedCard = previewFragment
                    ? previewFragment.querySelector("#lab-preview-card")
                    : null;

                if (previewSlot && renderedCard) {
                    previewSlot.innerHTML = "";
                    previewSlot.appendChild(document.importNode(renderedCard, true));
                }
            })
            .catch(function () {})
            .finally(function () {
                if (skel) skel.stop();
                if (requestId === loadCounter) {
                    tableWrap.classList.remove("table-loading");
                }
            });

    }

    var searchInput = filterForm.querySelector('input[name="search"]');

    if (searchInput) {
        searchInput.addEventListener("input", function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { loadLabResults(1); }, 300);
        });
    }

    filterForm.querySelectorAll('select[name="test_type"], select[name="status"], select[name="priority"]')
        .forEach(function (select) {
            select.addEventListener("change", function () { loadLabResults(1); });
        });

    filterForm.addEventListener("submit", function (e) {
        e.preventDefault();
        loadLabResults(1);
    });

    document.addEventListener("click", function (e) {

        var btn = e.target.closest(".page-btn");

        if (!btn || btn.disabled) return;

        var page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadLabResults(page);

    });

    // ---- Lab row selection -> re-renders the preview card server-side ----
    // The old handler patched 11 identity fields from data-* attributes and
    // never re-rendered the results table, so clicking a row showed the new
    // patient's name above the previous patient's results. It also hardcoded
    // the admission number to "-", erasing what the server had rendered, and
    // left an on-screen note explaining that the table was stale.
    //
    // The card is a partial now; clicking reloads table + card together and
    // replaces both.
    document.addEventListener("click", function(e){
        if(e.target.closest("a.lab-req-link") || e.target.closest("a.lab-action-btn")) return;
        var row = e.target.closest(".lab-row");
        if(!row) return;

        document.querySelectorAll(".lab-row.row-selected").forEach(function(r){ r.classList.remove("row-selected"); });
        row.classList.add("row-selected");

        var requestId = row.getAttribute("data-request-id");
        if(!requestId) return;

        selectedRequestId = requestId;
        loadLabResults(1, requestId);

        try {
            if(row.dataset.patientId){
                localStorage.setItem('emr_last_patient_id', row.dataset.patientId);
                sessionStorage.setItem('emr_last_patient_id', row.dataset.patientId);
            }
        } catch(ex){}
    });

});