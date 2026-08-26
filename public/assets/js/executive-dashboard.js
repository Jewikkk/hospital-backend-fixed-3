// ==========================================
// HIMS — Healthcare Analytics / Executive Dashboard
// ==========================================

function buildEdSparkline(canvasId, data, color) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    const gradient = ctx.getContext("2d").createLinearGradient(0, 0, 0, 32);
    gradient.addColorStop(0, color + "33");
    gradient.addColorStop(1, color + "00");
    new Chart(ctx, {
        type: "line",
        data: {
            labels: data.map((_, i) => i),
            datasets: [{ data: data, borderColor: color, backgroundColor: gradient, borderWidth: 2, pointRadius: 0, tension: 0.4, fill: true }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { enabled: false } },
            scales: { x: { display: false }, y: { display: false } },
            elements: { line: { borderJoinStyle: "round" } }
        }
    });
}

buildEdSparkline("sparkReadmissionRate", [7.8, 8.0, 7.9, 8.2, 8.3, 8.5, 8.6], "#0AA66A");
buildEdSparkline("sparkALOS", [5.1, 5.0, 4.8, 4.6, 4.5, 4.3, 4.2], "#2563EB");
buildEdSparkline("sparkBedOccupancy", [80, 81, 82, 83, 84, 85, 86], "#7C5CFC");
buildEdSparkline("sparkRevenueGrowth", [8.5, 9.2, 10.1, 10.8, 11.5, 12.0, 12.4], "#D97706");
buildEdSparkline("sparkApprovalRate", [87, 88, 89, 90, 91, 92, 92.3], "#0FA98A");
buildEdSparkline("sparkSatisfaction", [91, 91.5, 92, 92.6, 93.2, 93.7, 94.1], "#E0538A");

function buildEdDonut(canvasId, data, colors, cutout) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    new Chart(ctx, {
        type: "doughnut",
        data: { datasets: [{ data: data, backgroundColor: colors, borderWidth: 0, hoverOffset: 4 }] },
        options: {
            responsive: true, maintainAspectRatio: false, cutout: cutout || "72%",
            plugins: { legend: { display: false }, tooltip: { enabled: true } }
        }
    });
}

buildEdDonut("riskDistributionDonut", [12.8, 24.2, 63.0], ["#DC2626", "#D97706", "#0AA66A"]);
buildEdDonut("bedOccupancyMiniDonut", [86, 14], ["#7C5CFC", "#EEF2F1"], "76%");
buildEdDonut("icuOccupancyMiniDonut", [72, 28], ["#DC2626", "#EEF2F1"], "76%");
buildEdDonut("erUtilizationMiniDonut", [68, 32], ["#0AA66A", "#EEF2F1"], "76%");
buildEdDonut("orUtilizationMiniDonut", [64, 36], ["#2563EB", "#EEF2F1"], "76%");
buildEdDonut("ageDistributionDonut", [12.7, 19.3, 25.7, 24.2, 13.1, 4.9], ["#94A3B8", "#7C5CFC", "#2563EB", "#0AA66A", "#D97706", "#E0538A"], "60%");
buildEdDonut("genderDistributionDonut", [58.4, 41.6], ["#2563EB", "#E0538A"], "60%");

// ---- Revenue vs Expenses trend ----

const edData = window.edChartData || {};
const revExpCtx = document.getElementById("revenueExpensesTrendChart");
if (revExpCtx) {
    new Chart(revExpCtx, {
        type: "line",
        data: {
            labels: edData.labels || ["Jun", "Jul", "Aug", "Sep", "Oct", "Nov"],
            datasets: [
                {
                    label: "Revenue",
                    data: edData.revenue || [18, 19, 20, 19.5, 21, 22],
                    borderColor: "#0AA66A", backgroundColor: "rgba(10,166,106,0.08)", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: true
                },
                {
                    label: "Expenses",
                    data: edData.expenses || [14, 14.5, 15, 14.8, 15.5, 16],
                    borderColor: "#2563EB", backgroundColor: "rgba(37,99,235,0.08)", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: true
                }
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

// ---- Readmission Trend (Last 12 Months) — combo ----

const readmitTrendCtx = document.getElementById("readmissionTrend12Chart");
if (readmitTrendCtx) {
    new Chart(readmitTrendCtx, {
        data: {
            labels: ["Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec", "Jan", "Feb", "Mar", "Apr", "May"],
            datasets: [
                { type: "bar", label: "Predicted Readmissions", data: [620, 640, 660, 700, 720, 740, 700, 730, 760, 780, 800, 820], backgroundColor: "#7C5CFC", borderRadius: 3, yAxisID: "y" },
                { type: "bar", label: "Actual Readmissions", data: [580, 600, 630, 660, 690, 700, 670, 700, 720, 740, 770, 790], backgroundColor: "#0AA66A", borderRadius: 3, yAxisID: "y" },
                { type: "line", label: "Readmission Rate (%)", data: [7.2, 7.4, 7.6, 7.9, 8.1, 8.3, 8.0, 8.2, 8.4, 8.5, 8.5, 8.6], borderColor: "#DC2626", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, yAxisID: "y1" }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
            scales: {
                y: { position: "left", ticks: { font: { size: 9 }, color: "#64748B" }, grid: { color: "#E5ECEB", drawBorder: false } },
                y1: { position: "right", ticks: { callback: (v) => v + "%", font: { size: 9 }, color: "#64748B" }, grid: { display: false, drawBorder: false } },
                x: { ticks: { font: { size: 9 }, color: "#64748B" }, grid: { display: false, drawBorder: false } }
            }
        }
    });
}
