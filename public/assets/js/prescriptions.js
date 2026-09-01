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

    function updateRxPreview(row){
        if(!row || !row.dataset) return;
        var d = row.dataset;
        var card = document.getElementById("rx-preview-card");
        if(!card) return;
        var setText = function(id, val){ var el=document.getElementById(id); if(el) el.textContent = val || '-'; };
        setText("rx-preview-patient-name", d.patientName);
        var genderEl = document.getElementById("rx-preview-gender");
        if(genderEl){ genderEl.textContent = d.gender || '-'; genderEl.className = "badge-gender " + (d.gender||'').toLowerCase(); }
        setText("rx-preview-patient-no", d.patientNo);
        setText("rx-preview-age", d.age);
        setText("rx-preview-rx-no", d.rxNo);
        setText("rx-preview-priority", d.priority);
        var statusEl = document.getElementById("rx-preview-status");
        if(statusEl){ statusEl.textContent = d.status || '-'; statusEl.className = "badge-status " + (d.status||'').toLowerCase().replace(' ','-'); }
        setText("rx-preview-date", d.date);
        setText("rx-preview-prescribed-by", d.prescribedBy);
        setText("rx-preview-items-count", d.itemsCount || '0');
        // Avatar
        var avatar = document.getElementById("rx-preview-avatar");
        if(avatar && d.patientName){ avatar.src = "https://ui-avatars.com/api/?name=" + encodeURIComponent(d.patientName) + "&background=0AA66A&color=fff"; }
        var viewFull = document.getElementById("rx-preview-view-full");
        if(viewFull && d.prescriptionId){
            viewFull.href = "/emr/prescriptions/" + d.prescriptionId;
            viewFull.style.display = "";
        }
        // Show card if was empty
        var emptyEl = card.querySelector('div[style*="padding:32px"]');
        if(emptyEl) emptyEl.style.display="none";
        var patientBlock = document.getElementById("rx-preview-patient-block");
        if(patientBlock) patientBlock.style.display="";
        try{ if(d.patientId){ localStorage.setItem('emr_last_patient_id', d.patientId); sessionStorage.setItem('emr_last_patient_id', d.patientId); } }catch(e){}
    }

    // Prescription row selection (delegated for AJAX-rendered rows)
    document.addEventListener("click", function (e) {

        const row = e.target.closest(".rx-row");

        if (!row || e.target.closest(".lab-action-btn")) return;

        document.querySelectorAll(".rx-row").forEach(function (r) {
            r.classList.remove("active");
        });

        row.classList.add("active");
        updateRxPreview(row);
        try { localStorage.setItem('rx_last_selected', JSON.stringify(Object.assign({}, row.dataset))); sessionStorage.setItem('rx_last_selected', JSON.stringify(Object.assign({}, row.dataset))); } catch(ex){}

    });

    // Restore last prescription preview when returning
    try {
        var storedRx = localStorage.getItem('rx_last_selected') || sessionStorage.getItem('rx_last_selected');
        if(storedRx){
            var dataRx = JSON.parse(storedRx);
            if(dataRx && dataRx.prescriptionId){
                var rxRow = document.querySelector('.rx-row[data-prescription-id="' + dataRx.prescriptionId + '"]');
                if(rxRow){
                    document.querySelectorAll(".rx-row").forEach(function(r){ r.classList.remove("active"); });
                    rxRow.classList.add("active");
                    updateRxPreview(rxRow);
                } else {
                    var fakeRx = { dataset: dataRx };
                    updateRxPreview(fakeRx);
                }
            }
        }
    } catch(e){}

});