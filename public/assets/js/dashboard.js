// ==========================================
// HIMS — Administration, Finance & Healthcare Intelligence
// ==========================================

const weekLabels = ["Jun 15", "Jun 20", "Jun 25", "Jun 30", "Jul 5", "Jul 10"];

// ---- Revenue Trend (line: Revenue / Expenses / Net Income) ----

const revenueTrendCtx = document.getElementById("revenueTrendChart");

if (revenueTrendCtx) {

    new Chart(revenueTrendCtx, {

        type: "line",

        data: {
            labels: weekLabels,
            datasets: [
                {
                    label: "Revenue",
                    data: [52, 56, 58, 62, 66, 70],
                    borderColor: "#0AA66A",
                    backgroundColor: "rgba(10,166,106,0.06)",
                    borderWidth: 3,
                    tension: 0.4,
                    pointRadius: 4,
                    fill: true
                },
                {
                    label: "Expenses",
                    data: [30, 32, 33, 35, 36, 38],
                    borderColor: "#D62828",
                    backgroundColor: "transparent",
                    borderWidth: 2.5,
                    tension: 0.4,
                    pointRadius: 4,
                    fill: false
                },
                {
                    label: "Net Income",
                    data: [10, 12, 14, 16, 18, 22],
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

// ---- Patient Admissions Trend (stacked bar: Outpatient / Inpatient) ----

const admissionsTrendCtx = document.getElementById("admissionsTrendChart");

if (admissionsTrendCtx) {

    new Chart(admissionsTrendCtx, {

        type: "bar",

        data: {
            labels: weekLabels,
            datasets: [
                {
                    label: "Outpatient",
                    data: [95, 105, 100, 115, 108, 120],
                    backgroundColor: "#8FD9BE",
                    borderRadius: 4,
                    stack: "admissions"
                },
                {
                    label: "Inpatient",
                    data: [40, 45, 42, 48, 50, 55],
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

    new Chart(readmissionDonutCtx, {

        type: "doughnut",

        data: {
            labels: ["High Risk", "Medium Risk", "Low Risk"],
            datasets: [{
                data: [186, 342, 518],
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

    new Chart(operationalCtx, {

        type: "bar",

        data: {
            labels: ["Emergency", "Internal Medicine", "Cardiology", "Surgery", "Pediatrics", "Orthopedics"],
            datasets: [
                {
                    label: "Admissions",
                    data: [320, 360, 190, 170, 140, 130],
                    backgroundColor: "#0AA66A",
                    borderRadius: 4
                },
                {
                    label: "Discharges",
                    data: [280, 340, 175, 160, 130, 120],
                    backgroundColor: "#2563EB",
                    borderRadius: 4
                },
                {
                    label: "Readmissions",
                    data: [60, 90, 45, 40, 30, 25],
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

    new Chart(financialOverviewCtx, {

        type: "line",

        data: {
            labels: weekLabels,
            datasets: [
                {
                    label: "Revenue",
                    data: [52, 56, 58, 62, 66, 70],
                    borderColor: "#0AA66A",
                    backgroundColor: "rgba(10,166,106,0.06)",
                    borderWidth: 3,
                    tension: 0.4,
                    pointRadius: 4,
                    fill: true
                },
                {
                    label: "Expenses",
                    data: [30, 32, 33, 35, 36, 38],
                    borderColor: "#D62828",
                    backgroundColor: "transparent",
                    borderWidth: 2.5,
                    tension: 0.4,
                    pointRadius: 4,
                    fill: false
                },
                {
                    label: "Net Income",
                    data: [10, 12, 14, 16, 18, 22],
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

buildSparkline("pendingClaimsSparkline", [80, 92, 88, 100, 96, 108, 118], "#F59E0B");
buildSparkline("readmissionRiskSparkline", [150, 160, 158, 170, 178, 172, 186], "#D62828");
buildSparkline("modelPerformanceSparkline", [86, 87.5, 87, 89, 88.5, 90, 91.3], "#0AA66A");
buildSparkline("totalPatientsSparkline", [11800, 11950, 12050, 12150, 12280, 12360, 12486], "#0AA66A");
buildSparkline("todayAdmissionsSparkline", [150, 160, 158, 172, 168, 178, 186], "#0AA66A");
buildSparkline("todayDischargesSparkline", [120, 128, 125, 135, 130, 138, 142], "#0AA66A");
buildSparkline("dailyRevenueSparkline", [1.9, 2.05, 2.0, 2.2, 2.15, 2.3, 2.46], "#0AA66A");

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