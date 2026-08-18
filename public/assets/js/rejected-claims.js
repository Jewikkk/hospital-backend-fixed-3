// ==========================================
// HIMS — Insurance Claims / Rejected Claims
// ==========================================

function buildRjcSparkline(canvasId, data, color) {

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

buildRjcSparkline("sparkTotalRejected", [42, 40, 38, 35, 33, 31, 30], "#DC2626");
buildRjcSparkline("sparkRejectedAmount", [0.82, 0.78, 0.74, 0.70, 0.67, 0.64, 0.62], "#D97706");
buildRjcSparkline("sparkAppealEligible", [12, 13, 14, 15, 16, 17, 18], "#0FA98A");
buildRjcSparkline("sparkReturned", [9, 10, 10, 11, 11, 12, 12], "#7C5CFC");
buildRjcSparkline("sparkProcessingTime", [5.0, 5.2, 5.5, 5.8, 6.0, 6.2, 6.4], "#2563EB");
buildRjcSparkline("sparkRejectionRate", [9.8, 10.0, 10.4, 10.7, 10.9, 11.0, 11.2], "#D97706");

// ---- Rejection Trend (line) ----

const trendCtx = document.getElementById("rejectionTrendChart");

if (trendCtx) {

    new Chart(trendCtx, {
        type: "line",
        data: {
            labels: ["Jul 1", "Jul 3", "Jul 5", "Jul 7", "Jul 9", "Jul 11"],
            datasets: [{
                label: "Rejected Amount",
                data: [65000, 105000, 70000, 110000, 68000, 120450],
                borderColor: "#DC2626",
                backgroundColor: "rgba(220,38,38,0.08)",
                borderWidth: 2.5,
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
                    beginAtZero: true,
                    ticks: { callback: (v) => "\u20B1" + (v / 1000) + "K", font: { size: 10 }, color: "#64748B" },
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

// ---- Insurance Providers with Most Rejections (donut) ----

const providersDonutCtx = document.getElementById("providersMostRejectionsDonut");

if (providersDonutCtx) {

    new Chart(providersDonutCtx, {
        type: "doughnut",
        data: {
            labels: ["Maxicare", "PhilHealth", "Intellicare", "MediCard", "Others"],
            datasets: [{
                data: [33.3, 26.7, 20.0, 10.0, 10.0],
                backgroundColor: ["#DC2626", "#D97706", "#7C5CFC", "#2563EB", "#94A3B8"],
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

// ---- Department Rejection Rate (vertical bar) ----

const deptBarCtx = document.getElementById("departmentRejectionBarChart");

if (deptBarCtx) {

    new Chart(deptBarCtx, {
        type: "bar",
        data: {
            labels: ["Internal Medicine", "Surgery", "OB-GYN", "Pediatrics", "Others"],
            datasets: [{
                data: [15.6, 11.8, 10.1, 8.7, 6.2],
                backgroundColor: ["#DC2626", "#D97706", "#0FA98A", "#2563EB", "#7C5CFC"],
                borderRadius: 6,
                maxBarThickness: 34
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { callback: (v) => v + "%", font: { size: 10 }, color: "#64748B" },
                    grid: { color: "#E5ECEB", drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 9 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                }
            }
        }
    });

}

// ---- Claim row selection -> updates the Rejected Claim Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const rows = document.querySelectorAll(".rjc-table tbody tr");

    rows.forEach(function (row) {
        row.addEventListener("click", function (e) {
            if (e.target.closest("button") || e.target.closest("a")) return;
            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");
        });
    });

});
