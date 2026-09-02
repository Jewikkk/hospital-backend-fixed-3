// ==========================================
// HIMS — Laboratory Results
// ==========================================

// Real chart data injected from EmrController (falls back to zeros).
const labChart = window.labChartData || {};

const fallbackSeries = [0, 0, 0, 0, 0, 0, 0];
const seriesOf = function (value) {
    return Array.isArray(value) && value.length > 0 ? value : fallbackSeries;
};

const labDayLabels = Array.isArray(labChart.dailyLabels) && labChart.dailyLabels.length > 0
    ? labChart.dailyLabels
    : ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
const dailyLabTotals = seriesOf(labChart.dailyTotals);

// ---- Daily Laboratory Tests (bar) ----

const dailyLabTestsCtx = document.getElementById("dailyLabTestsChart");

if (dailyLabTestsCtx) {

    new Chart(dailyLabTestsCtx, {

        type: "bar",

        data: {
            labels: labDayLabels,
            datasets: [{
                data: dailyLabTotals,
                backgroundColor: "#0AA66A",
                borderRadius: 6,
                maxBarThickness: 42
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                datalabels: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    suggestedMax: Math.max(...dailyLabTotals, 4),
                    ticks: { precision: 0, font: { size: 11 }, color: "#64748B" },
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

// ---- Test Category Distribution (donut) ----

const testCategoryDonutCtx = document.getElementById("testCategoryDonutChart");
const donutData = labChart.donut || {};
const donutLabels = Array.isArray(donutData.labels) && donutData.labels.length > 0 ? donutData.labels : ["No requests"];
const donutCounts = seriesOf(donutData.counts);
const donutColors = Array.isArray(donutData.colors) && donutData.colors.length > 0 ? donutData.colors : ["#94A3B8"];

if (testCategoryDonutCtx) {

    new Chart(testCategoryDonutCtx, {

        type: "doughnut",

        data: {
            labels: donutLabels,
            datasets: [{
                data: donutCounts,
                backgroundColor: donutColors,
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

// ---- Small helper to build sparkline (mini line) charts ----

function buildLabSparkline(canvasId, data, color) {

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

buildLabSparkline("totalTestsSparkline", seriesOf(labChart.sparkTotal), "#0AA66A");
buildLabSparkline("pendingTestsSparkline", seriesOf(labChart.sparkPending), "#F59E0B");
buildLabSparkline("processingSparkline", seriesOf(labChart.sparkProcessing), "#8B5CF6");
buildLabSparkline("releasedSparkline", seriesOf(labChart.sparkReleased), "#0AA66A");
buildLabSparkline("criticalSparkline", seriesOf(labChart.sparkCritical), "#D62828");

// ---- Live search + filter + pagination (AJAX) ----

document.addEventListener("DOMContentLoaded", function () {

    var tableWrap = document.getElementById("labTableWrap");
    var filterForm = document.getElementById("labListFilters");

    if (!tableWrap || !filterForm) return;

    var searchTimer = null;
    var loadCounter = 0;

    function loadLabResults(page) {

        var params = new URLSearchParams(new FormData(filterForm));

        if (page && page > 1) {
            params.set("page", page);
        } else {
            params.delete("page");
        }

        var url = filterForm.action + (params.toString() ? "?" + params.toString() : "");
        var requestId = ++loadCounter;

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

    var searchInput = filterForm.querySelector('input[name="search"]');

    if (searchInput) {
        searchInput.addEventListener("input", function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { loadLabResults(1); }, 300);
        });
    }

    filterForm.querySelectorAll('select[name="test_type"], select[name="status"], select[name="priority"]')
        .forEach(function (select) {
            select.addEventListener("change", function () { loadLabResults(1); });
        });

    filterForm.addEventListener("submit", function (e) {
        e.preventDefault();
        loadLabResults(1);
    });

    document.addEventListener("click", function (e) {

        var btn = e.target.closest(".page-btn");

        if (!btn || btn.disabled) return;

        var page = parseInt(btn.getAttribute("data-page"), 10);

        if (!page || page < 1) return;

        e.preventDefault();
        loadLabResults(page);

    });

    // ---- Lab row selection -> updates preview card (active) ----
    function updateLabPreview(row){
        if(!row || !row.dataset) return;
        var d = row.dataset;
        var card = document.getElementById("lab-preview-card");
        if(!card) return;
        // If empty state is showing, hide it and ensure patient block exists
        var emptyEl = card.querySelector('div[style*="padding:32px"]');
        if(emptyEl) emptyEl.style.display="none";
        var patientBlock = document.getElementById("lab-preview-patient-block");
        if(patientBlock) patientBlock.style.display="";
        var setText = function(id, val){ var el=document.getElementById(id); if(el) el.textContent = val || '-'; };
        var setHtml = function(id, val){ var el=document.getElementById(id); if(el) el.textContent = val || '-'; };
        setText("lab-preview-patient-name", d.patientName);
        setText("lab-preview-patient-no", d.patientNo);
        var genderEl = document.getElementById("lab-preview-gender");
        if(genderEl){ genderEl.textContent = d.gender || '-'; genderEl.className = "badge-gender " + (d.gender||'').toLowerCase(); }
        setText("lab-preview-age", d.age);
        setText("lab-preview-blood-type", d.bloodType);
        setText("lab-preview-admission-no", "-");
        setText("lab-preview-physician", d.requestedBy || d.physician || '-');
        setText("lab-preview-test-type", d.testType);
        setText("lab-preview-request-no", d.requestNo);
        var statusEl = document.getElementById("lab-preview-status");
        if(statusEl){ statusEl.textContent = d.status || '-'; statusEl.className = "badge-status " + (d.status||'').toLowerCase(); }
        setText("lab-preview-date", d.date);
        var viewFull = document.getElementById("lab-preview-view-full");
        if(viewFull && d.requestId){
            viewFull.href = "/emr/laboratory-results/" + d.requestId;
            viewFull.style.display="";
        }
        // Update result table placeholder — single reusable note (fix duplicate stacking)
        var resultWrap = card.querySelector(".lab-result-table-wrap");
        if(resultWrap){
            // Keep existing table but show note that full results require View Detail
            // NOTE: previously used resultWrap.querySelector which never found the sibling note,
            // causing a new <p> to be appended on every click. Query the card instead so we reuse one.
            var note = card.querySelector(".lab-preview-note");
            if(!note){
                note = document.createElement("p");
                note.className = "lab-preview-note";
                note.id = "lab-preview-note";
                note.style.cssText = "font-size:12px;color:var(--text-light);margin:8px 0 0;text-align:center;";
                resultWrap.parentNode.insertBefore(note, resultWrap.nextSibling);
            } else if(note.previousElementSibling !== resultWrap){
                // Re-anchor if DOM was rearranged
                resultWrap.parentNode.insertBefore(note, resultWrap.nextSibling);
            }
            // Cleanup duplicates left from the pre-fix bug (multiple siblings inserted before)
            var dupes = card.querySelectorAll(".lab-preview-note");
            for(var i = 1; i < dupes.length; i++){ dupes[i].remove(); }
            note.textContent = "Preview updated for " + (d.testType||'test') + " — click View Detail for full results.";
        }
        try{ if(d.patientId){ localStorage.setItem('emr_last_patient_id', d.patientId); sessionStorage.setItem('emr_last_patient_id', d.patientId); } }catch(e){}
    }

    document.addEventListener("click", function(e){
        if(e.target.closest("a.lab-req-link") || e.target.closest("a.lab-action-btn")) return;
        var row = e.target.closest(".lab-row");
        if(!row) return;
        document.querySelectorAll(".lab-row.row-selected").forEach(function(r){ r.classList.remove("row-selected"); });
        row.classList.add("row-selected");
        updateLabPreview(row);
        try { localStorage.setItem('lab_last_selected', JSON.stringify(Object.assign({}, row.dataset))); sessionStorage.setItem('lab_last_selected', JSON.stringify(Object.assign({}, row.dataset))); } catch(ex){}
    });

    // Restore last lab preview when returning
    try {
        var storedLab = localStorage.getItem('lab_last_selected') || sessionStorage.getItem('lab_last_selected');
        if(storedLab){
            var dataLab = JSON.parse(storedLab);
            if(dataLab && dataLab.requestId){
                var labRow = document.querySelector('.lab-row[data-request-id="' + dataLab.requestId + '"]');
                if(labRow){
                    document.querySelectorAll(".lab-row.row-selected").forEach(function(r){ r.classList.remove("row-selected"); });
                    labRow.classList.add("row-selected");
                    updateLabPreview(labRow);
                } else {
                    var fakeLab = { dataset: dataLab };
                    updateLabPreview(fakeLab);
                }
            }
        }
    } catch(e){}

});