// ==========================================
// HIMS — Billing & Discharge / Discharge Clearance
// ==========================================

// ---- Small helper to build sparkline (mini line) charts ----

function buildDcSparkline(canvasId, data, color) {

    const ctx = document.getElementById(canvasId);

    if (!ctx) return;

    const gradient = ctx.getContext("2d").createLinearGradient(0, 0, 0, 32);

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

buildDcSparkline("sparkWaiting", [30, 33, 32, 36, 38, 40, 42], "#7C5CFC");
buildDcSparkline("sparkReady", [10, 12, 11, 14, 15, 16, 18], "#0AA66A");
buildDcSparkline("sparkBilling", [16, 15, 14, 13, 12, 12, 11], "#F59E0B");
buildDcSparkline("sparkInsurance", [10, 9, 9, 8, 8, 7, 7], "#2563EB");
buildDcSparkline("sparkPharmacy", [7, 6, 6, 5, 5, 4, 4], "#D62828");
buildDcSparkline("sparkAvgTime", [3.0, 2.8, 2.7, 2.6, 2.5, 2.4, 2.3], "#0AA6C9");

// ---- Clearance Status Overview — Donut Chart ----

const clearanceStatusCtx = document.getElementById("clearanceStatusDonut");

if (clearanceStatusCtx) {

    new Chart(clearanceStatusCtx, {

        type: "doughnut",

        data: {
            labels: ["Ready for Discharge", "In Progress", "Waiting Billing", "Waiting Insurance", "Waiting Pharmacy"],
            datasets: [{
                data: [18, 16, 11, 7, 4],
                backgroundColor: ["#0AA66A", "#2563EB", "#F59E0B", "#7C5CFC", "#D62828"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "68%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}

// ---- Average Clearance Time (line chart) ----

const avgClearanceCtx = document.getElementById("avgClearanceTimeChart");

if (avgClearanceCtx) {

    new Chart(avgClearanceCtx, {

        type: "line",

        data: {
            labels: ["Jul 1", "Jul 4", "Jul 7", "Jul 10"],
            datasets: [{
                data: [2.8, 2.4, 3.1, 2.6, 3.3, 2.5, 2.3],
                borderColor: "#0AA66A",
                backgroundColor: "rgba(10,166,106,0.06)",
                borderWidth: 3,
                tension: 0.4,
                pointRadius: 3,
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
                    ticks: {
                        callback: (v) => v + " hrs",
                        font: { size: 10 },
                        color: "#64748B"
                    },
                    grid: { color: "#E5ECEB", drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 10 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                }
            }
        }

    });

}

// ---- Patient row selection -> updates the Patient Clearance Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const rows = document.querySelectorAll(".dc-table tbody tr");

    rows.forEach(function (row) {

        row.addEventListener("click", function (e) {

            if (e.target.closest("button")) return;

            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");

        });

    });

});