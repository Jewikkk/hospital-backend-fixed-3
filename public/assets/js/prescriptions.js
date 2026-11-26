// ==========================================
// HIMS — Prescriptions
// ==========================================

// Real chart data injected from EmrController (falls back to zeros).
const rxChart = window.rxChartData || {};

const fallbackSeries = [0, 0, 0, 0, 0, 0, 0];
const seriesOf = function (value) {
    return Array.isArray(value) && value.length > 0 ? value : fallbackSeries;
};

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

buildRxSparkline("rxTodaySparkline", seriesOf(rxChart.today), "#0AA66A");
buildRxSparkline("pendingReviewSparkline", seriesOf(rxChart.pendingReview), "#F59E0B");
buildRxSparkline("dispensedSparkline", seriesOf(rxChart.dispensed), "#2563EB");
buildRxSparkline("activeMedsSparkline", seriesOf(rxChart.pending), "#8B5CF6");
buildRxSparkline("allergyAlertsSparkline", seriesOf(rxChart.cancelled), "#D62828");
buildRxSparkline("rxTurnaroundSparkline", seriesOf(rxChart.turnaround), "#0D9488");

// ---- Live search, filter, and pagination (AJAX) ----

document.addEventListener("DOMContentLoaded", function () {

    const filterForm = document.getElementById("rxListFilters");

    let tableWrap = document.getElementById("rxTableWrap");
    let previewSlot = document.getElementById("rxPreviewSlot");

    let searchTimer = null;
    let loadCounter = 0;
    let currentPage = 1;

    function loadPrescriptions(page, previewRx) {

        if (!tableWrap || !filterForm) return;

        const params = new URLSearchParams(new FormData(filterForm));

        // undefined = keep the page we are on (row click); a number = go there.
        if (page === undefined) {
            // no-op
        } else {
            currentPage = (page && page > 1) ? page : 1;
        }

        if (currentPage > 1) {
            params.set("page", currentPage);
        } else {
            params.delete("page");
        }

        // Selection is not a filter: drop it so a new search starts from the
        // first matching prescription rather than a record that is no longer
        // in the result set.
        if (previewRx) {
            params.set("preview_rx", previewRx);
        } else {
            params.delete("preview_rx");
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
                applyPrescriptionResults(html);
            })
            .catch(function () {})
            .finally(function () {
                if (skel) skel.stop();
                if (requestId === loadCounter) {
                    tableWrap.classList.remove("table-loading");
                }
            });

    }

    // The server returns the table and the preview card in one payload, so a
    // row click or a filter change can never leave the card, its medications
    // and its "View Full" link describing a different prescription.
    function applyPrescriptionResults(html) {
        const parsed = new DOMParser().parseFromString(html, "text/html");

        [["rxTableWrap", tableWrap], ["rxPreviewSlot", previewSlot]].forEach(function (pair) {
            var incoming = parsed.getElementById(pair[0]);
            if (incoming && pair[1] && pair[1].parentNode) {
                pair[1].replaceWith(document.importNode(incoming, true));
                if (pair[0] === "rxTableWrap") {
                    tableWrap = document.getElementById("rxTableWrap");
                } else {
                    previewSlot = document.getElementById("rxPreviewSlot");
                }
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

    // Prescription row selection. The card is re-rendered by the server so it
    // can never end up mixing the clicked prescription's identity with the
    // previously selected prescription's medications, notes or link.
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".rx-row");

        if (!row || e.target.closest(".lab-action-btn")) return;

        const rxId = row.getAttribute("data-prescription-id");
        if (!rxId) return;

        document.querySelectorAll(".rx-row").forEach(function (r) {
            r.classList.remove("active");
        });
        row.classList.add("active");

        const patientId = row.getAttribute("data-patient-id");
        try {
            if (patientId) {
                localStorage.setItem('emr_last_patient_id', patientId);
                sessionStorage.setItem('emr_last_patient_id', patientId);
            }
        } catch (e) {}

        loadPrescriptions(undefined, rxId);

    });

});