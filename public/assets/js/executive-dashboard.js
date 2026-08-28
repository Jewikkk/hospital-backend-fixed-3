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

buildEdSparkline("sparkReadmissionRate", ((window.edChartData||{}).sparks||{}).readmissionRate||[0,0,0,0,0,0,0], "#0AA66A");
buildEdSparkline("sparkALOS", ((window.edChartData||{}).sparks||{}).alos||[0,0,0,0,0,0,0], "#2563EB");
buildEdSparkline("sparkBedOccupancy", ((window.edChartData||{}).sparks||{}).bedOccupancy||[0,0,0,0,0,0,0], "#7C5CFC");
buildEdSparkline("sparkRevenueGrowth", ((window.edChartData||{}).sparks||{}).revenueGrowth||[0,0,0,0,0,0,0], "#D97706");
buildEdSparkline("sparkApprovalRate", ((window.edChartData||{}).sparks||{}).approvalRate||[0,0,0,0,0,0,0], "#0FA98A");
buildEdSparkline("sparkSatisfaction", ((window.edChartData||{}).sparks||{}).satisfaction||[0,0,0,0,0,0,0], "#E0538A");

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

buildEdDonut("riskDistributionDonut", ((window.edChartData||{}).donuts||{}).riskDistribution||[0,0,100], ["#DC2626", "#D97706", "#0AA66A"]);
buildEdDonut("bedOccupancyMiniDonut", ((window.edChartData||{}).donuts||{}).bedOccupancy||[0,100], ["#7C5CFC", "#EEF2F1"], "76%");
buildEdDonut("icuOccupancyMiniDonut", ((window.edChartData||{}).donuts||{}).icuOccupancy||[0,100], ["#DC2626", "#EEF2F1"], "76%");
buildEdDonut("erUtilizationMiniDonut", ((window.edChartData||{}).donuts||{}).erUtilization||[0,100], ["#0AA66A", "#EEF2F1"], "76%");
buildEdDonut("orUtilizationMiniDonut", ((window.edChartData||{}).donuts||{}).orUtilization||[0,100], ["#2563EB", "#EEF2F1"], "76%");
buildEdDonut("ageDistributionDonut", ((window.edChartData||{}).donuts||{}).ageDistribution||[0,0,0,0,0,0], ["#94A3B8", "#7C5CFC", "#2563EB", "#0AA66A", "#D97706", "#E0538A"], "60%");
buildEdDonut("genderDistributionDonut", ((window.edChartData||{}).donuts||{}).genderDistribution||[0,100], ["#2563EB", "#E0538A"], "60%");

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
                    data: edData.revenue || [],
                    borderColor: "#0AA66A", backgroundColor: "rgba(10,166,106,0.08)", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: true
                },
                {
                    label: "Expenses",
                    data: edData.expenses || [],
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
            labels: edData.readmissionLabels||[],
            datasets: [
                { type: "bar", label: "Predicted Readmissions", data: edData.readmissionPredicted||[], backgroundColor: "#7C5CFC", borderRadius: 3, yAxisID: "y" },
                { type: "bar", label: "Actual Readmissions", data: edData.readmissionActual||[], backgroundColor: "#0AA66A", borderRadius: 3, yAxisID: "y" },
                { type: "line", label: "Readmission Rate (%)", data: edData.readmissionRate||[], borderColor: "#DC2626", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, yAxisID: "y1" }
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
