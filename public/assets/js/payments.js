// ==========================================
// HIMS — Billing & Discharge / Payments
// ==========================================

// Real chart data injected from BillingController (falls back to zeros).
const paymentsChart = window.paymentsChartData || {};

const fallbackSeries = [0, 0, 0, 0, 0, 0, 0];
const seriesOf = function (value) {
    return Array.isArray(value) && value.length > 0 ? value : fallbackSeries;
};

const moneyTick = function (value) {
    if (Math.abs(value) >= 1e6) return "\u20B1" + (value / 1e6).toFixed(1).replace(/\.0$/, "") + "M";
    if (Math.abs(value) >= 1e3) return "\u20B1" + Math.round(value / 1e3) + "K";
    return "\u20B1" + value;
};

// ---- Small helper to build sparkline (mini line) charts ----

function buildPaySparkline(canvasId, data, color) {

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

buildPaySparkline("sparkCollections", seriesOf(paymentsChart.collections), "#0AA66A");
buildPaySparkline("sparkSuccess", seriesOf(paymentsChart.success), "#2563EB");
buildPaySparkline("sparkPending", seriesOf(paymentsChart.pending), "#F59E0B");
buildPaySparkline("sparkRefunds", seriesOf(paymentsChart.refunds), "#D62828");
buildPaySparkline("sparkAverage", seriesOf(paymentsChart.average), "#7C5CFC");
buildPaySparkline("sparkProcessing", seriesOf(paymentsChart.processing), "#0AA6C9");

// ---- Collections Overview (line: Collections vs Refunds) ----

const collectionsLabels = Array.isArray(paymentsChart.labels) && paymentsChart.labels.length > 0
    ? paymentsChart.labels
    : ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

const collectionsCtx = document.getElementById("collectionsOverviewChart");

if (collectionsCtx) {

    new Chart(collectionsCtx, {

        type: "line",

        data: {
            labels: collectionsLabels,
            datasets: [{
                label: "Collections",
                data: seriesOf(paymentsChart.collections),
                borderColor: "#0AA66A",
                backgroundColor: "rgba(10,166,106,0.06)",
                borderWidth: 3,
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
                    ticks: {
                        callback: moneyTick,
                        font: { size: 10 },
                        color: "#64748B"
                    },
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

// ---- Payment Method Distribution — Donut Chart ----

const methodSlices = Array.isArray(window.paymentsChartData && window.paymentsChartData.methodDonut)
    ? window.paymentsChartData.methodDonut
    : [];
const methodDonutLabels = methodSlices.length > 0 ? methodSlices.map(function (s) { return s.name; }) : ["No payments"];
const methodDonutValues = methodSlices.length > 0 ? methodSlices.map(function (s) { return s.value; }) : [0];
const methodDonutColors = methodSlices.length > 0
    ? methodSlices.map(function (s) { return s.color; })
    : ["#94A3B8"];

const methodDonutCtx = document.getElementById("paymentMethodDonut");

if (methodDonutCtx) {

    new Chart(methodDonutCtx, {

        type: "doughnut",

        data: {
            labels: methodDonutLabels,
            datasets: [{
                data: methodDonutValues,
                backgroundColor: methodDonutColors,
                borderWidth: 0,
                hoverOffset: 4
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "70%",
            plugins: {
                legend: { display: false },
                tooltip: { enabled: true }
            }
        }

    });

}

// ---- Live search, filters, pagination (AJAX) + CSV export ----
// ---- Transaction row selection -> updates the Payment Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    let tableWrap = document.getElementById("paymentsTableWrap");
    let detailsPanel = document.getElementById("pay-details-printable");
    const filterForm = document.getElementById("paymentsFilters");

    let searchTimer = null;
    let loadCounter = 0;
    let currentPage = 1;
    let selectedPaymentId = null;

    // The server returns the table and the detail panel in one payload, so the
    // highlighted row, the panel and its Refund action always describe the same
    // receipt. Row click used to toggle a CSS class only, leaving the Refund
    // button bound to the first row while another row looked picked.
    function applyPaymentResults(html) {
        const parsed = new DOMParser().parseFromString(html, "text/html");

        [["paymentsTableWrap", "tableWrap"], ["pay-details-printable", "detailsPanel"]].forEach(function (pair) {
            const incoming = parsed.getElementById(pair[0]);
            const current = pair[0] === "paymentsTableWrap" ? tableWrap : detailsPanel;
            if (incoming && current && current.parentNode) {
                current.replaceWith(document.importNode(incoming, true));
                if (pair[0] === "paymentsTableWrap") tableWrap = document.getElementById("paymentsTableWrap");
                else detailsPanel = document.getElementById("pay-details-printable");
            }
        });
    }

    function loadPayments(page, paymentId) {

        if (!tableWrap || !filterForm) return;

        const params = new URLSearchParams(new FormData(filterForm));

        for (const [key, value] of Array.from(params.entries())) {
            if (value === "") params.delete(key);
        }

        // undefined = keep the current page (row click); a number = go there.
        if (page !== undefined) {
            currentPage = (page && page > 1) ? page : 1;
        }

        if (currentPage > 1) {
            params.set("page", currentPage);
        } else {
            params.delete("page");
        }

        if (paymentId) {
            params.set("payment_id", paymentId);
        } else if (page !== undefined) {
            // A filter or page change drops the selection: the previously
            // selected receipt may no longer be in the result set.
            params.delete("payment_id");
        }
        selectedPaymentId = paymentId || null;

        const url = filterForm.action + (params.toString() ? "?" + params.toString() : "");
        const requestId = ++loadCounter;

        var skel = window.HIMSkeleton ? window.HIMSkeleton.table(tableWrap, 6, 6) : null;

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                if (requestId !== loadCounter) return;
                applyPaymentResults(html);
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
            searchTimer = setTimeout(function () { loadPayments(1); }, 300);
        });
    }

    // Filter fields: apply instantly on change
    if (filterForm) {
        filterForm.querySelectorAll('select[name="status"], select[name="method"], select[name="payer"], select[name="department"], input[name="date_from"], input[name="date_to"], input[name="min_amount"], input[name="max_amount"]')
            .forEach(function (field) {
                field.addEventListener("change", function () { loadPayments(1); });
            });
    }

    // Prevent full form submit
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            loadPayments(1);
        });
    }

    // Pagination (delegated, since buttons are re-rendered by AJAX)
    document.addEventListener("click", function (e) {

        const btn = e.target.closest(".pay-pagination button");

        if (!btn || btn.disabled || btn.classList.contains("disabled")) return;

        const page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadPayments(page);

    });

    // Export button: download CSV of the currently filtered payments
    const exportBtn = document.querySelector("[data-export-url]");

    if (exportBtn && filterForm) {
        exportBtn.addEventListener("click", function () {
            const params = new URLSearchParams(new FormData(filterForm));

            for (const [key, value] of Array.from(params.entries())) {
                if (value === "") params.delete(key);
            }

            const exportUrl = exportBtn.getAttribute("data-export-url") + (params.toString() ? "?" + params.toString() : "");
            window.location.href = exportUrl;
        });
    }

    // Transaction row selection: re-render the panel from the server so the
    // details, the Download button and the Refund action follow the clicked row.
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".pay-table tbody tr[data-payment-id]");

        if (!row) return;
        if (e.target.closest("button, a, form")) return;

        const paymentId = row.getAttribute("data-payment-id");
        if (!paymentId || paymentId === selectedPaymentId) return;

        loadPayments(undefined, paymentId);

    });

});