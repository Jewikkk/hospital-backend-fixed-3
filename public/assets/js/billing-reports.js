// ==========================================
// HIMS — Billing & Discharge / Billing Reports
// ==========================================

// Real chart data injected from BillingController (falls back to zeros).
const reportsChart = window.billingReportsChartData || {};

const fallbackSeries = [0, 0, 0, 0, 0, 0, 0];
const seriesOf = function (value) {
    return Array.isArray(value) && value.length > 0 ? value : fallbackSeries;
};

const moneyTick = function (value) {
    if (Math.abs(value) >= 1e6) return "\u20B1" + (value / 1e6).toFixed(1).replace(/\.0$/, "") + "M";
    if (Math.abs(value) >= 1e3) return "\u20B1" + Math.round(value / 1e3) + "K";
    return "\u20B1" + value;
};

const slicesOf = function (value, emptyLabel) {
    const slices = Array.isArray(value) ? value : [];
    if (slices.length === 0) {
        return { labels: [emptyLabel], values: [0], colors: ["#94A3B8"] };
    }
    return {
        labels: slices.map(function (s) { return s.name; }),
        values: slices.map(function (s) { return s.value; }),
        colors: slices.map(function (s) { return s.color; })
    };
};

// ---- Small helper to build sparkline (mini line) charts ----

function buildBrSparkline(canvasId, data, color) {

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

buildBrSparkline("sparkBilled", seriesOf(reportsChart.billed), "#0AA66A");
buildBrSparkline("sparkCollections", seriesOf(reportsChart.collected), "#2563EB");
buildBrSparkline("sparkOutstanding", seriesOf(reportsChart.outstanding), "#F59E0B");
buildBrSparkline("sparkRefunds", seriesOf(reportsChart.refunds), "#7C5CFC");
buildBrSparkline("sparkRate", seriesOf(reportsChart.rate), "#0FA98A");
buildBrSparkline("sparkAvgBill", seriesOf(reportsChart.avgBill), "#0AA6C9");

// ---- Billing vs Collections Trend (line) ----

const trendLabels = Array.isArray(reportsChart.labels) && reportsChart.labels.length > 0
    ? reportsChart.labels
    : ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

const billingTrendCtx = document.getElementById("billingTrendChart");

if (billingTrendCtx) {

    new Chart(billingTrendCtx, {

        type: "line",

        data: {
            labels: trendLabels,
            datasets: [
                {
                    label: "Billed Amount",
                    data: seriesOf(reportsChart.billed),
                    borderColor: "#0AA66A",
                    backgroundColor: "transparent",
                    borderWidth: 3,
                    tension: 0.4,
                    pointRadius: 3,
                    fill: false
                },
                {
                    label: "Collection Amount",
                    data: seriesOf(reportsChart.collected),
                    borderColor: "#2563EB",
                    backgroundColor: "transparent",
                    borderWidth: 2.5,
                    tension: 0.4,
                    pointRadius: 3,
                    fill: false
                }
            ]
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

// ---- Small helper to build a compact donut chart ----

function buildBrDonut(canvasId, data, colors, cutout, labels) {

    const ctx = document.getElementById(canvasId);

    if (!ctx) return;

    new Chart(ctx, {

        type: "doughnut",

        data: {
            labels: Array.isArray(labels) ? labels : [],
            datasets: [{
                data: data,
                backgroundColor: colors,
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: cutout || "70%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}

const deptDonut = slicesOf(reportsChart.deptDonut, "No departments");
buildBrDonut("revenueByDeptDonut", deptDonut.values, deptDonut.colors, "70%", deptDonut.labels);

const payerDonut = slicesOf(reportsChart.payerDonut, "No payments");
buildBrDonut("topPayerDonut", payerDonut.values, payerDonut.colors, "70%", payerDonut.labels);

const methodDonut = slicesOf(reportsChart.methodDonut, "No payments");
buildBrDonut("paymentMethodDonut", methodDonut.values, methodDonut.colors, "70%", methodDonut.labels);

const statusDonut = slicesOf(reportsChart.statusDonut, "No invoices");
buildBrDonut("billingStatusDonut", statusDonut.values, statusDonut.colors, "68%", statusDonut.labels);