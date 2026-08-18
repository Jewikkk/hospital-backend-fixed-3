// ==========================================
// HIMS — Billing & Discharge / Receipts
// ==========================================

// ---- Small helper to build sparkline (mini line) charts ----

function buildRcSparkline(canvasId, data, color) {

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

buildRcSparkline("sparkIssued", [88, 95, 92, 100, 104, 112, 124], "#0AA66A");
buildRcSparkline("sparkTotalAmount", [320, 350, 340, 380, 400, 420, 458], "#2563EB");
buildRcSparkline("sparkMonthReceipts", [1100, 1150, 1180, 1250, 1300, 1360, 1428], "#F59E0B");
buildRcSparkline("sparkMonthAmount", [4.2, 4.5, 4.7, 5.0, 5.3, 5.6, 5.93], "#7C5CFC");
buildRcSparkline("sparkRefunds", [150, 145, 138, 142, 135, 128, 124.65], "#0AA6C9");
buildRcSparkline("sparkAverage", [11, 12, 12.5, 13, 13.8, 14, 14.5], "#D69E2E");

// ---- Receipts Trend (line: Receipts vs Refunds) ----

const receiptsTrendCtx = document.getElementById("receiptsTrendChart");

if (receiptsTrendCtx) {

    new Chart(receiptsTrendCtx, {

        type: "line",

        data: {
            labels: ["Jul 1", "Jul 3", "Jul 5", "Jul 7", "Jul 9", "Jul 11"],
            datasets: [{
                label: "Receipts",
                data: [0.32, 0.45, 0.38, 0.52, 0.47, 0.6],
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
                        callback: (v) => "\u20B1" + v + "00K",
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

// ---- Receipt by Payment Method — Donut Chart ----

const methodDonutCtx = document.getElementById("paymentMethodDonut");

if (methodDonutCtx) {

    new Chart(methodDonutCtx, {

        type: "doughnut",

        data: {
            labels: ["Cash", "GCash", "Bank Transfer", "Credit Card", "PhilHealth / Insurance", "Others"],
            datasets: [{
                data: [34, 23, 16, 12, 9, 6],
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

// ---- Receipt row selection -> updates the Receipt Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const rows = document.querySelectorAll(".rc-table tbody tr");

    rows.forEach(function (row) {

        row.addEventListener("click", function (e) {

            if (e.target.closest("button") || e.target.closest("a")) return;

            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");

        });

    });

});