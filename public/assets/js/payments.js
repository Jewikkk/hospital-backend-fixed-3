// ==========================================
// HIMS — Billing & Discharge / Payments
// ==========================================

// Real chart data injected from BillingController (falls back to zeros).
const paymentsChart = window.paymentsChartData || {};

const fallbackSeries = [0, 0, 0, 0, 0, 0, 0];
const seriesOf = function (value) {
    return Array.isArray(value) && value.length > 0 ? value : fallbackSeries;
};

const moneyTick = function (value) {
    if (Math.abs(value) >= 1e6) return "\u20B1" + (value / 1e6).toFixed(1).replace(/\.0$/, "") + "M";
    if (Math.abs(value) >= 1e3) return "\u20B1" + Math.round(value / 1e3) + "K";
    return "\u20B1" + value;
};

// ---- Small helper to build sparkline (mini line) charts ----

function buildPaySparkline(canvasId, data, color) {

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

buildPaySparkline("sparkCollections", seriesOf(paymentsChart.collections), "#0AA66A");
buildPaySparkline("sparkSuccess", seriesOf(paymentsChart.success), "#2563EB");
buildPaySparkline("sparkPending", seriesOf(paymentsChart.pending), "#F59E0B");
buildPaySparkline("sparkRefunds", seriesOf(paymentsChart.refunds), "#D62828");
buildPaySparkline("sparkAverage", seriesOf(paymentsChart.average), "#7C5CFC");
buildPaySparkline("sparkProcessing", seriesOf(paymentsChart.processing), "#0AA6C9");

// ---- Collections Overview (line: Collections vs Refunds) ----

const collectionsLabels = Array.isArray(paymentsChart.labels) && paymentsChart.labels.length > 0
    ? paymentsChart.labels
    : ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

const collectionsCtx = document.getElementById("collectionsOverviewChart");

if (collectionsCtx) {

    new Chart(collectionsCtx, {

        type: "line",

        data: {
            labels: collectionsLabels,
            datasets: [{
                label: "Collections",
                data: seriesOf(paymentsChart.collections),
                borderColor: "#0AA66A",
                backgroundColor: "rgba(10,166,106,0.06)",
                borderWidth: 3,
                tension: 0.4,
                pointRadius: 3,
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
                        callback: moneyTick,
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

// ---- Payment Method Distribution — Donut Chart ----

const methodSlices = Array.isArray(window.paymentsChartData && window.paymentsChartData.methodDonut)
    ? window.paymentsChartData.methodDonut
    : [];
const methodDonutLabels = methodSlices.length > 0 ? methodSlices.map(function (s) { return s.name; }) : ["No payments"];
const methodDonutValues = methodSlices.length > 0 ? methodSlices.map(function (s) { return s.value; }) : [0];
const methodDonutColors = methodSlices.length > 0
    ? methodSlices.map(function (s) { return s.color; })
    : ["#94A3B8"];

const methodDonutCtx = document.getElementById("paymentMethodDonut");

if (methodDonutCtx) {

    new Chart(methodDonutCtx, {

        type: "doughnut",

        data: {
            labels: methodDonutLabels,
            datasets: [{
                data: methodDonutValues,
                backgroundColor: methodDonutColors,
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "70%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}

// ---- Transaction row selection -> updates the Payment Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const rows = document.querySelectorAll(".pay-table tbody tr");

    rows.forEach(function (row) {

        row.addEventListener("click", function (e) {

            if (e.target.closest("button") || e.target.closest("a")) return;

            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");

        });

    });

});