// ==========================================
// HIMS — Insurance Claims / Claim Documents
// ==========================================

function buildCdocSparkline(canvasId, data, color) {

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

buildCdocSparkline("sparkTotalDocs", [1080, 1105, 1130, 1160, 1190, 1220, 1248], "#0AA66A");
buildCdocSparkline("sparkUploaded", [130, 140, 148, 155, 165, 174, 182], "#2563EB");
buildCdocSparkline("sparkFileSize", [39, 40, 41, 42.5, 43.8, 44.9, 45.8], "#7C5CFC");
buildCdocSparkline("sparkPendingVerify", [26, 28, 30, 31, 33, 34, 36], "#D97706");
buildCdocSparkline("sparkExpiringSoon", [9, 10, 11, 12, 12, 13, 14], "#E0538A");

// ---- Small helper for compact donuts ----

function buildCdocDonut(canvasId, data, colors, cutout) {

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
            plugins: { legend: { display: false }, tooltip: { enabled: true } }
        }
    });

}

buildCdocDonut("storageDonut", [43.9, 27.1, 16.6, 12.4], ["#0AA66A", "#2563EB", "#E0538A", "#94A3B8"]);
buildCdocDonut("documentsByTypeDonut", [28.7, 19.6, 22.1, 13.1, 7.9, 8.6], ["#2563EB", "#0AA66A", "#7C5CFC", "#D97706", "#0FA98A", "#94A3B8"]);
buildCdocDonut("verificationStatusDonut", [89.1, 2.9, 8.0], ["#0AA66A", "#D97706", "#DC2626"]);
buildCdocDonut("topProvidersByDocsDonut", [51.4, 17.1, 12.7, 9.9, 8.9], ["#2563EB", "#0AA66A", "#D97706", "#7C5CFC", "#94A3B8"]);

// ---- Documents Trend (line: Uploaded vs Verified) ----

const trendCtx = document.getElementById("documentsTrendChart");

if (trendCtx) {

    new Chart(trendCtx, {
        type: "line",
        data: {
            labels: ["Jul 01", "Jul 03", "Jul 05", "Jul 07", "Jul 09", "Jul 11"],
            datasets: [
                { label: "Uploaded Documents", data: [60, 95, 130, 110, 165, 190], borderColor: "#0AA66A", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Verified Documents", data: [40, 65, 90, 80, 120, 150], borderColor: "#2563EB", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false }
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

// ---- Folder selection ----

document.addEventListener("DOMContentLoaded", function () {

    const folders = document.querySelectorAll(".cdoc-folder-item");

    folders.forEach(function (item) {
        item.addEventListener("click", function () {
            folders.forEach(function (f) { f.classList.remove("active"); });
            item.classList.add("active");
        });
    });

    // ---- Document row selection ----

    const rows = document.querySelectorAll(".cdoc-table tbody tr");

    rows.forEach(function (row) {
        row.addEventListener("click", function (e) {
            if (e.target.closest("button") || e.target.closest("a")) return;
            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");
        });
    });

});
