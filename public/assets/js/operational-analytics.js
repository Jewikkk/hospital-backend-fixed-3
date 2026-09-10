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

const oaSparks = ((window.oaChartData || {}).sparks || {});
buildOaSparkline("sparkAdmissions", oaSparks.admissions || [0, 0, 0, 0, 0, 0, 0], "#0AA66A");
buildOaSparkline("sparkDischarges", oaSparks.discharges || [0, 0, 0, 0, 0, 0, 0], "#2563EB");
buildOaSparkline("sparkALOS", oaSparks.alos || [0, 0, 0, 0, 0, 0, 0], "#7C5CFC");
buildOaSparkline("sparkBedOcc", oaSparks.bedOccupancy || [0, 0, 0, 0, 0, 0, 0], "#D97706");
buildOaSparkline("sparkErUtil", oaSparks.erUtilization || [0, 0, 0, 0, 0, 0, 0], "#E0538A");
buildOaSparkline("sparkSurgeryUtil", oaSparks.surgeryUtilization || [0, 0, 0, 0, 0, 0, 0], "#0FA98A");
buildOaSparkline("sparkTurnover", oaSparks.turnover || [0, 0, 0, 0, 0, 0, 0], "#0AA6C9");

function buildOaDonut(canvasId, data, colors, cutout) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    new Chart(ctx, {
        type: "doughnut",
        data: { datasets: [{ data: data, backgroundColor: colors, borderWidth: 0, hoverOffset: 4 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: cutout || "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

const oaDonuts = ((window.oaChartData || {}).donuts || {});
buildOaDonut("orUtilizationDonut", oaDonuts.orUtilization || [0, 100], ["#0AA66A", "#EEF2F1"], "72%");
buildOaDonut("capBedOccDonut", oaDonuts.bedOccupancy || [0, 100], ["#7C5CFC", "#EEF2F1"], "70%");
buildOaDonut("capIcuOccDonut", oaDonuts.icuOccupancy || [0, 100], ["#DC2626", "#EEF2F1"], "70%");
buildOaDonut("capErUtilDonut", oaDonuts.erUtilization || [0, 100], ["#0AA66A", "#EEF2F1"], "70%");
buildOaDonut("capOrUtilDonut", oaDonuts.orUtilization || [0, 100], ["#2563EB", "#EEF2F1"], "70%");

// ---- Admissions vs Discharges Trend ----

const oaData = window.oaChartData || {};
const admDisCtx = document.getElementById("admissionsDischargesChart");
if (admDisCtx) {
    new Chart(admDisCtx, {
        type: "line",
        data: {
            labels: oaData.labels || [],
            datasets: [
                { label: "Admissions", data: oaData.admissions || [], borderColor: "#0AA66A", backgroundColor: "rgba(10,166,106,0.08)", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: true },
                { label: "Discharges", data: oaData.discharges || [], borderColor: "#0B3D2E", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false }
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
