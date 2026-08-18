// ==========================================
// HIMS — Insurance Claims / Pending Claims
// ==========================================

// ---- Small helper to build sparkline (mini line) charts ----

function buildPcSparkline(canvasId, data, color) {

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

buildPcSparkline("sparkTotalPending", [48, 51, 50, 55, 57, 59, 62], "#7C5CFC");
buildPcSparkline("sparkForReview", [18, 19, 20, 21, 22, 23, 24], "#2563EB");
buildPcSparkline("sparkAwaiting", [14, 15, 14, 16, 17, 17, 18], "#D97706");
buildPcSparkline("sparkAuthorization", [15, 14, 14, 13, 13, 12, 12], "#7C5CFC");
buildPcSparkline("sparkVerification", [6, 6, 7, 7, 8, 8, 8], "#0FA98A");
buildPcSparkline("sparkAmountPending", [0.95, 1.0, 0.98, 1.05, 1.08, 1.1, 1.13], "#0FA98A");

// ---- Pending Claims by Status — Donut Chart ----

const claimsByStatusCtx = document.getElementById("claimsByStatusDonut");

if (claimsByStatusCtx) {

    new Chart(claimsByStatusCtx, {

        type: "doughnut",

        data: {
            labels: ["For Review", "Awaiting Requirements", "Pending Authorization", "Document Verification"],
            datasets: [{
                data: [24, 18, 12, 8],
                backgroundColor: ["#2563EB", "#D97706", "#7C5CFC", "#0FA98A"],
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

// ---- Claim row selection -> updates the Claim Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const rows = document.querySelectorAll(".pc-table tbody tr");

    rows.forEach(function (row) {

        row.addEventListener("click", function (e) {

            if (e.target.closest("button") || e.target.closest("a")) return;

            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");

        });

    });

});
