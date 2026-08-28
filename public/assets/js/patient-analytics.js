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

buildPaSparkline("sparkTotalPatients", ((window.paChartData||{}).sparks||{}).totalPatients||[0,0,0,0,0,0,0], "#0AA66A");
buildPaSparkline("sparkNewPatients", ((window.paChartData||{}).sparks||{}).newPatients||[0,0,0,0,0,0,0], "#2563EB");
buildPaSparkline("sparkActivePatients", ((window.paChartData||{}).sparks||{}).activePatients||[0,0,0,0,0,0,0], "#7C5CFC");
buildPaSparkline("sparkReturningPatients", ((window.paChartData||{}).sparks||{}).returningPatients||[0,0,0,0,0,0,0], "#D97706");
buildPaSparkline("sparkUniquePatients", ((window.paChartData||{}).sparks||{}).uniquePatients||[0,0,0,0,0,0,0], "#0FA98A");
buildPaSparkline("sparkGrowth", ((window.paChartData||{}).sparks||{}).growth||[0,0,0,0,0,0,0], "#E0538A");

function buildPaDonut(canvasId, data, colors, cutout) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    new Chart(ctx, {
        type: "doughnut",
        data: { datasets: [{ data: data, backgroundColor: colors, borderWidth: 0, hoverOffset: 4 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: cutout || "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

buildPaDonut("ageGroupDonut", ((window.paChartData||{}).donuts||{}).ageGroup||[0,0,0,0,0,0], ["#0AA66A", "#7C5CFC", "#D97706", "#2563EB", "#0FA98A", "#94A3B8"]);
buildPaDonut("genderDonut", ((window.paChartData||{}).donuts||{}).gender||[0,100], ["#2563EB", "#E0538A"]);
buildPaDonut("visitFrequencyDonut", ((window.paChartData||{}).donuts||{}).visitFrequency||[0,0,0,100], ["#0AA66A", "#0FA98A", "#D97706", "#DC2626"]);
buildPaDonut("newVsReturningDonut", ((window.paChartData||{}).donuts||{}).newVsReturning||[0,0,100], ["#0AA66A", "#0FA98A", "#94A3B8"]);

// ---- Patient Trend (line, 3 series) ----

const paData = window.paChartData || {};
const trendCtx = document.getElementById("patientTrendChart");
if (trendCtx) {
    new Chart(trendCtx, {
        type: "line",
        data: {
            labels: paData.labels || [],
            datasets: [
                { label: "New Patients", data: paData.newPatients || [], borderColor: "#0AA66A", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Returning Patients", data: paData.returningPatients || [], borderColor: "#0FA98A", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Active Patients", data: paData.activePatients||[], borderColor: "#2563EB", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false }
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
