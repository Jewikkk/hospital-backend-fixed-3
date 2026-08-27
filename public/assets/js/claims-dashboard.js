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

var cd = window.claimsChartData || {};

buildCdSparkline("sparkTotalClaims", cd.trend ? cd.trend.total : [0], "#0AA66A");
buildCdSparkline("sparkPendingClaims", cd.trend ? cd.trend.pending : [0], "#2563EB");
buildCdSparkline("sparkApprovedClaims", cd.trend ? cd.trend.approved : [0], "#0FA98A");
buildCdSparkline("sparkRejectedClaims", cd.trend ? cd.trend.rejected : [0], "#E0538A");
buildCdSparkline("sparkApprovalRate", cd.trend ? cd.trend.total.map(function(v,i){ var a = cd.trend.approved[i]||0; return v>0?Math.round(a/v*1000)/10:0; }) : [0], "#7C5CFC");
buildCdSparkline("sparkTotalValue", cd.trend ? cd.trend.total : [0], "#D97706");

// ---- Claims Status Trend (multi-line) ----

const trendCtx = document.getElementById("claimsStatusTrendChart");

if (trendCtx) {

    var trendData = cd.trend || { labels: [], total: [], approved: [], rejected: [], pending: [] };

    new Chart(trendCtx, {

        type: "line",

        data: {
            labels: trendData.labels,
            datasets: [
                { label: "Total Claims", data: trendData.total, borderColor: "#2563EB", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Approved", data: trendData.approved, borderColor: "#0AA66A", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Rejected", data: trendData.rejected, borderColor: "#DC2626", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false },
                { label: "Pending", data: trendData.pending, borderColor: "#D97706", backgroundColor: "transparent", borderWidth: 2.5, tension: 0.4, pointRadius: 2, fill: false }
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

    var hmoData = cd.hmo || { labels: [], data: [] };

    new Chart(hmoCtx, {
        type: "doughnut",
        data: {
            labels: hmoData.labels,
            datasets: [{
                data: hmoData.data,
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

    var rate = cd.approval_rate || 0;
    var remainder = Math.max(0, 100 - rate);

    new Chart(gaugeCtx, {
        type: "doughnut",
        data: {
            datasets: [{
                data: [rate, remainder],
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
