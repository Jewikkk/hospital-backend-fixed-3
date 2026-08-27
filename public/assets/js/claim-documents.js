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

var cdoc = window.claimDocsChartData || {};
var cdocType = cdoc.type_donut || { labels: [], data: [] };
var cdocVerification = cdoc.verification_donut || { labels: [], data: [] };
var cdocProviders = cdoc.providers_donut || { labels: [], data: [] };
var cdocTrend = cdoc.trend || { labels: [], uploaded: [], verified: [] };
var cdocStorage = cdoc.storage || { used: 0, free: 100 };

buildCdocSparkline("sparkTotalDocs", cdocTrend.uploaded.length ? cdocTrend.uploaded : [0], "#0AA66A");
buildCdocSparkline("sparkUploaded", cdocTrend.uploaded.length ? cdocTrend.uploaded : [0], "#2563EB");
buildCdocSparkline("sparkFileSize", cdocTrend.uploaded.length ? cdocTrend.uploaded : [0], "#7C5CFC");
buildCdocSparkline("sparkPendingVerify", cdocVerification.data.length ? cdocVerification.data : [0], "#D97706");
buildCdocSparkline("sparkExpiringSoon", [0], "#E0538A");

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

buildCdocDonut("storageDonut", [cdocStorage.used, cdocStorage.free], ["#0AA66A", "#94A3B8"]);
buildCdocDonut("documentsByTypeDonut", cdocType.data.length ? cdocType.data : [0], ["#2563EB", "#0AA66A", "#7C5CFC", "#D97706", "#0FA98A", "#94A3B8"]);
buildCdocDonut("verificationStatusDonut", cdocVerification.data.length ? cdocVerification.data : [0], ["#0AA66A", "#D97706", "#DC2626"]);
buildCdocDonut("topProvidersByDocsDonut", cdocProviders.data.length ? cdocProviders.data : [0], ["#2563EB", "#0AA66A", "#D97706", "#7C5CFC", "#94A3B8"]);

// ---- Documents Trend (line: Uploaded vs Verified) ----

const trendCtx = document.getElementById("documentsTrendChart");

if (trendCtx) {

    new Chart(trendCtx, {
        type: "line",
        data: {
            labels: cdocTrend.labels,
            datasets: [
                { label: "Uploaded Documents", data: cdocTrend.uploaded, borderColor: "#0AA66A", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Verified Documents", data: cdocTrend.verified, borderColor: "#2563EB", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false }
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
