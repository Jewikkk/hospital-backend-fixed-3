// ==========================================
// HIMS — Healthcare Analytics / Readmission Intelligence
// ==========================================

function buildRiDonut(canvasId, data, colors, cutout) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    new Chart(ctx, {
        type: "doughnut",
        data: { datasets: [{ data: data, backgroundColor: colors, borderWidth: 0, hoverOffset: 4 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: cutout || "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

buildRiDonut("riskDistributionDonut", [12.4, 34.9, 52.7], ["#DC2626", "#D97706", "#0AA66A"]);
buildRiDonut("riAgeDonut", [2.1, 9.7, 24.7, 33.6, 27.9], ["#94A3B8", "#7C5CFC", "#2563EB", "#0AA66A", "#D97706"], "60%");
buildRiDonut("riGenderDonut", [52.6, 47.4], ["#2563EB", "#E0538A"], "60%");

// ---- 30-Day Readmission Trend (combo) ----

const riData = window.riChartData || {};
const readmit30Ctx = document.getElementById("readmission30DayChart");
if (readmit30Ctx) {
    new Chart(readmit30Ctx, {
        data: {
            labels: riData.labels || ["May 02", "May 06", "May 10", "May 14", "May 18", "May 22", "May 26", "May 30"],
            datasets: [
                { type: "line", label: "Actual Readmissions", data: riData.readmissions || [24, 28, 26, 32, 30, 35, 33, 38], borderColor: "#2563EB", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, yAxisID: "y" },
                { type: "line", label: "Predicted Readmissions", data: (riData.readmissions || []).map(v => Math.round(v * 0.93)), borderColor: "#7C5CFC", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, yAxisID: "y" },
                { type: "line", label: "Readmission Rate (%)", data: (riData.readmissions || []).map(v => +(v / 2.8).toFixed(1)), borderColor: "#DC2626", backgroundColor: "transparent", borderWidth: 2, borderDash: [4, 3], tension: 0.4, pointRadius: 2, yAxisID: "y1" }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
            scales: {
                y: { position: "left", beginAtZero: true, ticks: { font: { size: 9 }, color: "#64748B" }, grid: { color: "#E5ECEB", drawBorder: false } },
                y1: { position: "right", ticks: { callback: (v) => v + "%", font: { size: 9 }, color: "#64748B" }, grid: { display: false, drawBorder: false } },
                x: { ticks: { font: { size: 9 }, color: "#64748B" }, grid: { display: false, drawBorder: false } }
            }
        }
    });
}
