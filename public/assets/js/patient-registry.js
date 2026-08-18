// ==========================================
// HIMS — Electronic Medical Records / Patient Registry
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

buildSparkline("totalPatientsRegSpark", [1080, 1105, 1130, 1160, 1190, 1220, 1248], "#0AA66A");
buildSparkline("newPatientsRegSpark", [58, 64, 60, 70, 66, 78, 86], "#2563EB");
buildSparkline("activePatientsRegSpark", [880, 900, 915, 930, 950, 965, 982], "#7C5CFC");
buildSparkline("inpatientsRegSpark", [150, 158, 162, 170, 175, 180, 184], "#D97706");
buildSparkline("outpatientsRegSpark", [700, 720, 735, 750, 770, 790, 804], "#E0538A");
buildSparkline("dischargedRegSpark", [50, 55, 58, 62, 65, 68, 72], "#0FA98A");
// ---- Patient row selection -> highlights selected row (same pattern as billing.js) ----

document.addEventListener("DOMContentLoaded", function () {

    const rows = document.querySelectorAll(".patient-table tbody tr");

    rows.forEach(function (row) {

        row.addEventListener("click", function (e) {

            if (e.target.closest("button")) return;

            rows.forEach(function (r) { r.classList.remove("row-selected"); });
            row.classList.add("row-selected");

        });

    });

    // ---- Quick action buttons (toasts for actions without a dedicated page) ----

    document.querySelectorAll("[data-quick-action]").forEach(function (btn) {

        btn.addEventListener("click", function () {

            const action = btn.getAttribute("data-quick-action");

            if (action === "view-records") {
                HIMS.toast("Select a patient row to view their records.", { type: "success" });
            } else if (action === "print-id") {
                HIMS.toast("Select a patient to print their ID card.", { type: "success" });
            } else if (action === "schedule") {
                HIMS.toast("Appointment scheduling is coming soon.", { type: "warning" });
            }

        });

    });

});