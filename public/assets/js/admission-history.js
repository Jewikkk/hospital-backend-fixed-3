// ==========================================
// HIMS — Electronic Medical Records / Admission History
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

buildSparkline("totalAdmissionsSpark", ((window.ahData||{}).sparks||{}).totalAdmissions||[0,0,0,0,0,0,0], "#0AA66A");
buildSparkline("thisMonthSpark", ((window.ahData||{}).sparks||{}).thisMonth||[0,0,0,0,0,0,0], "#2563EB");
buildSparkline("avgStaySpark", ((window.ahData||{}).sparks||{}).avgStay||[0,0,0,0,0,0,0], "#7C5CFC");
buildSparkline("readmissions30Spark", ((window.ahData||{}).sparks||{}).readmissions30||[0,0,0,0,0,0,0], "#D97706");
buildSparkline("readmissionRateSpark", ((window.ahData||{}).sparks||{}).readmissionRate||[0,0,0,0,0,0,0], "#E0538A");

// ---- Admission Trend (mini line chart) ----

const admissionTrendCtx = document.getElementById("admissionTrendMiniChart");

if (admissionTrendCtx) {

    const gradient = admissionTrendCtx.getContext("2d").createLinearGradient(0, 0, 0, 220);
    gradient.addColorStop(0, "rgba(10,166,106,0.18)");
    gradient.addColorStop(1, "rgba(10,166,106,0)");

    new Chart(admissionTrendCtx, {

        type: "line",

        data: {
            labels: (window.ahData||{}).labels||[],
            datasets: [{
                data: (window.ahData||{}).trend||[],
                borderColor: "#0AA66A",
                backgroundColor: gradient,
                borderWidth: 3,
                tension: 0.4,
                pointRadius: 4,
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
                    max: 40,
                    ticks: { stepSize: 10, font: { size: 11 }, color: "#64748B" },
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

// ---- Admission by Type (donut, real data from server) ----

const admissionTypeDonutCtx = document.getElementById("admissionTypeDonutChart");

if (admissionTypeDonutCtx) {

    let labels = [];
    let values = [];
    let colors = [];

    try {
        labels = JSON.parse(admissionTypeDonutCtx.getAttribute("data-labels") || "[]");
        values = JSON.parse(admissionTypeDonutCtx.getAttribute("data-values") || "[]");
        colors = JSON.parse(admissionTypeDonutCtx.getAttribute("data-colors") || "[]");
    } catch (e) {}

    if (values.length > 0) {

        new Chart(admissionTypeDonutCtx, {

            type: "doughnut",

            data: {
                labels: labels,
                datasets: [{
                    data: values,
                    backgroundColor: colors,
                    borderWidth: 0,
                    hoverOffset: 4
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: true,
                cutout: "72%",
                plugins: {
                    legend: { display: false },
                    tooltip: { enabled: true }
                }
            }

        });

    }

}

// ---- Live search + filter + pagination + card filtering (all AJAX) ----

document.addEventListener("DOMContentLoaded", function () {

    const tableWrap = document.getElementById("admissionTableWrap");
    const filterForm = document.getElementById("admissionListFilters");
    const cardInput = filterForm ? filterForm.querySelector('input[name="card"]') : null;

    let searchTimer = null;
    let loadCounter = 0;

    function loadAdmissions(page) {

        if (!tableWrap || !filterForm) return;

        const params = new URLSearchParams(new FormData(filterForm));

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
                // Ignore stale responses that arrived after a newer request.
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

    // Search input: live results as you type (small debounce, no Enter needed).
    const searchInput = filterForm ? filterForm.querySelector('input[name="search"]') : null;

    if (searchInput) {
        searchInput.addEventListener("input", function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { loadAdmissions(1); }, 300);
        });
    }

    // Filter dropdowns: apply instantly on change.
    if (filterForm) {
        filterForm.querySelectorAll('select[name="status"], select[name="admission_type"]')
            .forEach(function (select) {
                select.addEventListener("change", function () { loadAdmissions(1); });
            });
    }

    // Prevent the filter form from doing a full-page submit.
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            loadAdmissions(1);
        });
    }

    // ---- Stat cards as table filters (click a card to filter the list) ----

    document.querySelectorAll(".stat-card").forEach(function (card) {

        card.addEventListener("click", function () {

            const cardFilter = card.getAttribute("data-card");

            document.querySelectorAll(".stat-card.active").forEach(function (c) {
                c.classList.remove("active");
            });

            if (cardFilter && cardInput) {
                card.classList.add("active");
                cardInput.value = cardFilter;
            } else if (cardInput) {
                cardInput.value = "";
            }

            loadAdmissions(1);

        });

    });

    // ---- Pagination (delegated, since buttons are re-rendered by AJAX) ----

    document.addEventListener("click", function (e) {

        const btn = e.target.closest(".page-btn");

        if (!btn || btn.disabled) return;

        const page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadAdmissions(page);

    });

    // ---- Filter button: toggle filter section visibility ----

    const filterToggleBtn = document.querySelector(".page-header-actions .btn-primary-pill");
    const filterSection = filterForm ? filterForm.closest(".analytics-card") : null;

    if (filterToggleBtn && filterSection) {
        filterToggleBtn.addEventListener("click", function () {
            filterSection.classList.toggle("filter-collapsed");
        });
    }

    // ---- Export Report button: download CSV of current filtered results ----

    const exportBtn = document.querySelector(".page-header-actions .btn-outline-pill");

    if (exportBtn) {
        exportBtn.addEventListener("click", function () {
            const params = new URLSearchParams(new FormData(filterForm));
            const exportUrl = exportBtn.getAttribute("data-export-url") + (params.toString() ? "?" + params.toString() : "");
            window.location.href = exportUrl;
        });
    }

    // ---- Admission row selection -> highlights + updates Admission Details (active) ----

    function updateAdmissionSummary(row) {
        if (!row || !row.dataset) return;
        var d = row.dataset;
        var avatar = document.getElementById("ad-summary-avatar");
        var nameEl = document.getElementById("ad-summary-fullname");
        var statusEl = document.getElementById("ad-summary-status");
        var subEl = document.getElementById("ad-summary-sub");
        var noEl = document.getElementById("ad-summary-admission-no");
        var adDateEl = document.getElementById("ad-summary-admission-date");
        var disDateEl = document.getElementById("ad-summary-discharge-date");
        var typeEl = document.getElementById("ad-summary-type");
        var diagEl = document.getElementById("ad-summary-diagnosis");
        var roomEl = document.getElementById("ad-summary-room-bed");
        var physEl = document.getElementById("ad-summary-physician");
        var billEl = document.getElementById("ad-summary-bill-status");
        var viewBtn = document.getElementById("ad-view-full-btn");

        // Same "no value" glyph the server renders, so a row click does not
        // visibly change how empty fields are drawn.
        var DASH = "—";
        var setText = function (el, val) { if (el) el.textContent = val || DASH; };

        function initials(name){ if(!name) return '--'; return name.split(' ').filter(Boolean).slice(0,2).map(function(w){return w.charAt(0).toUpperCase();}).join(''); }

        if (avatar) avatar.textContent = d.initials || initials(d.patientName) || '--';
        if (nameEl) nameEl.textContent = d.patientName || 'No admission selected';
        if (statusEl) {
            if (d.status) { statusEl.textContent = d.status; statusEl.className = "status " + d.status.toLowerCase(); statusEl.style.display=""; }
            else { statusEl.textContent=""; statusEl.style.display="none"; }
        }
        if (subEl) {
            var sub = "";
            if (d.patientNo) sub += "Patient ID: " + d.patientNo;
            if (d.age) sub += (sub ? " • " : "") + "Age " + d.age;
            if (d.gender) sub += (sub ? " • " : "") + d.gender;
            subEl.textContent = sub;
        }
        setText(noEl, d.admissionNo);
        setText(adDateEl, d.admissionDate);
        setText(disDateEl, d.dischargeDate);
        setText(typeEl, d.admissionType);
        setText(diagEl, d.diagnosis);
        setText(roomEl, d.roomBed);
        setText(physEl, d.physician);
        if (billEl) {
            billEl.innerHTML = "";
            var pill = document.createElement("span");
            pill.className = "pill " + (d.billClass || "pill-grey");
            pill.textContent = d.billStatus || DASH;
            billEl.appendChild(pill);
        }
        if (viewBtn) {
            if (d.patientId) { viewBtn.dataset.patientId = d.patientId; viewBtn.style.display=""; }
            else viewBtn.style.display="none";
        }
        try{ if(d.patientId){ localStorage.setItem('emr_last_patient_id', d.patientId); sessionStorage.setItem('emr_last_patient_id', d.patientId); } }catch(e){}
    }

    document.addEventListener("click", function (e) {

        if (e.target.closest("button")) return;

        const row = e.target.closest(".admission-table tbody tr");

        if (!row) return;

        document.querySelectorAll(".admission-table tbody tr.row-selected").forEach(function (r) {
            r.classList.remove("row-selected");
        });

        row.classList.add("row-selected");
        updateAdmissionSummary(row);
        try { localStorage.setItem('ad_last_selected', JSON.stringify(Object.assign({}, row.dataset))); sessionStorage.setItem('ad_last_selected', JSON.stringify(Object.assign({}, row.dataset))); } catch(e){}

    });

    // Restore last selected admission when returning (persist across leave)
    try {
        var storedAd = localStorage.getItem('ad_last_selected') || sessionStorage.getItem('ad_last_selected');
        if (storedAd) {
            var dataAd = JSON.parse(storedAd);
            if (dataAd && (dataAd.admissionNo || dataAd.patientId)) {
                var selRow = null;
                if (dataAd.admissionNo) selRow = document.querySelector('.admission-table tbody tr[data-admission-no="' + dataAd.admissionNo + '"]');
                if (!selRow && dataAd.patientId) selRow = document.querySelector('.admission-table tbody tr[data-patient-id="' + dataAd.patientId + '"]');
                if (selRow) {
                    document.querySelectorAll(".admission-table tbody tr.row-selected").forEach(function(r){ r.classList.remove("row-selected"); });
                    selRow.classList.add("row-selected");
                    updateAdmissionSummary(selRow);
                } else {
                    var fakeAd = { dataset: dataAd };
                    updateAdmissionSummary(fakeAd);
                }
            }
        }
    } catch(e){}

});