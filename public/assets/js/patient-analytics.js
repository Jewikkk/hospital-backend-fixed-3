// ==========================================
// HIMS — Healthcare Analytics / Patient Analytics
// ==========================================

function buildPaSparkline(canvasId, data, color) {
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

buildPaSparkline("sparkTotalPatients", [11200, 11450, 11680, 11900, 12100, 12300, 12482], "#0AA66A");
buildPaSparkline("sparkNewPatients", [1050, 1080, 1110, 1150, 1180, 1220, 1256], "#2563EB");
buildPaSparkline("sparkActivePatients", [3500, 3560, 3620, 3680, 3740, 3790, 3842], "#7C5CFC");
buildPaSparkline("sparkReturningPatients", [2350, 2400, 2440, 2480, 2520, 2555, 2586], "#D97706");
buildPaSparkline("sparkUniquePatients", [10100, 10350, 10600, 10800, 10950, 11080, 11204], "#0FA98A");
buildPaSparkline("sparkGrowth", [5.8, 6.1, 6.3, 6.6, 6.9, 7.1, 7.3], "#E0538A");

function buildPaDonut(canvasId, data, colors, cutout) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    new Chart(ctx, {
        type: "doughnut",
        data: { datasets: [{ data: data, backgroundColor: colors, borderWidth: 0, hoverOffset: 4 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: cutout || "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

buildPaDonut("ageGroupDonut", [12.7, 19.3, 25.7, 24.2, 13.1, 4.9], ["#0AA66A", "#7C5CFC", "#D97706", "#2563EB", "#0FA98A", "#94A3B8"]);
buildPaDonut("genderDonut", [54.7, 45.3], ["#2563EB", "#E0538A"]);
buildPaDonut("visitFrequencyDonut", [41.1, 34.1, 17.2, 7.6], ["#0AA66A", "#0FA98A", "#D97706", "#DC2626"]);
buildPaDonut("newVsReturningDonut", [10.1, 20.7, 69.2], ["#0AA66A", "#0FA98A", "#94A3B8"]);

// ---- Patient Trend (line, 3 series) ----

const paData = window.paChartData || {};
const trendCtx = document.getElementById("patientTrendChart");
if (trendCtx) {
    new Chart(trendCtx, {
        type: "line",
        data: {
            labels: paData.labels || ["May 01", "May 05", "May 09", "May 13", "May 17", "May 21", "May 25", "May 29"],
            datasets: [
                { label: "New Patients", data: paData.newPatients || [300, 340, 320, 360, 380, 370, 400, 420], borderColor: "#0AA66A", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Returning Patients", data: paData.returningPatients || [500, 540, 520, 560, 580, 570, 600, 630], borderColor: "#0FA98A", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Active Patients", data: [1400, 1480, 1420, 1520, 1560, 1500, 1600, 1650], borderColor: "#2563EB", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false }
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

// ---- Row selection could be added for future interactive tables ----
