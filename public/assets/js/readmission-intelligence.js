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

const riDataEarly = window.riChartData || {};
buildRiDonut("riskDistributionDonut", (riDataEarly.riskBands && riDataEarly.riskBands.some(v => v > 0) ? riDataEarly.riskBands : [0, 0, 1]), ["#DC2626", "#D97706", "#0AA66A"]);
buildRiDonut("riAgeDonut", [2.1, 9.7, 24.7, 33.6, 27.9], ["#94A3B8", "#7C5CFC", "#2563EB", "#0AA66A", "#D97706"], "60%");
buildRiDonut("riGenderDonut", [52.6, 47.4], ["#2563EB", "#E0538A"], "60%");

// ---- 30-Day Readmission Trend (combo) ----

const riData = window.riChartData || {};
const readmit30Ctx = document.getElementById("readmission30DayChart");
if (readmit30Ctx) {
    const riTotals = riData.totals || [];
    const riRate = (riData.readmissions || []).map((v, i) => {
        const total = riTotals[i] || 0;
        return total > 0 ? +((v / total) * 100).toFixed(1) : 0;
    });
    new Chart(readmit30Ctx, {
        data: {
            labels: riData.labels || [],
            datasets: [
                { type: "line", label: "Actual Readmissions", data: riData.readmissions || [], borderColor: "#2563EB", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, yAxisID: "y" },
                { type: "line", label: "Predicted Readmissions", data: riData.predicted || [], borderColor: "#7C5CFC", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, yAxisID: "y" },
                { type: "line", label: "Readmission Rate (%)", data: riRate, borderColor: "#DC2626", backgroundColor: "transparent", borderWidth: 2, borderDash: [4, 3], tension: 0.4, pointRadius: 2, yAxisID: "y1" }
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
