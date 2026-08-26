// ==========================================
// HIMS — Billing & Discharge / Billing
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

buildSparkline("totalRevenueTodaySpark", [1.9, 2.05, 2.0, 2.2, 2.15, 2.3, 2.46], "#0AA66A");
buildSparkline("outstandingBalanceSpark", [5.6, 5.9, 6.1, 6.3, 6.5, 6.6, 6.72], "#D97706");
buildSparkline("invoicesGeneratedSpark", [110, 122, 118, 132, 128, 145, 156], "#2563EB");
buildSparkline("paidInvoicesTodaySpark", [70, 75, 78, 82, 86, 90, 94], "#7C5CFC");
buildSparkline("overdueInvoicesTodaySpark", [18, 20, 22, 24, 25, 26, 28], "#D62828");
buildSparkline("avgCollectionTimeSpark", [3.1, 3.0, 2.9, 2.8, 2.6, 2.5, 2.4], "#0FA98A");

// ---- Revenue Overview (line chart) ----

const revenueOverviewCtx = document.getElementById("revenueOverviewChart");

if (revenueOverviewCtx) {

    const gradient = revenueOverviewCtx.getContext("2d").createLinearGradient(0, 0, 0, 220);
    gradient.addColorStop(0, "rgba(10,166,106,0.18)");
    gradient.addColorStop(1, "rgba(10,166,106,0)");

    new Chart(revenueOverviewCtx, {

        type: "line",

        data: {
            labels: ["Jul 1", "Jul 3", "Jul 5", "Jul 7", "Jul 9", "Jul 11"],
            datasets: [{
                data: [1.2, 1.4, 1.3, 1.6, 1.5, 1.7],
                borderColor: "#0AA66A",
                backgroundColor: gradient,
                borderWidth: 3,
                tension: 0.4,
                pointRadius: 3,
                pointBackgroundColor: "#0AA66A",
                pointBorderColor: "#fff",
                pointBorderWidth: 2,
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
                    max: 2,
                    ticks: {
                        stepSize: 0.4,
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

// ---- Top Revenue by Department (donut) ----

const revenueByDeptDonutCtx = document.getElementById("revenueByDeptDonutChart");

if (revenueByDeptDonutCtx) {

    new Chart(revenueByDeptDonutCtx, {

        type: "doughnut",

        data: {
            labels: ["Surgery", "Internal Medicine", "Cardiology", "Ob-Gyn", "Pediatrics", "Others"],
            datasets: [{
                data: [35, 28, 16, 9, 7, 5],
                backgroundColor: ["#0AA66A", "#2563EB", "#D97706", "#7C5CFC", "#E0538A", "#94A3B8"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: true,
            cutout: "68%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}
// ---- Invoice row selection -> highlights selected row (same pattern as payments.js) ----
// ---- Live search, filter, and pagination (AJAX) ----

document.addEventListener("DOMContentLoaded", function () {

    const tableWrap = document.getElementById("invoiceTableWrap");
    const filterForm = document.getElementById("billingFilters");

    let searchTimer = null;
    let loadCounter = 0;

    function loadInvoices(page) {

        if (!tableWrap || !filterForm) return;

        const params = new URLSearchParams(new FormData(filterForm));

        for (const [key, value] of Array.from(params.entries())) {
            if (value === "") params.delete(key);
        }

        if (page && page > 1) {
            params.set("page", page);
        } else {
            params.delete("page");
        }

        const url = filterForm.action + (params.toString() ? "?" + params.toString() : "");
        const requestId = ++loadCounter;

        tableWrap.classList.add("table-loading");

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                if (requestId !== loadCounter) return;
                tableWrap.innerHTML = html;
            })
            .catch(function () {})
            .finally(function () {
                if (requestId === loadCounter) {
                    tableWrap.classList.remove("table-loading");
                }
            });

    }

    // Search input: live results as you type (debounce 300ms)
    const searchInput = filterForm ? filterForm.querySelector('input[name="search"]') : null;

    if (searchInput) {
        searchInput.addEventListener("input", function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { loadInvoices(1); }, 300);
        });
    }

    // Filter dropdowns and date/amount fields: apply instantly on change
    if (filterForm) {
        filterForm.querySelectorAll('select[name="status"], select[name="department"], input[name="date_from"], input[name="date_to"], input[name="min_amount"], input[name="max_amount"]')
            .forEach(function (field) {
                field.addEventListener("change", function () { loadInvoices(1); });
            });
    }

    // Prevent full form submit
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            loadInvoices(1);
        });
    }

    // Pagination (delegated, since buttons are re-rendered by AJAX)
    document.addEventListener("click", function (e) {

        const btn = e.target.closest(".bill-pagination button");

        if (!btn || btn.disabled || btn.classList.contains("disabled")) return;

        const page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadInvoices(page);

    });

    // Invoice row selection (delegated for AJAX-rendered rows)
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".bill-table tbody tr");

        if (!row) return;
        if (e.target.closest("button") || e.target.closest("a") || e.target.closest("input")) return;

        document.querySelectorAll(".bill-table tbody tr").forEach(function (r) {
            r.classList.remove("selected");
        });

        row.classList.add("selected");

    });

});