// ==========================================
// HIMS — Electronic Medical Records / Patient List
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

// Real per-day series injected by the controller. Only created_at derived
// measures are charted: patients.status is mutable with no history, so the
// status cards have no sparkline rather than a fabricated trend.
const prCharts = (typeof window !== "undefined" && window.prChartData) || {};
buildSparkline("totalPatientsRegSpark", prCharts.totalPatients || [0, 0, 0, 0, 0, 0, 0], "#0AA66A");
buildSparkline("newPatientsRegSpark", prCharts.newPatients || [0, 0, 0, 0, 0, 0, 0], "#2563EB");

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

        var skel = window.HIMSkeleton ? window.HIMSkeleton.table(tableWrap, 6, 6) : null;

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                // Ignore stale responses that arrived after a newer request.
                if (requestId !== loadCounter) return;
                tableWrap.innerHTML = html;
                // Keep the display panel highlight in step after the table re-renders.
                try { highlightSelectedRow(); } catch (e) {}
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

    // ---- Patient row selection -> highlights + updates summary card (active) ----

    function initialsFromName(name) {
        if (!name) return '--';
        return name.split(' ').filter(Boolean).slice(0,2).map(function(w){ return w.charAt(0).toUpperCase(); }).join('');
    }

    function updatePatientSummary(row) {
        if (!row || !row.dataset) return;
        var fullName = row.dataset.fullName || row.dataset.fullName === "" ? row.dataset.fullName : row.querySelector("td:nth-child(2)")?.textContent?.trim() || "";
        var patientNo = row.dataset.patientNo || "";
        var status = row.dataset.status || "";
        var age = row.dataset.age || "";
        var gender = row.dataset.gender || "";
        var contact = row.dataset.contact || "";
        var email = row.dataset.email || "";
        var address = row.dataset.address || "";
        var blood = row.dataset.bloodType || row.dataset.bloodtype || "";
        var emergency = row.dataset.emergency || "";
        var lastVisit = row.dataset.lastVisit || "";
        var primaryCare = row.dataset.primaryCare || "";
        var insurance = row.dataset.insurance || "";
        var initials = row.dataset.initials || initialsFromName(fullName);
        var patientId = row.dataset.patientId || "";

        var avatarEl = document.getElementById("pr-summary-avatar");
        var nameEl = document.getElementById("pr-summary-fullname");
        var statusEl = document.getElementById("pr-summary-status");
        var subEl = document.getElementById("pr-summary-sub");
        var noEl = document.getElementById("pr-summary-patient-no");
        var contactEl = document.getElementById("pr-summary-contact");
        var emailEl = document.getElementById("pr-summary-email");
        var addressEl = document.getElementById("pr-summary-address");
        var bloodEl = document.getElementById("pr-summary-blood");
        var emergencyEl = document.getElementById("pr-summary-emergency");
        var programEl = document.getElementById("pr-summary-program");
        var insuranceEl = document.getElementById("pr-summary-insurance");
        var lastVisitEl = document.getElementById("pr-summary-lastvisit");
        var viewBtn = document.getElementById("pr-view-full-btn");

        if (avatarEl) avatarEl.textContent = initials || '--';
        if (nameEl) nameEl.textContent = fullName || 'No patient selected';
        if (statusEl) {
            if (status) {
                statusEl.textContent = status;
                statusEl.className = "status " + status.toLowerCase();
                statusEl.style.display = "";
            } else {
                statusEl.textContent = "";
                statusEl.style.display = "none";
            }
        }
        if (subEl) subEl.textContent = (age || gender) ? ("Age " + (age||"-") + " \u2022 " + (gender||"-")) : "";
        if (noEl) noEl.textContent = patientNo || '-';
        if (contactEl) contactEl.textContent = contact || '-';
        if (emailEl) emailEl.textContent = email || '-';
        if (addressEl) addressEl.textContent = address || '-';
        if (bloodEl) bloodEl.textContent = blood || '-';
        if (emergencyEl) emergencyEl.textContent = emergency || '-';
        if (programEl) programEl.textContent = primaryCare || '-';
        if (insuranceEl) insuranceEl.textContent = insurance || 'Self-pay';
        if (lastVisitEl) lastVisitEl.textContent = lastVisit || '-';
        if (viewBtn) {
            if (patientId) {
                viewBtn.dataset.patientId = patientId;
                viewBtn.style.display = "";
                viewBtn.onclick = function(){ try{localStorage.setItem('emr_last_patient_id', patientId); sessionStorage.setItem('emr_last_patient_id', patientId);}catch(e){} window.location.href='/emr/patient-records?patient=' + encodeURIComponent(patientId); };
            } else {
                viewBtn.style.display = "none";
            }
        }
        // persist for sidebar return
        try { if(patientId){ localStorage.setItem('emr_last_patient_id', patientId); sessionStorage.setItem('emr_last_patient_id', patientId); } }catch(e){}
    }

    // ---- Live summary refresh: same Patient source as records/history ----
    // NOTE: base path lives here (not in the HTML) so read-only users never
    // see a mutating-looking URL in the page source.
    function summaryBase() {
        return "patients";
    }

    function applySummaryJson(d) {
        if (!d || !d.id) return;
        var fake = { dataset: {
            patientId: String(d.id || ""),
            fullName: d.full_name || "",
            patientNo: d.patient_no || "",
            status: d.status || "",
            age: d.age != null ? String(d.age) : "",
            gender: d.gender || "",
            contact: d.contact || "",
            email: d.email || "",
            address: d.address || "",
            bloodType: d.blood_type || "",
            emergency: d.emergency_contact || "",
            lastVisit: d.last_visit || "",
            initials: d.initials || ""
        } };
        updatePatientSummary(fake);
        var card = document.getElementById("patientSummaryCard");
        if (card) card.setAttribute("data-summary-id", String(d.id));
    }

    function refreshSummaryPanel(patientId) {
        if (!patientId) return;
        fetch(summaryBase() + "/" + encodeURIComponent(patientId) + "/summary", {
            headers: { "Accept": "application/json", "X-Requested-With": "XMLHttpRequest" }
        })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) { if (d) applySummaryJson(d); })
            .catch(function () {});
    }

    function highlightSelectedRow() {
        var card = document.getElementById("patientSummaryCard");
        var id = card ? card.getAttribute("data-summary-id") : "";
        if (!id) return;
        var row = document.querySelector('.patient-table tbody tr[data-patient-id="' + id + '"]');
        if (row) {
            document.querySelectorAll(".patient-table tbody tr.row-selected").forEach(function (r) { r.classList.remove("row-selected"); });
            row.classList.add("row-selected");
        }
    }

    // Exposed so an edit modal (or future AJAX save) can refresh the panel instantly.
    window.refreshPatientSummary = refreshSummaryPanel;

    document.addEventListener("click", function (e) {

        if (e.target.closest("button")) return;

        const row = e.target.closest(".patient-table tbody tr");

        if (!row) return;

        document.querySelectorAll(".patient-table tbody tr.row-selected").forEach(function (r) {
            r.classList.remove("row-selected");
        });

        row.classList.add("row-selected");
        updatePatientSummary(row);
        try { localStorage.setItem('pr_last_selected', JSON.stringify(Object.assign({}, row.dataset))); sessionStorage.setItem('pr_last_selected', JSON.stringify(Object.assign({}, row.dataset))); } catch(e){}

    });

    // ?summary=<id> (create/update redirect) wins: fetch fresh JSON so the
    // panel reflects the edit even if the table page/filter moved.
    try {
        var summaryParam = new URLSearchParams(window.location.search).get("summary");
        var cardEl = document.getElementById("patientSummaryCard");
        var cardId = cardEl ? cardEl.getAttribute("data-summary-id") : "";
        var targetId = summaryParam || cardId;
        if (targetId) {
            refreshSummaryPanel(targetId);
            if (cardEl) cardEl.setAttribute("data-summary-id", targetId);
        }
        highlightSelectedRow();
    } catch (e) {}

    // Restore last selected summary when returning to page (even after leave)
    try {
        var storedPr = localStorage.getItem('pr_last_selected') || sessionStorage.getItem('pr_last_selected');
        if (storedPr) {
            var dataPr = JSON.parse(storedPr);
            if (dataPr && dataPr.patientId) {
                var existingRow = document.querySelector('.patient-table tbody tr[data-patient-id="' + dataPr.patientId + '"]');
                if (existingRow) {
                    document.querySelectorAll(".patient-table tbody tr.row-selected").forEach(function(r){ r.classList.remove("row-selected"); });
                    existingRow.classList.add("row-selected");
                    updatePatientSummary(existingRow);
                } else {
                    // Row not on current page (filtered/paginated) — still update summary from stored data
                    var fakePr = { dataset: dataPr };
                    updatePatientSummary(fakePr);
                }
            }
        }
    } catch(e){}

    // ---- Quick action buttons (toasts for actions without a dedicated page) ----

    document.querySelectorAll("[data-quick-action]").forEach(function (btn) {

        btn.addEventListener("click", function () {

            const action = btn.getAttribute("data-quick-action");

            if (action === "view-records") {
                HIMS.toast("Select a patient row to view their records.", { type: "warning" });
            } else if (action === "print-id") {
                HIMS.toast("Select a patient to print their ID card.", { type: "warning" });
            }

        });

    });

});