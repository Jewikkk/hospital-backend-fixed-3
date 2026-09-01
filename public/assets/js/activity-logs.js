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
        var moduleClassMap = { "Electronic Medical Records":"emr", "Billing & Discharge":"billing", "Insurance Claims":"insurance", "Healthcare Analytics":"analytics", "Authentication":"auth", "Administration":"admin" };
        var modClass = moduleClassMap[data.module] || "auth";
        document.getElementById("al-modal-module").innerHTML = '<span class="al-module-tag ' + modClass + '">' + (data.module || "—") + '</span>';
        var actDetail = document.getElementById("al-modal-action-detail");
        if (actDetail) actDetail.textContent = data.action || "—";
        document.getElementById("al-modal-ip").textContent = data.ip || "—";
        document.getElementById("al-modal-device").textContent = data.device || "Unknown device";
        document.getElementById("al-modal-severity").innerHTML = '<span class="al-severity-pill ' + (data.severity ? data.severity.toLowerCase() : 'info') + '">' + (data.severity || "—") + '</span>';
        document.getElementById("al-modal-status").innerHTML = '<span class="al-status-pill ' + (data.status ? data.status.toLowerCase() : '') + '">' + (data.status || "—") + '</span>';
        document.getElementById("al-modal-datetime").textContent = data.loggedAtFull || data.loggedAt || "—";
        var detailsEl = document.getElementById("al-modal-details");
        detailsEl.innerHTML = "";
        // Make modal details a clear grid with highlighted main info
        detailsEl.style.cssText = "display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px;min-height:40px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px;";
        var iconMap = { email:"fa-envelope", role:"fa-shield-halved", emp_id:"fa-id-badge", department:"fa-building", system_name:"fa-hospital", system_short_name:"fa-tag", hospital_name:"fa-hospital", target_email:"fa-envelope", deleted_user:"fa-user-xmark", new_role:"fa-user-gear", new_status:"fa-toggle-on", login_at:"fa-clock", attempted_at:"fa-clock", logout_at:"fa-right-from-bracket", default_dashboard:"fa-table-columns", items_per_page:"fa-list-ol" };
        var mainKeys = ["email","role","emp_id","emp id","system_name","system_short_name","hospital_name","target_email","deleted_user","new_role","new_status","department","login_at","attempted_at","logout_at"];
        function cleanValue(v) {
            if (Array.isArray(v)) return v.join(', ');
            if (v === null || v === undefined) return '—';
            var s = String(v).replace(/</g,"&lt;");
            // Strip surrounding JSON brackets/quotes if somehow still present (never show code)
            s = s.replace(/^\s*\{|\}\s*$/g, '').replace(/^\s*\[|\]\s*$/g, '').trim();
            return s;
        }
        function tryParseDetails(raw) {
            if (!raw || raw === "null" || raw === "") return null;
            try { var d = JSON.parse(raw); if (typeof d === "string" && (d.trim().startsWith("{") || d.trim().startsWith("["))) { try { return JSON.parse(d); } catch(e){ return d; } } return d; } catch(e){ return null; }
        }
        try {
            var decoded = tryParseDetails(data.details);
            // If still string after parse (double-encoded), try once more
            if (typeof decoded === "string" && (decoded.trim().startsWith("{") || decoded.trim().startsWith("["))) {
                var second = tryParseDetails(decoded);
                if (second && typeof second === "object") decoded = second;
            }
            if (decoded && typeof decoded === "object" && !Array.isArray(decoded)) {
                var keys = Object.keys(decoded);
                if (!keys.length) { detailsEl.innerHTML = '<span style="color:#64748b;font-size:13px;grid-column:1/-1;">No additional details</span>'; }
                else {
                    keys.forEach(function (k) {
                        var v = decoded[k]; if (v === null || v === undefined || String(v).trim() === "") return;
                        var label = k.replace(/[_-]/g, " ").replace(/\b\w/g, function (l) { return l.toUpperCase(); });
                        var isHighlight = mainKeys.indexOf(k.toLowerCase()) !== -1;
                        var icon = iconMap[k.toLowerCase()] || (isHighlight ? "fa-star" : "fa-circle-info");
                        var card = document.createElement("div");
                        card.style.cssText = isHighlight
                            ? "background:#eff6ff;border:1px solid #2563EB;border-radius:10px;padding:12px;box-shadow:0 1px 3px rgba(37,99,235,0.08);"
                            : "background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:12px;";
                        var labelColor = isHighlight ? "#1e40af" : "#64748b";
                        var valueColor = isHighlight ? "#0f172a" : "#334155";
                        var valueWeight = isHighlight ? "700" : "600";
                        var valueSize = isHighlight ? "14px" : "13px";
                        card.innerHTML = '<p style="margin:0 0 6px;font-size:11px;letter-spacing:0.04em;text-transform:uppercase;color:' + labelColor + ';font-weight:700;display:flex;align-items:center;gap:6px;"><i class="fa-solid ' + icon + '" style="color:' + (isHighlight ? '#2563EB' : '#64748b') + ';"></i> ' + label + (isHighlight ? ' <span style="background:#2563EB;color:#fff;font-size:9px;padding:2px 6px;border-radius:999px;margin-left:4px;">MAIN</span>' : '') + '</p><div style="font-size:' + valueSize + ';color:' + valueColor + ';font-weight:' + valueWeight + ';word-break:break-word;line-height:1.4;">' + cleanValue(v) + '</div>';
                        detailsEl.appendChild(card);
                    });
                    if (!detailsEl.hasChildNodes()) detailsEl.innerHTML = '<span style="color:#64748b;font-size:13px;grid-column:1/-1;">No details to display</span>';
                }
            } else if (decoded && Array.isArray(decoded)) {
                detailsEl.style.display = "block";
                detailsEl.innerHTML = '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:12px;font-size:13px;color:#334155;">' + decoded.map(cleanValue).join(', ') + '</div>';
            } else if (decoded && typeof decoded === "string") {
                detailsEl.style.display = "block";
                detailsEl.innerHTML = '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:12px;font-size:13px;color:#334155;">' + cleanValue(decoded) + '</div>';
            } else {
                var raw = data.details && data.details !== "null" ? data.details : "";
                // Never show raw JSON brackets/code — clean it
                var cleaned = cleanValue(raw);
                // If raw was JSON object string that failed parse, try to extract values
                if (!cleaned || cleaned === "null" || cleaned === "") cleaned = "No details";
                else if (raw.trim().startsWith("{") || raw.trim().startsWith("[")) {
                    // Fallback: strip JSON syntax and show only values
                    try { var tmp = raw.replace(/[{}"\[\]]/g, ' ').replace(/,/g, ' • ').replace(/\s+/g, ' ').trim(); cleaned = tmp || cleaned; } catch(e){}
                }
                detailsEl.style.display = "block";
                detailsEl.innerHTML = '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:12px;font-size:13px;color:#334155;">' + cleaned + '</div>';
                if (!raw || raw === "null" || raw.trim() === "" || raw === "{}" || raw === "[]") detailsEl.innerHTML = '<span style="color:#64748b;font-size:13px;">No details</span>';
            }
        } catch (e) {
            var raw2 = data.details || "";
            var cleaned2 = cleanValue(raw2);
            detailsEl.style.display = "block";
            detailsEl.innerHTML = cleaned2 && cleaned2 !== "null" ? '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:12px;font-size:13px;color:#334155;">' + cleaned2 + '</div>' : '<span style="color:#64748b;">No details</span>';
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
