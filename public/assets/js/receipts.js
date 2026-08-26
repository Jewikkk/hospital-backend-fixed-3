// ==========================================
// HIMS — Billing & Discharge / Receipts
// ==========================================

// Real chart data injected from BillingController (falls back to zeros).
const receiptsChart = window.receiptsChartData || {};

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

function buildRcSparkline(canvasId, data, color) {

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

buildRcSparkline("sparkIssued", seriesOf(receiptsChart.issuedTrend), "#0AA66A");
buildRcSparkline("sparkTotalAmount", seriesOf(receiptsChart.amountTrend), "#2563EB");
buildRcSparkline("sparkMonthReceipts", seriesOf(receiptsChart.issued), "#F59E0B");
buildRcSparkline("sparkMonthAmount", seriesOf(receiptsChart.amount), "#7C5CFC");
buildRcSparkline("sparkRefunds", seriesOf(receiptsChart.refundsTrend), "#0AA6C9");
buildRcSparkline("sparkAverage", seriesOf(receiptsChart.average), "#D69E2E");

// ---- Receipts Trend (line: Receipts vs Refunds) ----

const receiptsLabels = Array.isArray(receiptsChart.labels) && receiptsChart.labels.length > 0
    ? receiptsChart.labels
    : ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

const receiptsTrendCtx = document.getElementById("receiptsTrendChart");

if (receiptsTrendCtx) {

    new Chart(receiptsTrendCtx, {

        type: "line",

        data: {
            labels: receiptsLabels,
            datasets: [{
                label: "Receipts",
                data: seriesOf(receiptsChart.amount),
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

// ---- Receipt by Payment Method — Donut Chart ----

const methodSlices = Array.isArray(window.receiptsChartData && window.receiptsChartData.methodDonut)
    ? window.receiptsChartData.methodDonut
    : [];
const methodDonutLabels = methodSlices.length > 0 ? methodSlices.map(function (s) { return s.name; }) : ["No receipts"];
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

// ---- Receipt row selection -> updates the Receipt Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const rows = document.querySelectorAll(".rc-table tbody tr");

    rows.forEach(function (row) {

        row.addEventListener("click", function (e) {

            if (e.target.closest("button") || e.target.closest("a")) return;

            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");

        });

    });

});