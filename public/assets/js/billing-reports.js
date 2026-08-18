// ==========================================
// HIMS — Billing & Discharge / Billing Reports
// ==========================================

// ---- Small helper to build sparkline (mini line) charts ----

function buildBrSparkline(canvasId, data, color) {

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

buildBrSparkline("sparkBilled", [5.2, 5.5, 5.4, 5.8, 5.9, 6.1, 6.25], "#0AA66A");
buildBrSparkline("sparkCollections", [4.6, 4.9, 4.8, 5.2, 5.4, 5.6, 5.8], "#2563EB");
buildBrSparkline("sparkOutstanding", [4.6, 4.5, 4.55, 4.4, 4.35, 4.3, 4.26], "#F59E0B");
buildBrSparkline("sparkRefunds", [150, 145, 138, 142, 135, 128, 124.65], "#7C5CFC");
buildBrSparkline("sparkRate", [72, 73, 73.5, 74.5, 75, 75.7, 76.2], "#0FA98A");
buildBrSparkline("sparkAvgBill", [16.8, 17.1, 17.4, 17.8, 18.0, 18.2, 18.42], "#0AA6C9");

// ---- Billing vs Collections Trend (line) ----

const billingTrendCtx = document.getElementById("billingTrendChart");

if (billingTrendCtx) {

    new Chart(billingTrendCtx, {

        type: "line",

        data: {
            labels: ["Jul 1", "Jul 3", "Jul 5", "Jul 7", "Jul 9", "Jul 11"],
            datasets: [
                {
                    label: "Billed Amount",
                    data: [0.85, 1.1, 1.3, 1.5, 1.75, 2.0],
                    borderColor: "#0AA66A",
                    backgroundColor: "transparent",
                    borderWidth: 3,
                    tension: 0.4,
                    pointRadius: 3,
                    fill: false
                },
                {
                    label: "Collection Amount",
                    data: [0.6, 0.75, 0.9, 1.05, 1.2, 1.45],
                    borderColor: "#2563EB",
                    backgroundColor: "transparent",
                    borderWidth: 2.5,
                    tension: 0.4,
                    pointRadius: 3,
                    fill: false
                }
            ]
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

// ---- Small helper to build a compact donut chart ----

function buildBrDonut(canvasId, data, colors, cutout) {

    const ctx = document.getElementById(canvasId);

    if (!ctx) return;

    new Chart(ctx, {

        type: "doughnut",

        data: {
            datasets: [{
                data: data,
                backgroundColor: colors,
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: cutout || "70%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}

buildBrDonut("revenueByDeptDonut", [28, 22, 16, 10, 9, 8, 7],
    ["#0AA66A", "#2563EB", "#F59E0B", "#7C5CFC", "#E0538A", "#0AA6C9", "#94A3B8"]);

buildBrDonut("topPayerDonut", [56, 25, 12, 7],
    ["#0AA66A", "#2563EB", "#F59E0B", "#7C5CFC"]);

buildBrDonut("paymentMethodDonut", [34, 24, 16, 12, 9, 5],
    ["#0AA66A", "#2563EB", "#7C5CFC", "#F59E0B", "#0AA6C9", "#94A3B8"]);

buildBrDonut("billingStatusDonut", [46.2, 31.9, 18.0, 3.9],
    ["#0AA66A", "#2563EB", "#F59E0B", "#D62828"], "68%");