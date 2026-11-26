// ==========================================
// HIMS — Insurance Claims / Approved Claims
// ==========================================

function buildApcSparkline(canvasId, data, color) {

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

var apc = window.approvedClaimsChartData || {};
var apcTrend = apc.trend || { labels: [], amount: [], count: [] };
var apcProviders = apc.top_providers || { labels: [], data: [] };
var apcPayment = apc.payment_status || { labels: [], data: [] };

buildApcSparkline("sparkTotalApproved", apcTrend.count.length ? apcTrend.count : [0], "#0AA66A");
buildApcSparkline("sparkAmountApproved", apcTrend.amount.length ? apcTrend.amount : [0], "#2563EB");
buildApcSparkline("sparkAvgClaim", apcTrend.count.length ? apcTrend.count.map(function(v,i){ return v>0?Math.round(apcTrend.amount[i]/v*100)/100:0; }) : [0], "#D97706");
buildApcSparkline("sparkApprovalRate", apcTrend.count.length ? apcTrend.count : [0], "#7C5CFC");
buildApcSparkline("sparkPaidAmount", apcPayment.data.length ? apcPayment.data : [0], "#0FA98A");
buildApcSparkline("sparkOutstanding", apcPayment.data.length ? apcPayment.data : [0], "#D97706");

// ---- Approved Claims Trend (combo: area + line, dual axis) ----

const trendCtx = document.getElementById("approvedTrendChart");

if (trendCtx) {

    new Chart(trendCtx, {
        type: "line",
        data: {
            labels: apcTrend.labels,
            datasets: [
                {
                    label: "Approved Amount",
                    data: apcTrend.amount,
                    borderColor: "#0AA66A",
                    backgroundColor: "rgba(10,166,106,0.10)",
                    borderWidth: 2.5,
                    tension: 0.4,
                    pointRadius: 3,
                    fill: true,
                    yAxisID: "y"
                },
                {
                    label: "Approved Claims",
                    data: apcTrend.count,
                    borderColor: "#2563EB",
                    backgroundColor: "transparent",
                    borderWidth: 2.5,
                    tension: 0.4,
                    pointRadius: 3,
                    fill: false,
                    yAxisID: "y1"
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: {
                    position: "left",
                    ticks: { callback: (v) => "\u20B1" + v + "M", font: { size: 10 }, color: "#64748B" },
                    grid: { color: "#E5ECEB", drawBorder: false }
                },
                y1: {
                    position: "right",
                    ticks: { font: { size: 10 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                },
                x: {
                    ticks: { font: { size: 10 }, color: "#64748B" },
                    grid: { display: false, drawBorder: false }
                }
            }
        }
    });

}

// ---- Small helper for compact donuts ----

function buildApcDonut(canvasId, data, colors, cutout) {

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

buildApcDonut("topProvidersDonut", apcProviders.data.length ? apcProviders.data : [0], ["#2563EB", "#0AA66A", "#D97706", "#7C5CFC", "#94A3B8"]);
buildApcDonut("paymentStatusDonut", apcPayment.data.length ? apcPayment.data : [0], ["#0AA66A", "#D97706", "#2563EB"]);

// ---- Live search, filters, and pagination (AJAX) ----
// ---- Claim row selection -> updates the Claim Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const tableWrap = document.getElementById("approvedClaimsTableWrap");
    const filterForm = document.getElementById("approvedClaimsFilters");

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

        const btn = e.target.closest(".apc-pagination button");

        if (!btn || btn.disabled || btn.classList.contains("disabled")) return;

        const page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadClaims(page);

    });

    // Claim row selection (delegated for AJAX-rendered rows)
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".apc-table tbody tr");

        if (!row) return;
        if (e.target.closest("button") || e.target.closest("a")) return;

        document.querySelectorAll(".apc-table tbody tr").forEach(function (r) {
            r.classList.remove("selected");
        });

        row.classList.add("selected");

    });

});
