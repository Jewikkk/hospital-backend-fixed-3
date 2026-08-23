// ==========================================
// HIMS — Electronic Medical Records / Patient Registry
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

buildSparkline("totalPatientsRegSpark", [1080, 1105, 1130, 1160, 1190, 1220, 1248], "#0AA66A");
buildSparkline("newPatientsRegSpark", [58, 64, 60, 70, 66, 78, 86], "#2563EB");
buildSparkline("activePatientsRegSpark", [880, 900, 915, 930, 950, 965, 982], "#7C5CFC");
buildSparkline("inpatientsRegSpark", [150, 158, 162, 170, 175, 180, 184], "#D97706");
buildSparkline("outpatientsRegSpark", [700, 720, 735, 750, 770, 790, 804], "#E0538A");
buildSparkline("dischargedRegSpark", [50, 55, 58, 62, 65, 68, 72], "#0FA98A");

document.addEventListener("DOMContentLoaded", function () {

    const tableWrap = document.getElementById("patientTableWrap");
    const filterForm = document.getElementById("patientListFilters");

    let searchTimer = null;
    let loadCounter = 0;

    // ---- Live search + filter + pagination (all AJAX, no page reload) ----

    function loadPatients(page) {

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
                // Ignore stale responses that arrived after a newer request.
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

    // Search input: live results as you type (small debounce, no Enter needed).
    const searchInput = filterForm ? filterForm.querySelector('input[name="search"]') : null;

    if (searchInput) {
        searchInput.addEventListener("input", function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { loadPatients(1); }, 300);
        });
    }

    // Filter dropdowns: apply instantly on change.
    if (filterForm) {
        filterForm.querySelectorAll('select[name="status"], select[name="gender"], select[name="age"]')
            .forEach(function (select) {
                select.addEventListener("change", function () { loadPatients(1); });
            });
    }

    // Prevent the filter form from doing a full-page submit (the sliders button).
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            loadPatients(1);
        });
    }

    // ---- Pagination (delegated, since buttons are re-rendered by AJAX) ----

    document.addEventListener("click", function (e) {

        const btn = e.target.closest(".page-btn");

        if (!btn || btn.disabled) return;

        const page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadPatients(page);

    });

    // ---- Patient row selection -> highlights selected row (delegated) ----

    document.addEventListener("click", function (e) {

        if (e.target.closest("button")) return;

        const row = e.target.closest(".patient-table tbody tr");

        if (!row) return;

        document.querySelectorAll(".patient-table tbody tr.row-selected").forEach(function (r) {
            r.classList.remove("row-selected");
        });

        row.classList.add("row-selected");

    });

    // ---- Quick action buttons (toasts for actions without a dedicated page) ----

    document.querySelectorAll("[data-quick-action]").forEach(function (btn) {

        btn.addEventListener("click", function () {

            const action = btn.getAttribute("data-quick-action");

            if (action === "view-records") {
                HIMS.toast("Select a patient row to view their records.", { type: "success" });
            } else if (action === "print-id") {
                HIMS.toast("Select a patient to print their ID card.", { type: "success" });
            } else if (action === "schedule") {
                const url = btn.getAttribute("data-schedule-url");
                if (url) {
                    window.location.href = url;
                }
            }

        });

    });

});