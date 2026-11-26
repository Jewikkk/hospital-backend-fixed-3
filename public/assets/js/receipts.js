// ==========================================
// HIMS — Billing & Discharge / Receipts
// ==========================================

// Real chart data injected from BillingController (falls back to zeros).
const receiptsChart = window.receiptsChartData || {};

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

function buildRcSparkline(canvasId, data, color) {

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

buildRcSparkline("sparkIssued", seriesOf(receiptsChart.issuedTrend), "#0AA66A");
buildRcSparkline("sparkTotalAmount", seriesOf(receiptsChart.amountTrend), "#2563EB");
buildRcSparkline("sparkMonthReceipts", seriesOf(receiptsChart.issued), "#F59E0B");
buildRcSparkline("sparkMonthAmount", seriesOf(receiptsChart.amount), "#7C5CFC");
buildRcSparkline("sparkRefunds", seriesOf(receiptsChart.refundsTrend), "#0AA6C9");
buildRcSparkline("sparkAverage", seriesOf(receiptsChart.average), "#D69E2E");

// ---- Receipts Trend (line: Receipts vs Refunds) ----

const receiptsLabels = Array.isArray(receiptsChart.labels) && receiptsChart.labels.length > 0
    ? receiptsChart.labels
    : ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];

const receiptsTrendCtx = document.getElementById("receiptsTrendChart");

if (receiptsTrendCtx) {

    new Chart(receiptsTrendCtx, {

        type: "line",

        data: {
            labels: receiptsLabels,
            datasets: [{
                label: "Receipts",
                data: seriesOf(receiptsChart.amount),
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

// ---- Receipt by Payment Method — Donut Chart ----

const methodSlices = Array.isArray(window.receiptsChartData && window.receiptsChartData.methodDonut)
    ? window.receiptsChartData.methodDonut
    : [];
const methodDonutLabels = methodSlices.length > 0 ? methodSlices.map(function (s) { return s.name; }) : ["No receipts"];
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

// ---- Receipt row selection -> updates the Receipt Details panel ----

// ---- Live search, filters, pagination (AJAX) + CSV export ----
// ---- Receipt row selection -> updates the Receipt Details panel ----

document.addEventListener("DOMContentLoaded", function () {

    let tableWrap = document.getElementById("receiptsTableWrap");
    let detailsPanel = document.getElementById("rc-details-printable");
    const filterForm = document.getElementById("receiptsFilters");

    let searchTimer = null;
    let loadCounter = 0;
    let currentPage = 1;
    let selectedReceiptId = null;

    // The server returns the table and the receipt panel in one payload, so the
    // highlighted row and the printed Official Receipt always describe the same
    // payment. Row click used to toggle a CSS class only, leaving the panel on
    // the first row's receipt.
    function applyReceiptResults(html) {
        const parsed = new DOMParser().parseFromString(html, "text/html");

        [["receiptsTableWrap", "tableWrap"], ["rc-details-printable", "detailsPanel"]].forEach(function (pair) {
            const incoming = parsed.getElementById(pair[0]);
            const current = pair[0] === "receiptsTableWrap" ? tableWrap : detailsPanel;
            if (incoming && current && current.parentNode) {
                current.replaceWith(document.importNode(incoming, true));
                if (pair[0] === "receiptsTableWrap") tableWrap = document.getElementById("receiptsTableWrap");
                else detailsPanel = document.getElementById("rc-details-printable");
            }
        });
    }

    function loadReceipts(page, receiptId) {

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

        if (receiptId) {
            params.set("receipt_id", receiptId);
        } else if (page !== undefined) {
            // A filter or page change drops the selection: the previously
            // selected receipt may no longer be in the result set.
            params.delete("receipt_id");
        }
        selectedReceiptId = receiptId || null;

        const url = filterForm.action + (params.toString() ? "?" + params.toString() : "");
        const requestId = ++loadCounter;

        var skel = window.HIMSkeleton ? window.HIMSkeleton.table(tableWrap, 6, 6) : null;

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                if (requestId !== loadCounter) return;
                applyReceiptResults(html);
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
            searchTimer = setTimeout(function () { loadReceipts(1); }, 300);
        });
    }

    // Filter fields: apply instantly on change
    if (filterForm) {
        filterForm.querySelectorAll('select[name="status"], select[name="method"], select[name="payer"], select[name="department"], input[name="date_from"], input[name="date_to"], input[name="min_amount"], input[name="max_amount"]')
            .forEach(function (field) {
                field.addEventListener("change", function () { loadReceipts(1); });
            });
    }

    // Prevent full form submit
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            loadReceipts(1);
        });
    }

    // Pagination (delegated, since buttons are re-rendered by AJAX)
    document.addEventListener("click", function (e) {

        const btn = e.target.closest(".rc-pagination button");

        if (!btn || btn.disabled || btn.classList.contains("disabled")) return;

        const page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadReceipts(page);

    });

    // Export button: download CSV of the currently filtered receipts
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

    // Receipt row selection: re-render the panel from the server so the receipt
    // details and the Download button follow the clicked row.
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".rc-table tbody tr[data-receipt-id]");

        if (!row) return;
        if (e.target.closest("button, a, form")) return;

        const receiptId = row.getAttribute("data-receipt-id");
        if (!receiptId || receiptId === selectedReceiptId) return;

        loadReceipts(undefined, receiptId);

    });

});