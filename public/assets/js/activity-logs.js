// ==========================================
// HIMS — Administration / Activity Logs
// ==========================================

function buildAlSparkline(canvasId, data, color) {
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

buildAlSparkline("sparkTotalActivities", [10200, 10600, 11000, 11400, 11800, 12100, 12458], "#0AA66A");
buildAlSparkline("sparkSuccessful", [9200, 9500, 9800, 10200, 10600, 10900, 11237], "#2563EB");
buildAlSparkline("sparkWarning", [960, 940, 920, 910, 895, 885, 876], "#D97706");
buildAlSparkline("sparkCritical", [400, 390, 380, 370, 360, 352, 345], "#E0538A");
buildAlSparkline("sparkUniqueUsers", [155, 162, 168, 172, 178, 182, 186], "#8B5CF6");
buildAlSparkline("sparkFailedAttempts", [280, 270, 260, 252, 245, 238, 234], "#0FA98A");

const activityDonutCtx = document.getElementById("activityOverviewDonut");
if (activityDonutCtx) {
    new Chart(activityDonutCtx, {
        type: "doughnut",
        data: {
            datasets: [{
                data: [90.2, 7.0, 2.8],
                backgroundColor: ["#2563EB", "#D97706", "#DC2626"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, cutout: "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

// ---- Row selection updates Log Details card (visual only for now) ----

document.addEventListener("DOMContentLoaded", function () {
    const rows = document.querySelectorAll(".al-table tbody tr");
    rows.forEach(function (row) {
        row.addEventListener("click", function () {
            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");
        });
    });
});
