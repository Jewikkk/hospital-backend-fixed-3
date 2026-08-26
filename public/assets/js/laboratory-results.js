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
    var filterForm = document.getElementById("labListFilters");

    if (!tableWrap || !filterForm) return;

    var searchTimer = null;
    var loadCounter = 0;

    function loadLabResults(page) {

        var params = new URLSearchParams(new FormData(filterForm));

        if (page && page > 1) {
            params.set("page", page);
        } else {
            params.delete("page");
        }

        var url = filterForm.action + (params.toString() ? "?" + params.toString() : "");
        var requestId = ++loadCounter;

        tableWrap.classList.add("table-loading");

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                if (requestId !== loadCounter) return;
                tableWrap.innerHTML = html;
            })
            .catch(function () {})
            .finally(function () {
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

});