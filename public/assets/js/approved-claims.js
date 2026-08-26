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

buildApcSparkline("sparkTotalApproved", [110, 118, 122, 130, 138, 142, 148], "#0AA66A");
buildApcSparkline("sparkAmountApproved", [5.6, 5.9, 6.1, 6.4, 6.6, 6.8, 6.95], "#2563EB");
buildApcSparkline("sparkAvgClaim", [43, 44, 44.5, 45, 45.8, 46.4, 46.9], "#D97706");
buildApcSparkline("sparkApprovalRate", [70, 72, 73, 75, 76, 77, 77.6], "#7C5CFC");
buildApcSparkline("sparkPaidAmount", [4.9, 5.2, 5.5, 5.8, 6.0, 6.15, 6.25], "#0FA98A");
buildApcSparkline("sparkOutstanding", [0.82, 0.78, 0.75, 0.73, 0.71, 0.70, 0.70], "#D97706");

// ---- Approved Claims Trend (combo: area + line, dual axis) ----

const trendCtx = document.getElementById("approvedTrendChart");

if (trendCtx) {

    new Chart(trendCtx, {
        type: "line",
        data: {
            labels: ["Jul 1", "Jul 3", "Jul 5", "Jul 7", "Jul 9", "Jul 11"],
            datasets: [
                {
                    label: "Approved Amount",
                    data: [0.55, 0.85, 0.75, 1.05, 1.1, 1.25],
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
                    data: [12, 15, 14, 19, 18, 22],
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

buildApcDonut("topProvidersDonut", [45.2, 20.6, 15.3, 9.1, 9.8], ["#2563EB", "#0AA66A", "#D97706", "#7C5CFC", "#94A3B8"]);
buildApcDonut("paymentStatusDonut", [86.5, 5.4, 8.1], ["#0AA66A", "#D97706", "#2563EB"]);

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
