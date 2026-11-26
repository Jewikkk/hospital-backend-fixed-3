// ==========================================
// HIMS — Insurance Claims / Pending Claims
// ==========================================

// ---- Small helper to build sparkline (mini line) charts ----

function buildPcSparkline(canvasId, data, color) {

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
            scales: {
                x: { display: false },
                y: { display: false }
            },
            elements: { line: { borderJoinStyle: "round" } }
        }

    });

}

var pc = window.pendingClaimsChartData || {};
var pcStatus = pc.status_donut || { labels: [], data: [] };

buildPcSparkline("sparkTotalPending", pcStatus.data.length ? pcStatus.data : [0], "#7C5CFC");
buildPcSparkline("sparkForReview", pcStatus.data.length ? [pcStatus.data[0]] : [0], "#2563EB");
buildPcSparkline("sparkAwaiting", pcStatus.data.length ? [pcStatus.data[1]] : [0], "#D97706");
buildPcSparkline("sparkAuthorization", pcStatus.data.length ? [pcStatus.data[2]] : [0], "#7C5CFC");
buildPcSparkline("sparkVerification", pcStatus.data.length ? [pcStatus.data[3]] : [0], "#0FA98A");
buildPcSparkline("sparkAmountPending", pcStatus.data.length ? pcStatus.data : [0], "#0FA98A");

// ---- Pending Claims by Status — Donut Chart ----

const claimsByStatusCtx = document.getElementById("claimsByStatusDonut");

if (claimsByStatusCtx) {

    new Chart(claimsByStatusCtx, {

        type: "doughnut",

        data: {
            labels: pcStatus.labels,
            datasets: [{
                data: pcStatus.data,
                backgroundColor: ["#2563EB", "#D97706", "#7C5CFC", "#0FA98A"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "68%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}

// ---- Live search, filters, and pagination (AJAX) ----
// ---- Claim row selection -> updates the Claim Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    const tableWrap = document.getElementById("claimsTableWrap");
    const filterForm = document.getElementById("pendingClaimsFilters");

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

        const btn = e.target.closest(".pc-pagination button");

        if (!btn || btn.disabled || btn.classList.contains("disabled")) return;

        const page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadClaims(page);

    });

    // Claim row selection (delegated for AJAX-rendered rows)
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".pc-table tbody tr");

        if (!row) return;
        if (e.target.closest("button") || e.target.closest("a")) return;

        document.querySelectorAll(".pc-table tbody tr").forEach(function (r) {
            r.classList.remove("selected");
        });

        row.classList.add("selected");

    });

});
