// ==========================================
// HIMS — Electronic Medical Records / Admission History
// ==========================================

function buildSparkline(canvasId, data, color) {

    const ctx = document.getElementById(canvasId);

    if (!ctx) return;

    const gradient = ctx.getContext("2d").createLinearGradient(0, 0, 0, 40);

    gradient.addColorStop(0, color + "33");
    gradient.addColorStop(1, color + "00");

    new Chart(ctx, {

        type: "line",

        data: {
            labels: data.map((_, i) => i),
            datasets: [{
                data: data,
                borderColor: color,
                backgroundColor: gradient,
                borderWidth: 2,
                pointRadius: 0,
                tension: 0.4,
                fill: true
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { enabled: false } },
            scales: {
                x: { display: false },
                y: { display: false }
            },
            elements: { line: { borderJoinStyle: "round" } }
        }

    });

}

buildSparkline("totalAdmissionsSpark", [1080, 1105, 1130, 1160, 1190, 1220, 1248], "#0AA66A");
buildSparkline("thisMonthSpark", [110, 122, 118, 132, 128, 145, 156], "#2563EB");
buildSparkline("avgStaySpark", [4.6, 4.5, 4.4, 4.5, 4.3, 4.2, 4.2], "#7C5CFC");
buildSparkline("readmissions30Spark", [70, 75, 78, 82, 86, 88, 92], "#D97706");
buildSparkline("readmissionRateSpark", [7.2, 7.5, 7.6, 7.9, 8.1, 8.3, 8.6], "#E0538A");

// ---- Admission Trend (mini line chart) ----

const admissionTrendCtx = document.getElementById("admissionTrendMiniChart");

if (admissionTrendCtx) {

    const gradient = admissionTrendCtx.getContext("2d").createLinearGradient(0, 0, 0, 220);
    gradient.addColorStop(0, "rgba(10,166,106,0.18)");
    gradient.addColorStop(1, "rgba(10,166,106,0)");

    new Chart(admissionTrendCtx, {

        type: "line",

        data: {
            labels: ["Jun 15", "Jun 22", "Jun 29", "Jul 06", "Jul 13"],
            datasets: [{
                data: [22, 18, 26, 20, 30],
                borderColor: "#0AA66A",
                backgroundColor: gradient,
                borderWidth: 3,
                tension: 0.4,
                pointRadius: 4,
                pointBackgroundColor: "#0AA66A",
                pointBorderColor: "#fff",
                pointBorderWidth: 2,
                fill: true
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    beginAtZero: true,
                    max: 40,
                    ticks: { stepSize: 10, font: { size: 11 }, color: "#64748B" },
                    grid: { color: "#E5ECEB", drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 11 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                }
            }
        }

    });

}

// ---- Admission by Type (donut) ----

const admissionTypeDonutCtx = document.getElementById("admissionTypeDonutChart");

if (admissionTypeDonutCtx) {

    new Chart(admissionTypeDonutCtx, {

        type: "doughnut",

        data: {
            labels: ["Emergency", "Elective", "Observation", "Transfer"],
            datasets: [{
                data: [68, 52, 20, 16],
                backgroundColor: ["#D62828", "#2563EB", "#F59E0B", "#0AA66A"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: true,
            cutout: "72%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}