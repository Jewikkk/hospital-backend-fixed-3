// ==========================================
// HIMS — Laboratory Results
// ==========================================

const labDayLabels = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

// ---- Daily Laboratory Tests (bar) ----

const dailyLabTestsCtx = document.getElementById("dailyLabTestsChart");

if (dailyLabTestsCtx) {

    new Chart(dailyLabTestsCtx, {

        type: "bar",

        data: {
            labels: labDayLabels,
            datasets: [{
                data: [245, 289, 312, 298, 328, 276, 264],
                backgroundColor: "#0AA66A",
                borderRadius: 6,
                maxBarThickness: 42
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                datalabels: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    max: 400,
                    ticks: { stepSize: 100, font: { size: 11 }, color: "#64748B" },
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

// ---- Test Category Distribution (donut) ----

const testCategoryDonutCtx = document.getElementById("testCategoryDonutChart");

if (testCategoryDonutCtx) {

    new Chart(testCategoryDonutCtx, {

        type: "doughnut",

        data: {
            labels: ["Complete Blood Count", "Blood Chemistry", "Urinalysis", "Lipid Profile", "Microbiology", "Others"],
            datasets: [{
                data: [412, 265, 174, 109, 76, 54],
                backgroundColor: ["#0AA66A", "#2563EB", "#F59E0B", "#7DD3C0", "#8B5CF6", "#94A3B8"],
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

// ---- Small helper to build sparkline (mini line) charts ----

function buildLabSparkline(canvasId, data, color) {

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

buildLabSparkline("totalTestsSparkline", [268, 280, 275, 295, 302, 310, 328], "#0AA66A");
buildLabSparkline("pendingTestsSparkline", [30, 34, 32, 38, 36, 40, 42], "#F59E0B");
buildLabSparkline("processingSparkline", [22, 20, 24, 19, 21, 20, 18], "#8B5CF6");
buildLabSparkline("releasedSparkline", [210, 225, 220, 240, 235, 250, 268], "#0AA66A");
buildLabSparkline("criticalSparkline", [4, 5, 6, 5, 7, 6, 8], "#D62828");
buildLabSparkline("turnaroundSparkline", [3.2, 3.0, 2.9, 2.8, 2.6, 2.5, 2.4], "#0AA66A");