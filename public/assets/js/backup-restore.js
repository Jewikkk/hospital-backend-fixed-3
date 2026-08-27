// ==========================================
// HIMS — Administration / Back Up & Restore
// ==========================================

const bkrData = window.bkrStorageData || {};
const storageDonutCtx = document.getElementById("storageUsageDonut");
if (storageDonutCtx) {
    new Chart(storageDonutCtx, {
        type: "doughnut",
        data: {
            datasets: [{
                data: bkrData.percentages || [55.6, 22.9, 12.6, 4.9, 4.0],
                backgroundColor: ["#0AA66A", "#2563EB", "#7C5CFC", "#D97706", "#94A3B8"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, cutout: "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

// ---- Backup history row selection ----

document.addEventListener("DOMContentLoaded", function () {
    const rows = document.querySelectorAll(".bkr-table tbody tr");
    rows.forEach(function (row) {
        row.addEventListener("click", function (e) {
            if (e.target.closest("button")) return;
            rows.forEach(function (r) { r.style.background = ""; });
            row.style.background = "var(--success-bg-tint)";
        });
    });
});
