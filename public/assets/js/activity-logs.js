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

// ---- AJAX filtering & pagination (enhanced) ----

document.addEventListener("DOMContentLoaded", function () {

    var tableBody = document.getElementById("al-table-body");
    var paginationFooter = document.getElementById("al-pagination-footer");
    var filterForm = document.getElementById("al-filter-form");
    var perPageSelect = document.getElementById("al-per-page");
    var refreshBtn = document.getElementById("al-refresh");
    var ajaxUrl = filterForm ? filterForm.dataset.ajaxUrl : null;
    var isFetching = false;

    function buildParams(page) {
        var params = new URLSearchParams();
        if (filterForm) {
            var fd = new FormData(filterForm);
            fd.forEach(function (value, key) {
                var v = String(value).trim();
                if (v !== "" && v !== null) params.append(key, v);
            });
        }
        if (perPageSelect && perPageSelect.value) params.set("per_page", perPageSelect.value);
        if (page) params.set("page", String(page));
        return params;
    }

    function setLoading(loading) {
        isFetching = loading;
        // Skeleton rows replace the tbody content, so never dim it here.
        if (tableBody) tableBody.style.opacity = "";
        if (perPageSelect) perPageSelect.disabled = loading;
        if (refreshBtn) {
            refreshBtn.disabled = loading;
            var icon = refreshBtn.querySelector("i");
            if (icon) {
                if (loading) icon.classList.add("fa-spin");
                else icon.classList.remove("fa-spin");
            }
            refreshBtn.style.opacity = loading ? "0.7" : "";
            refreshBtn.style.cursor = loading ? "wait" : "";
        }
        if (paginationFooter) {
            paginationFooter.querySelectorAll(".al-pagination button").forEach(function (b) {
                b.disabled = loading ? true : b.hasAttribute("data-disabled-original");
                if (loading) b.style.cursor = "wait";
                else b.style.cursor = "";
            });
        }
    }

    function pushState(params) {
        try {
            var newUrl = window.location.pathname + "?" + params.toString();
            history.replaceState(null, "", newUrl);
        } catch (e) {}
    }

    function scrollToTable() {
        var card = document.querySelector(".al-table-card");
        if (card) card.scrollIntoView({ behavior: "smooth", block: "start" });
    }

    function fetchLogs(page) {
        if (!ajaxUrl || isFetching) return;
        var params = buildParams(page);
        pushState(params);
        setLoading(true);
        var logSkel = window.HIMSkeleton ? window.HIMSkeleton.rows(tableBody, 4, 6) : null;

        fetch(ajaxUrl + "?" + params.toString(), {
            headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" }
        })
        .then(function (res) {
            if (!res.ok) throw new Error("HTTP " + res.status);
            return res.json();
        })
        .then(function (data) {
            if (tableBody) tableBody.innerHTML = data.html || '<tr><td colspan="4" class="text-center">No activity logs found.</td></tr>';
            if (paginationFooter) paginationFooter.innerHTML = data.pagination || "";
            // re-mark disabled state store
            if (paginationFooter) {
                paginationFooter.querySelectorAll(".al-pagination button[disabled]").forEach(function (b) { b.setAttribute("data-disabled-original","1"); });
            }
            bindPagination();
            bindRowSelection();
            if (page && Number(page) > 1) scrollToTable();
        })
        .catch(function (err) {
            console.error("[ActivityLogs] fetch failed:", err);
            if (tableBody) {
                // keep existing rows but could show toast
                console.warn("Failed to load logs. Please retry.");
            }
        })
        .finally(function () {
            if (logSkel) logSkel.stop();
            setLoading(false);
        });
    }

    function bindPagination() {
        if (!paginationFooter) return;
        // store original disabled for setLoading restore
        paginationFooter.querySelectorAll(".al-pagination button[disabled]").forEach(function (b) { b.setAttribute("data-disabled-original","1"); });
        paginationFooter.querySelectorAll(".al-pagination button[data-page]:not([disabled])").forEach(function (btn) {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", function () {
                handlePaginationClick(btn.dataset.page);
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
        detailsEl.style.cssText = "background:var(--bg-soft);border:1px solid var(--border-card);border-radius:12px;padding:14px;min-height:40px;font-size:13.5px;color:var(--text-primary);line-height:1.7;white-space:pre-wrap;word-break:break-word;";
        function decodeHTMLEntities(str) {
            if (!str || typeof str !== "string") return str;
            var txt = document.createElement("textarea");
            txt.innerHTML = str;
            return txt.value;
        }
        function cleanValue(v) {
            if (Array.isArray(v)) return v.join(', ');
            if (v === null || v === undefined) return '';
            var s = String(v);
            s = decodeHTMLEntities(s);
            s = s.replace(/</g,"&lt;").replace(/>/g,"&gt;");
            // strip surrounding quotes and brackets if stray
            s = s.replace(/^["'\s]+|["'\s]+$/g, '').trim();
            s = s.replace(/^\s*\{|\}\s*$/g, '').replace(/^\s*\[|\]\s*$/g, '').trim();
            s = s.replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&amp;/g, '&');
            s = s.replace(/^["']|["']$/g, '').trim();
            return s;
        }
        function tryParseDetails(raw) {
            if (!raw || raw === "null" || raw === "") return null;
            var decodedRaw = decodeHTMLEntities(String(raw)).trim();
            // also unescape typical JSON entity leftovers
            decodedRaw = decodedRaw.replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&amp;/g, '&');
            try {
                var d = JSON.parse(decodedRaw);
                if (typeof d === "string" && d.trim() && (d.trim().startsWith("{") || d.trim().startsWith("["))) {
                    try { var inner = decodeHTMLEntities(d); inner = inner.replace(/&quot;/g,'"'); return JSON.parse(inner); } catch(e2){ return d; }
                }
                return d;
            } catch(e){ return null; }
        }
        function formatLabel(k) {
            return k.replace(/[_-]/g, " ").replace(/\b\w/g, function(l){ return l.toUpperCase(); });
        }
        // normalize raw details once (decode entities, trim)
        var rawDetails = data.details == null ? "" : String(data.details);
        rawDetails = decodeHTMLEntities(rawDetails);
        try {
            var decoded = tryParseDetails(rawDetails);
            // double-encoded string case
            if (typeof decoded === "string" && decoded && (decoded.trim().startsWith("{") || decoded.trim().startsWith("["))) {
                var second = tryParseDetails(decoded);
                if (second && typeof second === "object") decoded = second;
            }
            if (decoded && typeof decoded === "object" && !Array.isArray(decoded)) {
                var keys = Object.keys(decoded).filter(function(k){ var v=decoded[k]; return v!==null && v!==undefined && String(v).trim()!==""; });
                if (!keys.length) {
                    detailsEl.textContent = "No additional details.";
                    detailsEl.style.color = "var(--text-secondary)";
                    detailsEl.style.fontStyle = "italic";
                } else if (keys.length === 1) {
                    // single field -> show only its value as plain text (e.g. {"error":"Invalid credentials attempt"} => "Invalid credentials attempt")
                    var soleKey = keys[0];
                    var soleVal = cleanValue(decoded[soleKey]);
                    if (!soleVal || soleVal === "—") soleVal = "No additional details.";
                    detailsEl.textContent = soleVal;
                    if (soleVal === "No additional details.") { detailsEl.style.color = "var(--text-secondary)"; detailsEl.style.fontStyle = "italic"; }
                    else { detailsEl.style.color = "var(--text-dark)"; detailsEl.style.fontStyle = "normal"; }
                } else {
                    // multiple fields -> readable list "Label: value" but no JSON symbols
                    // join as plain text lines, still without brackets/quotes
                    var html = "";
                    keys.forEach(function(k, idx){
                        var v = decoded[k];
                        var label = formatLabel(k);
                        var val = cleanValue(v);
                        if (!val) return;
                        var isLast = idx === keys.length - 1;
                        html += '<div style="padding:6px 0;' + (isLast ? '' : 'border-bottom:1px dashed var(--border-card);') + '"><span style="font-weight:500;color:var(--text-secondary);">' + label + ':</span> <span style="color:var(--text-dark);font-weight:400;">' + val + '</span></div>';
                    });
                    if (!html) {
                        detailsEl.textContent = "No additional details.";
                        detailsEl.style.color = "var(--text-secondary)";
                        detailsEl.style.fontStyle = "italic";
                    } else {
                        detailsEl.innerHTML = html;
                    }
                }
            } else if (decoded && Array.isArray(decoded)) {
                var arrVals = decoded.map(cleanValue).filter(function(x){ return x && x!==""; });
                var arrText = arrVals.join("  •  ");
                detailsEl.textContent = arrText || "No additional details.";
                if (!arrText) { detailsEl.style.color = "var(--text-secondary)"; detailsEl.style.fontStyle = "italic"; }
                else { detailsEl.style.color = "var(--text-dark)"; }
            } else if (typeof decoded === "string" && decoded.trim() !== "") {
                var sVal = cleanValue(decoded);
                detailsEl.textContent = sVal || "No additional details.";
                if (!sVal) { detailsEl.style.color = "var(--text-secondary)"; detailsEl.style.fontStyle = "italic"; }
            } else {
                var raw = rawDetails.trim();
                if (!raw || raw === "null" || raw === "{}" || raw === "[]") {
                    detailsEl.textContent = "No additional details.";
                    detailsEl.style.color = "var(--text-secondary)";
                    detailsEl.style.fontStyle = "italic";
                } else {
                    var decodedRawFallback = decodeHTMLEntities(raw);
                    var cleaned = cleanValue(raw);
                    // if raw looks like JSON fragment (contains colon and quotes), extract only the value(s) without keys/symbols
                    if (decodedRawFallback.indexOf(":") !== -1 && (decodedRawFallback.indexOf('"') !== -1 || decodedRawFallback.indexOf("'") !== -1)) {
                        try {
                            var m = decodedRawFallback.match(/:\s*["']([^"']+)["']/);
                            if (m && m[1]) {
                                cleaned = cleanValue(m[1]);
                            } else {
                                // collect all quoted values and join (e.g. "a":"1", "b":"2" => "1 • 2")
                                var vals = [];
                                var re = /:\s*["']([^"']+)["']/g;
                                var mm;
                                while ((mm = re.exec(decodedRawFallback)) !== null) {
                                    var vv = cleanValue(mm[1]);
                                    if (vv) vals.push(vv);
                                }
                                if (vals.length) cleaned = vals.join("  •  ");
                                else {
                                    var tmp2 = decodedRawFallback.replace(/[{}]/g, ' ').replace(/"/g, ' ').replace(/:/g, ' ').replace(/,/g, ' ').replace(/\s+/g, ' ').trim();
                                    if (tmp2) cleaned = cleanValue(tmp2);
                                }
                            }
                        } catch(e){}
                    }
                    // final strip of stray symbols
                    cleaned = cleaned.replace(/^["'\s:;,\-]+|["'\s:;,\-]+$/g, '').trim();
                    // if still contains JSON key pattern like 'error":', strip key
                    cleaned = cleaned.replace(/^[^:]*["']\s*:\s*/, '').trim();
                    cleaned = cleaned.replace(/^["']|["']$/g, '').trim();
                    detailsEl.textContent = cleaned || "No additional details.";
                    if (detailsEl.textContent === "No additional details.") { detailsEl.style.color = "var(--text-secondary)"; detailsEl.style.fontStyle = "italic"; }
                    else { detailsEl.style.color = "var(--text-dark)"; detailsEl.style.fontStyle = "normal"; }
                }
            }
        } catch (e) {
            var raw2 = decodeHTMLEntities(data.details || "");
            var cleaned2 = cleanValue(raw2);
            // if still contains JSON-like symbols, extract first quoted value
            if (raw2 && raw2.indexOf("&quot;") !== -1) {
                var m2 = raw2.match(/&quot;[^&]*&quot;\s*:\s*&quot;([^&]+)&quot;/);
                if (m2 && m2[1]) cleaned2 = cleanValue(m2[1]);
            }
            detailsEl.textContent = cleaned2 && cleaned2 !== "null" && cleaned2.trim() !== "" ? cleaned2 : "No additional details.";
            if (detailsEl.textContent === "No additional details.") { detailsEl.style.color = "var(--text-secondary)"; detailsEl.style.fontStyle = "italic"; }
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
                // Status-aware toast — replaces generic "not yet implemented" from global handler
                if (window.HIMS && window.HIMS.toast) {
                    var st = (row.dataset.status || "").toLowerCase();
                    var sev = (row.dataset.severity || "").toLowerCase();
                    if (st === "success") {
                        window.HIMS.toast("Activity completed successfully.", { type: "success" });
                    } else if (st === "failed" || sev === "critical") {
                        var act = row.dataset.action || "Activity";
                        window.HIMS.toast(act + " — requires attention.", { type: "danger" });
                    } else if (sev === "warning" || st === "warning") {
                        window.HIMS.toast("Activity completed with warning.", { type: "warning" });
                    } else {
                        window.HIMS.toast("Details opened.", { type: "success" });
                    }
                }
            });
        });
    }

    // ---- Named handlers for Show dropdown & Pagination ----

    function handlePerPageChange() {
        if (isFetching) return;
        // persist choice in localStorage for next visit
        try { localStorage.setItem("al_per_page", perPageSelect ? perPageSelect.value : "10"); } catch (e) {}
        fetchLogs(1);
    }

    function handlePaginationClick(page) {
        if (!page || isFetching) return;
        fetchLogs(page);
    }

    function handleRefresh() {
        if (isFetching) return;
        fetchLogs(1);
    }

    function validateDateFilters() {
        if (!filterForm) return true;
        var fromInput = filterForm.querySelector('input[name="date_from"]');
        var toInput = filterForm.querySelector('input[name="date_to"]');
        var errorEl = document.getElementById("al-filter-error");
        var from = fromInput ? fromInput.value : "";
        var to = toInput ? toInput.value : "";
        if (from && to && from > to) {
            if (errorEl) {
                errorEl.textContent = 'Invalid date range: "From" date cannot be after "To" date.';
                errorEl.style.display = "block";
            }
            if (fromInput) fromInput.style.borderColor = "#f87171";
            if (toInput) toInput.style.borderColor = "#f87171";
            return false;
        }
        if (errorEl) { errorEl.textContent = ""; errorEl.style.display = "none"; }
        if (fromInput) fromInput.style.borderColor = "";
        if (toInput) toInput.style.borderColor = "";
        return true;
    }

    function handleFilterSubmit(e) {
        if (e) e.preventDefault();
        if (!validateDateFilters()) return;
        fetchLogs(1);
    }

    // Filter form submit via AJAX
    if (filterForm) {
        filterForm.addEventListener("submit", handleFilterSubmit);
        // live clear date error on change
        var dateFromInput = filterForm.querySelector('input[name="date_from"]');
        var dateToInput = filterForm.querySelector('input[name="date_to"]');
        if (dateFromInput) dateFromInput.addEventListener("change", validateDateFilters);
        if (dateToInput) dateToInput.addEventListener("change", validateDateFilters);
        // also clear on input for manual typing
        if (dateFromInput) dateFromInput.addEventListener("input", function(){ if (dateFromInput.style.borderColor) validateDateFilters(); });
        if (dateToInput) dateToInput.addEventListener("input", function(){ if (dateToInput.style.borderColor) validateDateFilters(); });
    }

    // Clear filters (AJAX reset)
    var clearBtn = document.getElementById("al-clear-filters");
    if (clearBtn) {
        clearBtn.addEventListener("click", function(e){
            e.preventDefault();
            if (filterForm) filterForm.reset();
            var errEl = document.getElementById("al-filter-error");
            if (errEl) { errEl.textContent=""; errEl.style.display="none"; }
            if (filterForm) {
                filterForm.querySelectorAll('input, select').forEach(function(el){ el.style.borderColor=""; });
            }
            // push clean URL (keep per_page)
            var keepPerPage = perPageSelect ? perPageSelect.value : "";
            try {
                var p = new URLSearchParams();
                if (keepPerPage) p.set("per_page", keepPerPage);
                history.replaceState(null,"", window.location.pathname + (p.toString() ? "?" + p.toString() : ""));
            } catch(e){}
            fetchLogs(1);
        });
    }

    // Per-page change (Show dropdown)
    if (perPageSelect) {
        // restore from localStorage if no per_page in URL
        try {
            var urlParams = new URLSearchParams(window.location.search);
            if (!urlParams.has("per_page")) {
                var saved = localStorage.getItem("al_per_page");
                if (saved && ["10","15","25","50","100"].indexOf(saved) !== -1) {
                    perPageSelect.value = saved;
                }
            }
        } catch (e) {}
        perPageSelect.addEventListener("change", handlePerPageChange);
    }

    // Refresh button
    if (refreshBtn) {
        refreshBtn.addEventListener("click", handleRefresh);
    }

    // Expose helpers for inline handlers / debugging
    window.alFetchLogs = fetchLogs;
    window.alBuildParams = buildParams;
    window.alValidateDateFilters = validateDateFilters;
    window.alHandlePerPageChange = handlePerPageChange;
    window.alHandlePaginationClick = handlePaginationClick;
    window.alHandleRefresh = handleRefresh;
    window.alHandleFilterSubmit = handleFilterSubmit;

    bindPagination();
    bindRowSelection();
});
