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

buildFaSparkline("sparkRevenue", [20.5, 21.2, 21.8, 22.6, 23.1, 23.7, 24.25], "#0AA66A");
buildFaSparkline("sparkExpenses", [15.8, 16.1, 16.5, 16.9, 17.2, 17.5, 17.68], "#2563EB");
buildFaSparkline("sparkNetIncome", [4.7, 5.1, 5.3, 5.7, 5.9, 6.2, 6.57], "#7C5CFC");
buildFaSparkline("sparkCollectionRate", [88, 89, 90, 91, 92, 93, 93.6], "#0FA98A");
buildFaSparkline("sparkAROutstanding", [3.55, 3.48, 3.4, 3.35, 3.3, 3.27, 3.25], "#E0538A");
buildFaSparkline("sparkAvgRevenue", [16.2, 16.6, 17.1, 17.6, 18.0, 18.5, 18.94], "#D97706");

function buildFaDonut(canvasId, data, colors, cutout) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    new Chart(ctx, {
        type: "doughnut",
        data: { datasets: [{ data: data, backgroundColor: colors, borderWidth: 0, hoverOffset: 4 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: cutout || "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

buildFaDonut("revenueByCategoryDonut", [46.4, 25.3, 11.3, 7.5, 5.4, 4.1], ["#0AA66A", "#0FA98A", "#7C5CFC", "#D97706", "#2563EB", "#94A3B8"]);
buildFaDonut("expenseBreakdownDonut", [44.4, 22.2, 10.6, 8.2, 5.5, 9.1], ["#0AA66A", "#2563EB", "#D97706", "#7C5CFC", "#0FA98A", "#94A3B8"]);
buildFaDonut("payorMixDonut", [28.2, 33.5, 18.8, 17.0, 2.5], ["#0AA66A", "#0FA98A", "#D97706", "#2563EB", "#94A3B8"]);

// ---- Revenue Overview (combo bar + line) ----

const faData = window.faChartData || {};
const revOverviewCtx = document.getElementById("revenueOverviewChart");
if (revOverviewCtx) {
    new Chart(revOverviewCtx, {
        data: {
            labels: faData.labels || ["May 01", "May 06", "May 11", "May 16", "May 21", "May 26", "May 31"],
            datasets: [
                { type: "bar", label: "Revenue", data: faData.revenue || [2.1, 2.4, 2.2, 2.6, 2.3, 2.7, 2.9], backgroundColor: "#0AA66A", borderRadius: 4 },
                { type: "bar", label: "Expenses", data: faData.expenses || [1.5, 1.6, 1.55, 1.7, 1.6, 1.75, 1.8], backgroundColor: "#0FA98A", borderRadius: 4 },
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
            labels: faData.labels || ["Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec", "Jan", "Feb", "Mar", "Apr", "May"],
            datasets: [{
                data: faData.revenue || [18.2, 18.8, 19.5, 19.1, 20.2, 20.8, 20.3, 21.5, 22.1, 21.8, 23.2, 24.25],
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
                data: [26.78, 18.24, 8.55],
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
