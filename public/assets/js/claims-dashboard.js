// ==========================================
// HIMS — Insurance Claims / Claims Dashboard
// ==========================================

function buildCdSparkline(canvasId, data, color) {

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
            scales: { x: { display: false }, y: { display: false } },
            elements: { line: { borderJoinStyle: "round" } }
        }

    });

}

buildCdSparkline("sparkTotalClaims", [210, 224, 232, 240, 248, 258, 268], "#0AA66A");
buildCdSparkline("sparkPendingClaims", [48, 51, 50, 55, 57, 59, 62], "#2563EB");
buildCdSparkline("sparkApprovedClaims", [110, 118, 122, 130, 138, 142, 148], "#0FA98A");
buildCdSparkline("sparkRejectedClaims", [33, 32, 31, 32, 31, 30, 30], "#E0538A");
buildCdSparkline("sparkApprovalRate", [70, 72, 73, 75, 76, 77, 77.6], "#7C5CFC");
buildCdSparkline("sparkTotalValue", [7.2, 7.5, 7.8, 8.1, 8.4, 8.7, 8.95], "#D97706");

// ---- Claims Status Trend (multi-line) ----

const trendCtx = document.getElementById("claimsStatusTrendChart");

if (trendCtx) {

    new Chart(trendCtx, {

        type: "line",

        data: {
            labels: ["Jul 01", "Jul 02", "Jul 03", "Jul 04", "Jul 05", "Jul 06", "Jul 07", "Jul 08", "Jul 09", "Jul 10", "Jul 11"],
            datasets: [
                { label: "Total Claims", data: [40, 45, 55, 62, 58, 70, 65, 60, 68, 64, 70], borderColor: "#2563EB", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Approved", data: [22, 25, 30, 35, 33, 40, 38, 34, 39, 37, 41], borderColor: "#0AA66A", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Rejected", data: [6, 7, 8, 9, 8, 10, 9, 8, 9, 8, 9], borderColor: "#DC2626", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Pending", data: [12, 13, 17, 18, 17, 20, 18, 18, 20, 19, 20], borderColor: "#D97706", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false }
            ]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { font: { size: 10 }, color: "#64748B" }, grid: { color: "#E5ECEB", drawBorder: false } },
                x: { ticks: { font: { size: 10 }, color: "#64748B" }, grid: { display: false, drawBorder: false } }
            }
        }

    });

}

// ---- HMO Provider Distribution (donut) ----

const hmoCtx = document.getElementById("hmoProviderDonut");

if (hmoCtx) {

    new Chart(hmoCtx, {
        type: "doughnut",
        data: {
            labels: ["PhilHealth", "Maxicare", "Intellicare", "Medicare", "Cardiology Care", "Others"],
            datasets: [{
                data: [45.8, 20.6, 15.3, 8.2, 5.6, 4.5],
                backgroundColor: ["#2563EB", "#0AA66A", "#D97706", "#7C5CFC", "#0FA98A", "#94A3B8"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "70%",
            plugins: { legend: { display: false }, tooltip: { enabled: true } }
        }
    });

}

// ---- Claims Approval Rate (half-doughnut gauge) ----

const gaugeCtx = document.getElementById("approvalRateGauge");

if (gaugeCtx) {

    new Chart(gaugeCtx, {
        type: "doughnut",
        data: {
            datasets: [{
                data: [77.6, 22.4],
                backgroundColor: ["#0AA66A", "#EEF2F1"],
                borderWidth: 0,
                circumference: 180,
                rotation: 270
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "75%",
            plugins: { legend: { display: false }, tooltip: { enabled: false } }
        }
    });

}
