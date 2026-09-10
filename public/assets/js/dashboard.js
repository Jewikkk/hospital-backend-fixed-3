// ==========================================
// HIMS — Administration, Finance & Healthcare Intelligence
// ==========================================

var d = window.dashboardChartData || {};

// ---- Revenue Trend (line: Revenue / Expenses / Net Income) ----

const revenueTrendCtx = document.getElementById("revenueTrendChart");

if (revenueTrendCtx) {

    var rev = d.revenue_trend || { labels: [], revenue: [], expenses: [], net_income: [] };

    new Chart(revenueTrendCtx, {

        type: "line",

        data: {
            labels: rev.labels,
            datasets: [
                {
                    label: "Revenue",
                    data: rev.revenue,
                    borderColor: "#0AA66A",
                    backgroundColor: "rgba(10,166,106,0.06)",
                    borderWidth: 3,
                    tension: 0.4,
                    pointRadius: 4,
                    fill: true
                },
                {
                    label: "Expenses",
                    data: rev.expenses,
                    borderColor: "#D62828",
                    backgroundColor: "transparent",
                    borderWidth: 2.5,
                    tension: 0.4,
                    pointRadius: 4,
                    fill: false
                },
                {
                    label: "Net Income",
                    data: rev.net_income,
                    borderColor: "#2563EB",
                    backgroundColor: "transparent",
                    borderWidth: 2.5,
                    tension: 0.4,
                    pointRadius: 4,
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
                        font: { size: 11 },
                        color: "#64748B"
                    },
                    grid: { color: "#E5ECEB", drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 11 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                }
            }
        }

    });

}

// ---- Patient Admissions Trend (stacked bar: Emergency / Scheduled) ----

const admissionsTrendCtx = document.getElementById("admissionsTrendChart");

if (admissionsTrendCtx) {

    var adm = d.admissions_trend || { labels: [], emergency: [], scheduled: [] };

    new Chart(admissionsTrendCtx, {

        type: "bar",

        data: {
            labels: adm.labels,
            datasets: [
                {
                    label: "Emergency",
                    data: adm.emergency || adm.outpatient,
                    backgroundColor: "#8FD9BE",
                    borderRadius: 4,
                    stack: "admissions"
                },
                {
                    label: "Scheduled & Others",
                    data: adm.scheduled || adm.inpatient,
                    backgroundColor: "#2563EB",
                    borderRadius: 4,
                    stack: "admissions"
                }
            ]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { font: { size: 11 }, color: "#64748B" },
                    grid: { color: "#E5ECEB", drawBorder: false }
                },
                x: {
                    stacked: true,
                    ticks: { font: { size: 11 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                }
            }
        }

    });

}

// ---- Predictive Patient Readmission Risk — Donut Chart ----

const readmissionDonutCtx = document.getElementById("readmissionDonutChart");

if (readmissionDonutCtx) {

    var risk = d.readmission_donut || { high: 0, medium: 0, low: 0 };

    new Chart(readmissionDonutCtx, {

        type: "doughnut",

        data: {
            labels: ["High Risk", "Medium Risk", "Low Risk"],
            datasets: [{
                data: [risk.high, risk.medium, risk.low],
                backgroundColor: ["#D62828", "#F59E0B", "#0AA66A"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "72%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}

// ---- Operational Analytics (grouped bar: Admissions / Discharges / Readmissions) ----

const operationalCtx = document.getElementById("operationalAnalyticsChart");

if (operationalCtx) {

    var ops = d.operational || { labels: [], admissions: [], discharges: [], readmissions: [] };

    new Chart(operationalCtx, {

        type: "bar",

        data: {
            labels: ops.labels,
            datasets: [
                {
                    label: "Admissions",
                    data: ops.admissions,
                    backgroundColor: "#0AA66A",
                    borderRadius: 4
                },
                {
                    label: "Discharges",
                    data: ops.discharges,
                    backgroundColor: "#2563EB",
                    borderRadius: 4
                },
                {
                    label: "Readmissions",
                    data: ops.readmissions,
                    backgroundColor: "#D62828",
                    borderRadius: 4
                }
            ]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { font: { size: 11 }, color: "#64748B" },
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

// ---- Financial Overview (line: Revenue / Expenses / Net Income) ----

const financialOverviewCtx = document.getElementById("financialOverviewChart");

if (financialOverviewCtx) {

    var fin = d.revenue_trend || { labels: [], revenue: [], expenses: [], net_income: [] };

    new Chart(financialOverviewCtx, {

        type: "line",

        data: {
            labels: fin.labels,
            datasets: [
                {
                    label: "Revenue",
                    data: fin.revenue,
                    borderColor: "#0AA66A",
                    backgroundColor: "rgba(10,166,106,0.06)",
                    borderWidth: 3,
                    tension: 0.4,
                    pointRadius: 4,
                    fill: true
                },
                {
                    label: "Expenses",
                    data: fin.expenses,
                    borderColor: "#D62828",
                    backgroundColor: "transparent",
                    borderWidth: 2.5,
                    tension: 0.4,
                    pointRadius: 4,
                    fill: false
                },
                {
                    label: "Net Income",
                    data: fin.net_income,
                    borderColor: "#2563EB",
                    backgroundColor: "transparent",
                    borderWidth: 2.5,
                    tension: 0.4,
                    pointRadius: 4,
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
                        font: { size: 11 },
                        color: "#64748B"
                    },
                    grid: { color: "#E5ECEB", drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 11 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                }
            }
        }

    });

}

// ---- Small helper to build sparkline (mini line) charts ----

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

var sparks = d.sparks || {};

buildSparkline("pendingClaimsSparkline", sparks.pending_claims || [0], "#F59E0B");
buildSparkline("readmissionRiskSparkline", sparks.readmission_risk || [0], "#D62828");
buildSparkline("modelPerformanceSparkline", sparks.model_performance || [0], "#0AA66A");
buildSparkline("totalPatientsSparkline", sparks.patients || [0], "#0AA66A");
buildSparkline("todayAdmissionsSparkline", sparks.admissions || [0], "#0AA66A");
buildSparkline("todayDischargesSparkline", sparks.discharges || [0], "#0AA66A");
buildSparkline("dailyRevenueSparkline", sparks.revenue || [0], "#0AA66A");
buildSparkline("overdueSparkline", sparks.overdue || [0], "#D62828");
buildSparkline("dischargeQueueSparkline", sparks.discharge_queue || [0], "#F59E0B");
buildSparkline("labsPendingSparkline", sparks.labs_pending || [0], "#2563EB");
buildSparkline("claimsAgingSparkline", sparks.claims_aging || [0], "#7C5CFC");

// ---- Live date / time in header ----

function updateDashboardDateTime() {

    const now = new Date();

    const dateEl = document.getElementById("dashboardDate");
    const dayEl = document.getElementById("dashboardDay");
    const timeEl = document.getElementById("dashboardTime");

    if (dateEl) {
        dateEl.textContent = now.toLocaleDateString("en-US", { month: "long", day: "numeric", year: "numeric" });
    }

    if (dayEl) {
        dayEl.textContent = now.toLocaleDateString("en-US", { weekday: "long" });
    }

    if (timeEl) {
        timeEl.textContent = now.toLocaleTimeString("en-US", { hour: "2-digit", minute: "2-digit" });
    }

}

updateDashboardDateTime();
setInterval(updateDashboardDateTime, 60000);
