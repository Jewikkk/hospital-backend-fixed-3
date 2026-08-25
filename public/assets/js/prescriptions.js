// ==========================================
// HIMS — Prescriptions
// ==========================================

// ---- Small helper to build sparkline (mini line) charts ----

function buildRxSparkline(canvasId, data, color) {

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

buildRxSparkline("rxTodaySparkline", [95, 102, 98, 110, 115, 120, 126], "#0AA66A");
buildRxSparkline("pendingReviewSparkline", [14, 15, 13, 16, 15, 17, 18], "#F59E0B");
buildRxSparkline("dispensedSparkline", [70, 75, 78, 82, 88, 92, 98], "#2563EB");
buildRxSparkline("activeMedsSparkline", [300, 308, 312, 320, 328, 335, 342], "#8B5CF6");
buildRxSparkline("allergyAlertsSparkline", [3, 4, 3, 5, 4, 6, 7], "#D62828");
buildRxSparkline("rxTurnaroundSparkline", [45, 42, 40, 38, 36, 34, 32], "#0D9488");

// ---- Live search, filter, and pagination (AJAX) ----

document.addEventListener("DOMContentLoaded", function () {

    const tableWrap = document.getElementById("rxTableWrap");
    const filterForm = document.getElementById("rxListFilters");

    let searchTimer = null;
    let loadCounter = 0;

    function loadPrescriptions(page) {

        if (!tableWrap || !filterForm) return;

        const params = new URLSearchParams(new FormData(filterForm));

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
            searchTimer = setTimeout(function () { loadPrescriptions(1); }, 300);
        });
    }

    // Filter dropdowns: apply instantly on change
    if (filterForm) {
        filterForm.querySelectorAll('select[name="status"], select[name="priority"]')
            .forEach(function (select) {
                select.addEventListener("change", function () { loadPrescriptions(1); });
            });
    }

    // Prevent full form submit
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            loadPrescriptions(1);
        });
    }

    // Pagination (delegated, since buttons are re-rendered by AJAX)
    document.addEventListener("click", function (e) {

        const btn = e.target.closest(".page-btn");

        if (!btn || btn.disabled) return;

        const page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadPrescriptions(page);

    });

    // Prescription row selection (delegated for AJAX-rendered rows)
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".rx-row");

        if (!row || e.target.closest(".lab-action-btn")) return;

        document.querySelectorAll(".rx-row").forEach(function (r) {
            r.classList.remove("active");
        });

        row.classList.add("active");

    });

});