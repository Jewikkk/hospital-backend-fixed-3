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

// ---- Patient row selection -> updates the Patient Clearance Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const rows = document.querySelectorAll(".dc-table tbody tr");

    rows.forEach(function (row) {

        row.addEventListener("click", function (e) {

            if (e.target.closest("button")) return;

            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");

        });

    });

});