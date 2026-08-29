// ==========================================
// HIMS — Administration / Activity Logs
// ==========================================

function buildAlSparkline(canvasId, data, color) {
    const ctx = document.getElementById(canvasId);
    if (!ctx) return;
    const gradient = ctx.getContext("2d").createLinearGradient(0, 0, 0, 32);
    gradient.addColorStop(0, color + "33");
    gradient.addColorStop(1, color + "00");
    new Chart(ctx, {
        type: "line",
        data: { labels: data.map((_, i) => i), datasets: [{ data: data, borderColor: color, backgroundColor: gradient, borderWidth: 2, pointRadius: 0, tension: 0.4, fill: true }] },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { enabled: false } },
            scales: { x: { display: false }, y: { display: false } },
            elements: { line: { borderJoinStyle: "round" } }
        }
    });
}

const alData = window.alChartData || {};
buildAlSparkline("sparkTotalActivities", alData.total || [0,0,0,0,0,0,0], "#0AA66A");
buildAlSparkline("sparkSuccessful", alData.successful || [0,0,0,0,0,0,0], "#2563EB");
buildAlSparkline("sparkWarning", alData.warning || [0,0,0,0,0,0,0], "#D97706");
buildAlSparkline("sparkCritical", alData.critical || [0,0,0,0,0,0,0], "#E0538A");
buildAlSparkline("sparkUniqueUsers", alData.uniqueUsers || [0,0,0,0,0,0,0], "#8B5CF6");
buildAlSparkline("sparkFailedAttempts", alData.failed || [0,0,0,0,0,0,0], "#0FA98A");

const alSeverityData = window.alSeverityData || [];
const activityDonutCtx = document.getElementById("activityOverviewDonut");
if (activityDonutCtx) {
    new Chart(activityDonutCtx, {
        type: "doughnut",
        data: {
            datasets: [{
                data: alSeverityData.length ? alSeverityData : [90.2, 7.0, 2.8],
                backgroundColor: ["#2563EB", "#D97706", "#DC2626"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, cutout: "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

// ---- AJAX filtering & pagination ----

document.addEventListener("DOMContentLoaded", function () {

    var tableBody = document.getElementById("al-table-body");
    var paginationFooter = document.getElementById("al-pagination-footer");
    var filterForm = document.getElementById("al-filter-form");
    var perPageSelect = document.getElementById("al-per-page");
    var refreshBtn = document.getElementById("al-refresh");
    var ajaxUrl = filterForm ? filterForm.dataset.ajaxUrl : null;

    function fetchLogs(page) {
        if (!ajaxUrl) return;
        var params = new URLSearchParams(filterForm.serialize());
        if (page) params.set("page", page);
        if (perPageSelect) params.set("per_page", perPageSelect.value);

        fetch(ajaxUrl + "?" + params.toString(), {
            headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (tableBody) tableBody.innerHTML = data.html;
            if (paginationFooter) paginationFooter.innerHTML = data.pagination;
            bindPagination();
            bindRowSelection();
        });
    }

    function bindPagination() {
        if (!paginationFooter) return;
        paginationFooter.querySelectorAll(".al-pagination button[data-page]:not([disabled])").forEach(function (btn) {
            btn.addEventListener("click", function () {
                fetchLogs(btn.dataset.page);
            });
        });
    }

    // Modal elements
    var modal = document.getElementById("al-detail-modal");
    var modalBackdrop = document.getElementById("al-modal-backdrop");
    var modalClose = document.getElementById("al-modal-close");
    function openAlModal(data) {
        if (!modal) return;
        document.getElementById("al-modal-action").textContent = data.action || "Activity Details";
        document.getElementById("al-modal-time").textContent = data.loggedAt || "";
        document.getElementById("al-modal-user").textContent = data.user || "—";
        document.getElementById("al-modal-module").innerHTML = '<span class="al-module-tag auth">' + (data.module || "—") + '</span>';
        document.getElementById("al-modal-ip").textContent = data.ip || "—";
        document.getElementById("al-modal-device").textContent = data.device || "Unknown device";
        document.getElementById("al-modal-severity").innerHTML = '<span class="al-severity-pill ' + (data.severity ? data.severity.toLowerCase() : 'info') + '">' + (data.severity || "—") + '</span>';
        document.getElementById("al-modal-status").innerHTML = '<span class="al-status-pill ' + (data.status ? data.status.toLowerCase() : '') + '">' + (data.status || "—") + '</span>';
        document.getElementById("al-modal-datetime").textContent = data.loggedAtFull || data.loggedAt || "—";
        var detailsEl = document.getElementById("al-modal-details");
        detailsEl.innerHTML = "";
        try {
            var decoded = JSON.parse(data.details || "null");
            if (decoded && typeof decoded === "object" && !Array.isArray(decoded)) {
                Object.keys(decoded).forEach(function (k) {
                    var v = decoded[k];
                    var label = k.replace(/[_-]/g, " ").replace(/\b\w/g, function (l) { return l.toUpperCase(); });
                    var isHighlight = ["email","role","emp_id","emp id"].indexOf(k.toLowerCase()) !== -1;
                    var pill = document.createElement("span");
                    pill.style.cssText = "display:inline-flex;align-items:center;gap:4px;padding:7px 10px;border-radius:999px;font-size:13px;line-height:1;" + (isHighlight ? "background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;font-weight:600;" : "background:#fff;border:1px solid #e2e8f0;color:#334155;");
                    pill.innerHTML = '<strong style="font-weight:700;">' + label + ':</strong> ' + (Array.isArray(v) ? JSON.stringify(v) : String(v));
                    detailsEl.appendChild(pill);
                });
                if (!Object.keys(decoded).length) detailsEl.innerHTML = '<span style="color:#64748b;font-size:13px;">No additional details</span>';
            } else if (decoded) {
                detailsEl.innerHTML = '<span style="color:#334155;font-size:13px;">' + String(decoded) + '</span>';
            } else {
                var raw = data.details && data.details !== "null" ? data.details : "";
                detailsEl.innerHTML = raw ? '<span style="color:#334155;font-size:13px;">' + raw + '</span>' : '<span style="color:#64748b;font-size:13px;">No details</span>';
            }
        } catch (e) {
            var raw2 = data.details || "";
            document.getElementById("al-modal-details").innerHTML = raw2 ? '<span style="color:#334155;font-size:13px;">' + raw2 + '</span>' : '<span style="color:#64748b;">No details</span>';
        }
        modal.style.display = "flex";
        document.body.style.overflow = "hidden";
    }
    function closeAlModal() {
        if (!modal) return;
        modal.style.display = "none";
        document.body.style.overflow = "";
    }
    if (modalBackdrop) modalBackdrop.addEventListener("click", closeAlModal);
    if (modalClose) modalClose.addEventListener("click", closeAlModal);
    document.addEventListener("keydown", function (e) { if (e.key === "Escape" && modal && modal.style.display === "flex") closeAlModal(); });

    function bindRowSelection() {
        if (!tableBody) return;
        tableBody.querySelectorAll("tr.al-log-row").forEach(function (row) {
            row.addEventListener("click", function () {
                tableBody.querySelectorAll("tr").forEach(function (r) { r.classList.remove("selected"); });
                row.classList.add("selected");
                openAlModal({
                    user: row.dataset.user,
                    action: row.dataset.action,
                    module: row.dataset.module,
                    details: row.dataset.details,
                    ip: row.dataset.ip,
                    device: row.dataset.device,
                    severity: row.dataset.severity,
                    status: row.dataset.status,
                    loggedAt: row.dataset.loggedAt,
                    loggedAtFull: row.dataset.loggedAtFull
                });
            });
        });
    }

    // Filter form submit via AJAX
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            fetchLogs(1);
        });
    }

    // Per-page change
    if (perPageSelect) {
        perPageSelect.addEventListener("change", function () {
            fetchLogs(1);
        });
    }

    // Refresh button
    if (refreshBtn) {
        refreshBtn.addEventListener("click", function () {
            fetchLogs(1);
        });
    }

    bindPagination();
    bindRowSelection();
});
