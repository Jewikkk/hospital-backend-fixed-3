// ==========================================
// HIMS — Billing & Discharge / Billing
// ==========================================

// Real chart data injected from BillingController (falls back to zeros).
const billingChart = window.billingChartData || {};

const fallbackSeries = [0, 0, 0, 0, 0, 0, 0];
const seriesOf = function (value) {
    return Array.isArray(value) && value.length > 0 ? value : fallbackSeries;
};

const moneyTick = function (value) {
    if (Math.abs(value) >= 1e6) return "\u20B1" + (value / 1e6).toFixed(1).replace(/\.0$/, "") + "M";
    if (Math.abs(value) >= 1e3) return "\u20B1" + Math.round(value / 1e3) + "K";
    return "\u20B1" + value;
};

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

buildSparkline("totalRevenueTodaySpark", seriesOf(billingChart.revenue), "#0AA66A");
buildSparkline("outstandingBalanceSpark", seriesOf(billingChart.outstanding), "#D97706");
buildSparkline("invoicesGeneratedSpark", seriesOf(billingChart.invoicesGenerated), "#2563EB");
buildSparkline("paidInvoicesTodaySpark", seriesOf(billingChart.paidInvoices), "#7C5CFC");
buildSparkline("overdueInvoicesTodaySpark", seriesOf(billingChart.overdueInvoices), "#D62828");
buildSparkline("avgCollectionTimeSpark", seriesOf(billingChart.avgCollectionDays), "#0FA98A");

// ---- Revenue Overview (line chart) ----

const revenueLabels = Array.isArray(billingChart.labels) && billingChart.labels.length > 0
    ? billingChart.labels
    : ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
const revenueValues = seriesOf(billingChart.revenue);

const revenueOverviewCtx = document.getElementById("revenueOverviewChart");

if (revenueOverviewCtx) {

    const gradient = revenueOverviewCtx.getContext("2d").createLinearGradient(0, 0, 0, 220);
    gradient.addColorStop(0, "rgba(10,166,106,0.18)");
    gradient.addColorStop(1, "rgba(10,166,106,0)");

    new Chart(revenueOverviewCtx, {

        type: "line",

        data: {
            labels: revenueLabels,
            datasets: [{
                data: revenueValues,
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
                    ticks: {
                        callback: moneyTick,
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

const deptDonut = billingChart.deptDonut || {};
const deptDonutLabels = Array.isArray(deptDonut.labels) && deptDonut.labels.length > 0 ? deptDonut.labels : ["No invoices"];
const deptDonutValues = seriesOf(deptDonut.values);
const deptDonutColors = Array.isArray(deptDonut.colors) && deptDonut.colors.length > 0 ? deptDonut.colors : ["#94A3B8"];

const revenueByDeptDonutCtx = document.getElementById("revenueByDeptDonutChart");

if (revenueByDeptDonutCtx) {

    new Chart(revenueByDeptDonutCtx, {

        type: "doughnut",

        data: {
            labels: deptDonutLabels,
            datasets: [{
                data: deptDonutValues,
                backgroundColor: deptDonutColors,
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

    let tableWrap = document.getElementById("invoiceTableWrap");
    let summaryPanel = document.getElementById("bill-summary-printable");
    const filterForm = document.getElementById("billingFilters");

    let searchTimer = null;
    let loadCounter = 0;
    let currentPage = 1;
    let selectedInvoiceId = null;

    // The server returns the table and the summary panel in one payload, so the
    // highlighted row, the panel and its Void action always describe the same
    // invoice. Row click used to toggle a CSS class only, which left the Void
    // button bound to the first row's invoice while another row looked picked.
    function applyInvoiceResults(html) {
        const parsed = new DOMParser().parseFromString(html, "text/html");

        [["invoiceTableWrap", "tableWrap"], ["bill-summary-printable", "summaryPanel"]].forEach(function (pair) {
            const incoming = parsed.getElementById(pair[0]);
            const current = pair[0] === "invoiceTableWrap" ? tableWrap : summaryPanel;
            if (incoming && current && current.parentNode) {
                current.replaceWith(document.importNode(incoming, true));
                if (pair[0] === "invoiceTableWrap") tableWrap = document.getElementById("invoiceTableWrap");
                else summaryPanel = document.getElementById("bill-summary-printable");
            }
        });
    }

    function loadInvoices(page, invoiceId) {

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

        if (invoiceId) {
            params.set("invoice_id", invoiceId);
        } else if (page !== undefined) {
            // A filter or page change drops the selection: the previously
            // selected invoice may no longer be in the result set.
            params.delete("invoice_id");
        }
        selectedInvoiceId = invoiceId || null;

        const url = filterForm.action + (params.toString() ? "?" + params.toString() : "");
        const requestId = ++loadCounter;

        var skel = window.HIMSkeleton ? window.HIMSkeleton.table(tableWrap, 6, 6) : null;

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                if (requestId !== loadCounter) return;
                applyInvoiceResults(html);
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

// Invoice row selection: re-render the panel from the server so the
    // details, the Download button and the Void action follow the clicked row.
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".bill-table tbody tr[data-invoice-id]");

        if (!row) return;
        if (e.target.closest("button, a, form")) return;

        const invoiceId = row.getAttribute("data-invoice-id");
        if (!invoiceId || invoiceId === selectedInvoiceId) return;

        loadInvoices(undefined, invoiceId);

    });

    // ---- Generate Bill modal ---------------------------------------------
    //
    // Filter the admission list by the chosen patient. Picking a patient whose
    // admissions are all listed against other people is how a bill ends up on
    // the wrong stay, and the generator charges room, board and the
    // professional fee from that admission.

    var genPatient = document.getElementById("generatePatientId");
    var genAdmission = document.getElementById("generateAdmissionId");

    if (genPatient && genAdmission) {
        var genAllAdmissions = Array.prototype.map.call(
            genAdmission.querySelectorAll("option[data-patient-id]"),
            function (opt) {
                return { value: opt.value, text: opt.textContent, patientId: opt.getAttribute("data-patient-id") };
            }
        );

        genPatient.addEventListener("change", function () {
            var patientId = genPatient.value;
            var previous = genAdmission.value;

            // Keep the "no admission" option, then rebuild the rest.
            while (genAdmission.options.length > 1) {
                genAdmission.remove(1);
            }

            var stillThere = false;

            genAllAdmissions.forEach(function (admission) {
                if (admission.patientId !== patientId) return;
                var option = document.createElement("option");
                option.value = admission.value;
                option.textContent = admission.text;
                option.setAttribute("data-patient-id", admission.patientId);
                if (admission.value === previous) {
                    option.selected = true;
                    stillThere = true;
                }
                genAdmission.appendChild(option);
            });

            if (!stillThere) {
                genAdmission.selectedIndex = 0;
            }
        });
    }
});