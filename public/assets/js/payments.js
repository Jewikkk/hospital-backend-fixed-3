// ==========================================
// HIMS — Billing & Discharge / Payments
// ==========================================

// ---- Small helper to build sparkline (mini line) charts ----

function buildPaySparkline(canvasId, data, color) {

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

buildPaySparkline("sparkCollections", [320, 350, 340, 380, 400, 420, 458], "#0AA66A");
buildPaySparkline("sparkSuccess", [60, 68, 72, 78, 82, 88, 92], "#2563EB");
buildPaySparkline("sparkPending", [18, 22, 20, 24, 26, 25, 28], "#F59E0B");
buildPaySparkline("sparkRefunds", [15, 18, 22, 20, 25, 28, 32], "#D62828");
buildPaySparkline("sparkAverage", [11, 12, 12.5, 13, 13.8, 14, 14.5], "#7C5CFC");
buildPaySparkline("sparkProcessing", [5.2, 4.8, 4.5, 4.2, 4.0, 3.8, 3.6], "#0AA6C9");

// ---- Collections Overview (line: Collections vs Refunds) ----

const collectionsCtx = document.getElementById("collectionsOverviewChart");

if (collectionsCtx) {

    new Chart(collectionsCtx, {

        type: "line",

        data: {
            labels: ["Jul 1", "Jul 3", "Jul 5", "Jul 7", "Jul 9", "Jul 11"],
            datasets: [{
                label: "Collections",
                data: [0.9, 1.3, 1.1, 1.6, 1.4, 2.0],
                borderColor: "#0AA66A",
                backgroundColor: "rgba(10,166,106,0.06)",
                borderWidth: 3,
                tension: 0.4,
                pointRadius: 3,
                fill: true
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    ticks: {
                        callback: (v) => "\u20B1" + v + "M",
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

// ---- Payment Method Distribution — Donut Chart ----

const methodDonutCtx = document.getElementById("paymentMethodDonut");

if (methodDonutCtx) {

    new Chart(methodDonutCtx, {

        type: "doughnut",

        data: {
            labels: ["Cash", "GCash / eWallet", "Bank Transfer", "Credit Card", "HMO / Insurance", "Others"],
            datasets: [{
                data: [32, 24, 18, 12, 9, 5],
                backgroundColor: ["#0AA66A", "#2563EB", "#F59E0B", "#7C5CFC", "#0AA6C9", "#94A3B8"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "70%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}

// ---- Transaction row selection -> updates the Payment Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const rows = document.querySelectorAll(".pay-table tbody tr");

    rows.forEach(function (row) {

        row.addEventListener("click", function (e) {

            if (e.target.closest("button") || e.target.closest("a")) return;

            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");

        });

    });

});