// ==========================================
// HIMS — Insurance Claims / Rejected Claims
// ==========================================

function buildRjcSparkline(canvasId, data, color) {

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

var rjc = window.rejectedClaimsChartData || {};
var rjcTrend = rjc.trend || { labels: [], amount: [] };
var rjcProviders = rjc.providers || { labels: [], data: [] };
var rjcDepts = rjc.departments || { labels: [], data: [] };

buildRjcSparkline("sparkTotalRejected", rjcTrend.amount.length ? rjcTrend.amount : [0], "#DC2626");
buildRjcSparkline("sparkRejectedAmount", rjcTrend.amount.length ? rjcTrend.amount : [0], "#D97706");
buildRjcSparkline("sparkAppealEligible", rjcProviders.data.length ? rjcProviders.data : [0], "#0FA98A");
buildRjcSparkline("sparkReturned", rjcProviders.data.length ? rjcProviders.data : [0], "#7C5CFC");
buildRjcSparkline("sparkProcessingTime", rjcTrend.amount.length ? rjcTrend.amount.map(function(v){ return Math.round(v/10000)/10; }) : [0], "#2563EB");
buildRjcSparkline("sparkRejectionRate", rjcProviders.data.length ? rjcProviders.data : [0], "#D97706");

// ---- Rejection Trend (line) ----

const trendCtx = document.getElementById("rejectionTrendChart");

if (trendCtx) {

    new Chart(trendCtx, {
        type: "line",
        data: {
            labels: rjcTrend.labels,
            datasets: [{
                label: "Rejected Amount",
                data: rjcTrend.amount,
                borderColor: "#DC2626",
                backgroundColor: "rgba(220,38,38,0.08)",
                borderWidth: 2.5,
                tension: 0.4,
                pointRadius: 3,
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
                    ticks: { callback: (v) => "\u20B1" + (v / 1000) + "K", font: { size: 10 }, color: "#64748B" },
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

// ---- Insurance Providers with Most Rejections (donut) ----

const providersDonutCtx = document.getElementById("providersMostRejectionsDonut");

if (providersDonutCtx) {

    new Chart(providersDonutCtx, {
        type: "doughnut",
        data: {
            labels: rjcProviders.labels,
            datasets: [{
                data: rjcProviders.data,
                backgroundColor: ["#DC2626", "#D97706", "#7C5CFC", "#2563EB", "#94A3B8"],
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

// ---- Department Rejection Rate (vertical bar) ----

const deptBarCtx = document.getElementById("departmentRejectionBarChart");

if (deptBarCtx) {

    new Chart(deptBarCtx, {
        type: "bar",
        data: {
            labels: rjcDepts.labels,
            datasets: [{
                data: rjcDepts.data,
                backgroundColor: ["#DC2626", "#D97706", "#0FA98A", "#2563EB", "#7C5CFC"],
                borderRadius: 6,
                maxBarThickness: 34
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { callback: (v) => v + "%", font: { size: 10 }, color: "#64748B" },
                    grid: { color: "#E5ECEB", drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 9 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                }
            }
        }
    });

}

// ---- Live search, filters, and pagination (AJAX) ----
// ---- Claim row selection -> updates the Rejected Claim Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const tableWrap = document.getElementById("rejectedClaimsTableWrap");
    const filterForm = document.getElementById("rejectedClaimsFilters");

    let searchTimer = null;
    let loadCounter = 0;

    function loadClaims(page) {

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

        var skel = window.HIMSkeleton ? window.HIMSkeleton.table(tableWrap, 6, 6) : null;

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
                if (skel) skel.stop();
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
            searchTimer = setTimeout(function () { loadClaims(1); }, 300);
        });
    }

    // Filter fields: apply instantly on change
    if (filterForm) {
        filterForm.querySelectorAll('select[name], input[type="date"], input[type="number"]')
            .forEach(function (field) {
                field.addEventListener("change", function () { loadClaims(1); });
            });
    }

    // Prevent full form submit
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            loadClaims(1);
        });
    }

    // Pagination (delegated, since buttons are re-rendered by AJAX)
    document.addEventListener("click", function (e) {

        const btn = e.target.closest(".rjc-pagination button");

        if (!btn || btn.disabled || btn.classList.contains("disabled")) return;

        const page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadClaims(page);

    });

    // Claim row selection (delegated for AJAX-rendered rows)
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".rjc-table tbody tr");

        if (!row) return;
        if (e.target.closest("button") || e.target.closest("a")) return;

        document.querySelectorAll(".rjc-table tbody tr").forEach(function (r) {
            r.classList.remove("selected");
        });

        row.classList.add("selected");

    });

});
