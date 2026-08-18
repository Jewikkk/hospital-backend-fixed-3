// ==========================================
// HIMS — Prescriptions
// ==========================================

// ---- Small helper to build sparkline (mini line) charts ----

function buildRxSparkline(canvasId, data, color) {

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

buildRxSparkline("rxTodaySparkline", [95, 102, 98, 110, 115, 120, 126], "#0AA66A");
buildRxSparkline("pendingReviewSparkline", [14, 15, 13, 16, 15, 17, 18], "#F59E0B");
buildRxSparkline("dispensedSparkline", [70, 75, 78, 82, 88, 92, 98], "#2563EB");
buildRxSparkline("activeMedsSparkline", [300, 308, 312, 320, 328, 335, 342], "#8B5CF6");
buildRxSparkline("allergyAlertsSparkline", [3, 4, 3, 5, 4, 6, 7], "#D62828");
buildRxSparkline("rxTurnaroundSparkline", [45, 42, 40, 38, 36, 34, 32], "#0D9488");

// ---- Prescription row selection (highlight selected row in details panel) ----

document.querySelectorAll(".rx-row").forEach((row) => {

    row.addEventListener("click", (e) => {

        if (e.target.closest(".lab-action-btn")) return;

        document.querySelectorAll(".rx-row").forEach((r) => r.classList.remove("active"));
        row.classList.add("active");

    });

});