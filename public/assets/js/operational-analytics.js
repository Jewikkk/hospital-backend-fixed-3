// ==========================================
// HIMS — Healthcare Analytics / Operational Analytics
// ==========================================

function buildOaSparkline(canvasId, data, color) {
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

buildOaSparkline("sparkAdmissions", [1080, 1120, 1150, 1180, 1210, 1235, 1256], "#0AA66A");
buildOaSparkline("sparkDischarges", [1050, 1085, 1110, 1140, 1170, 1190, 1210], "#2563EB");
buildOaSparkline("sparkALOS", [5.1, 5.0, 4.8, 4.6, 4.5, 4.3, 4.2], "#7C5CFC");
buildOaSparkline("sparkBedOcc", [80, 81, 82, 83, 84, 85, 86], "#D97706");
buildOaSparkline("sparkErUtil", [58, 60, 62, 64, 65, 67, 68], "#E0538A");
buildOaSparkline("sparkSurgeryUtil", [65, 66, 68, 69, 70, 71, 72], "#0FA98A");
buildOaSparkline("sparkTurnover", [16, 16.5, 17, 17.5, 18, 18.3, 18.6], "#0AA6C9");

function buildOaDonut(canvasId, data, colors, cutout) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    new Chart(ctx, {
        type: "doughnut",
        data: { datasets: [{ data: data, backgroundColor: colors, borderWidth: 0, hoverOffset: 4 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: cutout || "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

buildOaDonut("orUtilizationDonut", [72, 28], ["#0AA66A", "#EEF2F1"], "72%");
buildOaDonut("capBedOccDonut", [86, 14], ["#7C5CFC", "#EEF2F1"], "70%");
buildOaDonut("capIcuOccDonut", [80, 20], ["#DC2626", "#EEF2F1"], "70%");
buildOaDonut("capErUtilDonut", [68, 32], ["#0AA66A", "#EEF2F1"], "70%");
buildOaDonut("capOrUtilDonut", [72, 28], ["#2563EB", "#EEF2F1"], "70%");

// ---- Admissions vs Discharges Trend ----

const oaData = window.oaChartData || {};
const admDisCtx = document.getElementById("admissionsDischargesChart");
if (admDisCtx) {
    new Chart(admDisCtx, {
        type: "line",
        data: {
            labels: oaData.labels || ["May 01", "May 06", "May 11", "May 16", "May 21", "May 26", "May 31"],
            datasets: [
                { label: "Admissions", data: oaData.admissions || [150, 165, 180, 200, 175, 210, 195], borderColor: "#0AA66A", backgroundColor: "rgba(10,166,106,0.08)", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: true },
                { label: "Discharges", data: oaData.discharges || [95, 100, 110, 120, 115, 130, 125], borderColor: "#0B3D2E", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { font: { size: 10 }, color: "#64748B" }, grid: { color: "#E5ECEB", drawBorder: false } },
                x: { ticks: { font: { size: 10 }, color: "#64748B" }, grid: { display: false, drawBorder: false } }
            }
        }
    });
}

// ---- Alert click dismiss (simple UX affordance) ----

document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll(".oa-alert-item").forEach(function (item) {
        item.style.cursor = "pointer";
    });
});
