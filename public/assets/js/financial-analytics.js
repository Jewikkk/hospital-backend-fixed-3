// ==========================================
// HIMS — Healthcare Analytics / Financial Analytics
// ==========================================

function buildFaSparkline(canvasId, data, color) {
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

buildFaSparkline("sparkRevenue", ((window.faChartData||{}).sparks||{}).revenue||[0,0,0,0,0,0,0], "#0AA66A");
buildFaSparkline("sparkExpenses", ((window.faChartData||{}).sparks||{}).expenses||[0,0,0,0,0,0,0], "#2563EB");
buildFaSparkline("sparkNetIncome", ((window.faChartData||{}).sparks||{}).netIncome||[0,0,0,0,0,0,0], "#7C5CFC");
buildFaSparkline("sparkCollectionRate", ((window.faChartData||{}).sparks||{}).collectionRate||[0,0,0,0,0,0,0], "#0FA98A");
buildFaSparkline("sparkAROutstanding", ((window.faChartData||{}).sparks||{}).arOutstanding||[0,0,0,0,0,0,0], "#E0538A");
buildFaSparkline("sparkAvgRevenue", ((window.faChartData||{}).sparks||{}).avgRevenue||[0,0,0,0,0,0,0], "#D97706");

function buildFaDonut(canvasId, data, colors, cutout) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    new Chart(ctx, {
        type: "doughnut",
        data: { datasets: [{ data: data, backgroundColor: colors, borderWidth: 0, hoverOffset: 4 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: cutout || "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

buildFaDonut("revenueByCategoryDonut", ((window.faChartData||{}).donuts||{}).revenueByCategory||[0,0,0,0,0,0], ["#0AA66A", "#0FA98A", "#7C5CFC", "#D97706", "#2563EB", "#94A3B8"]);
buildFaDonut("expenseBreakdownDonut", ((window.faChartData||{}).donuts||{}).expenseBreakdown||[0,0,0,0,0,0], ["#0AA66A", "#2563EB", "#D97706", "#7C5CFC", "#0FA98A", "#94A3B8"]);
buildFaDonut("payorMixDonut", ((window.faChartData||{}).donuts||{}).payorMix||[0,0,0,0,100], ["#0AA66A", "#0FA98A", "#D97706", "#2563EB", "#94A3B8"]);

// ---- Revenue Overview (combo bar + line) ----

const faData = window.faChartData || {};
const revOverviewCtx = document.getElementById("revenueOverviewChart");
if (revOverviewCtx) {
    new Chart(revOverviewCtx, {
        data: {
            labels: faData.labels || [],
            datasets: [
                { type: "bar", label: "Revenue", data: faData.revenue || [], backgroundColor: "#0AA66A", borderRadius: 4 },
                { type: "bar", label: "Expenses", data: faData.expenses || [], backgroundColor: "#0FA98A", borderRadius: 4 },
                { type: "line", label: "Net Income", data: (faData.revenue || []).map((r, i) => r - (faData.expenses || [])[i]), borderColor: "#0B3D2E", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2 }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
            scales: {
                y: { ticks: { callback: (v) => "\u20B1" + v + "M", font: { size: 9 }, color: "#64748B" }, grid: { color: "#E5ECEB", drawBorder: false } },
                x: { ticks: { font: { size: 9 }, color: "#64748B" }, grid: { display: false, drawBorder: false } }
            }
        }
    });
}

// ---- Revenue Trend (Last 12 Months) ----

const revTrendCtx = document.getElementById("revenueTrend12Chart");
if (revTrendCtx) {
    new Chart(revTrendCtx, {
        type: "line",
        data: {
            labels: faData.labels || [],
            datasets: [{
                data: faData.revenue || [],
                borderColor: "#0AA66A", backgroundColor: "rgba(10,166,106,0.08)", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: true
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
            scales: {
                y: { ticks: { callback: (v) => "\u20B1" + v + "M", font: { size: 9 }, color: "#64748B" }, grid: { color: "#E5ECEB", drawBorder: false } },
                x: { ticks: { font: { size: 9 }, color: "#64748B" }, grid: { display: false, drawBorder: false } }
            }
        }
    });
}

// ---- Cash Flow Summary (bar) ----

const cashFlowCtx = document.getElementById("cashFlowChart");
if (cashFlowCtx) {
    new Chart(cashFlowCtx, {
        type: "bar",
        data: {
            labels: ["Cash Inflows", "Cash Outflows", "Net Cash Flow"],
            datasets: [{
                data: faData.cashflow||[],
                backgroundColor: ["#0AA66A", "#DC2626", "#0AA66A"],
                borderRadius: 6,
                maxBarThickness: 60
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { callback: (v) => "\u20B1" + v + "M", font: { size: 9 }, color: "#64748B" }, grid: { color: "#E5ECEB", drawBorder: false } },
                x: { ticks: { font: { size: 10 }, color: "#64748B" }, grid: { display: false, drawBorder: false } }
            }
        }
    });
}
