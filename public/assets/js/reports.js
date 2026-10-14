// ==========================================
// HIMS — Healthcare Analytics / Reports
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    var routes = window.reportsRoutes || {};
    var urls = window.reportsUrls || {};
    var csrfToken = routes.csrfToken || "";

    // ==========================================
    // Response reading shared by the password-gated actions.
    //
    // A failed password check comes back as JSON 422 with a message, but a
    // failure *around* the check (expired session/CSRF token, throttling,
    // a server error page) comes back as HTML — and calling res.json() on
    // HTML rejects, which used to collapse every one of those distinct
    // causes into a bare "Error generating report." with no recourse.
    // Read the status first so the modal can say what actually happened.
    // ==========================================
    function httpFailureMessage(res) {
        if (res.redirected || (res.url && res.url.indexOf("/login") !== -1)) {
            return "Your session expired. Reload the page, sign in again, then retry.";
        }
        if (res.status === 419) {
            return "Your session expired. Reload the page, sign in again, then retry.";
        }
        if (res.status === 401 || res.status === 403) {
            return "Your account is not authorized for this action.";
        }
        if (res.status === 429) {
            return "Too many attempts. Wait a minute and try again.";
        }
        if (res.status >= 500) {
            return "The server hit an error (HTTP " + res.status + "). If it persists, contact support.";
        }
        return "Request failed (HTTP " + res.status + "). If it persists, contact support.";
    }

    function readJsonResult(res) {
        var contentType = res.headers.get("Content-Type") || "";
        if (contentType.indexOf("application/json") === -1) {
            throw new Error(httpFailureMessage(res));
        }
        return res.json().then(function (data) {
            return { status: res.status, ok: res.ok, data: data };
        });
    }

    function resultErrorMessage(out) {
        var data = out && out.data;
        if (data) {
            if (data.message) return data.message;
            if (data.errors && data.errors.password) return data.errors.password.join(" ");
        }
        return httpFailureMessage({ status: (out && out.status) || 0, url: "", redirected: false });
    }

    // ==========================================
    // Quick Report cards — password modal, then generate
    //
    // Generating extracts hospital data into a portable file, so the
    // operator re-enters their own login password first (server verifies
    // it with the current_password rule; failures are audited there).
    // ==========================================
    var genModal = document.getElementById("rpGeneratePasswordModal");
    var genForm = document.getElementById("rpGeneratePasswordForm");
    var genInput = document.getElementById("rpGeneratePasswordInput");
    var genText = document.getElementById("rpGeneratePasswordText");
    var genError = document.getElementById("rpGeneratePasswordError");
    var genCancel = document.getElementById("rpGeneratePasswordCancel");
    var pendingReport = null;

    function hideGenModal() {
        if (genModal) genModal.classList.remove("active");
        if (genError) { genError.style.display = "none"; genError.textContent = ""; }
        if (genInput) genInput.value = "";
        pendingReport = null;
    }

    if (genCancel) genCancel.addEventListener("click", hideGenModal);
    if (genModal) genModal.addEventListener("click", function (e) {
        if (e.target === genModal) hideGenModal();
    });

    var quickCards = document.querySelectorAll(".rp-quick-report-card");
    quickCards.forEach(function (card) {
        card.addEventListener("click", function () {
            var reportName = card.getAttribute("data-report-name");
            var category = card.getAttribute("data-category");
            if (!reportName || !genModal) return;

            pendingReport = {
                card: card,
                report_name: reportName,
                category: category || "General",
                format: "PDF"
            };
            if (genText) genText.textContent = 'Generate "' + reportName + '"? Enter your login password to confirm it is you.';
            hideGenErrorOnly();
            genModal.classList.add("active");
            if (genInput) genInput.focus();
        });
    });

    function hideGenErrorOnly() {
        if (genError) { genError.style.display = "none"; genError.textContent = ""; }
    }

    if (genForm) {
        genForm.addEventListener("submit", function (e) {
            e.preventDefault();
            if (!pendingReport) return;

            var card = pendingReport.card;
            var reportName = pendingReport.report_name;
            hideGenErrorOnly();
            card.classList.add("rp-generating");
            HIMS.toast("Generating " + reportName + "...", { type: "success" });

            fetch(routes.generate, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json"
                },
                body: JSON.stringify({
                    report_name: reportName,
                    category: pendingReport.category,
                    format: pendingReport.format,
                    password: genInput ? genInput.value : ""
                })
            })
            .then(readJsonResult)
            .then(function (out) {
                card.classList.remove("rp-generating");
                if (out.ok && out.data && out.data.success) {
                    hideGenModal();
                    HIMS.toast(reportName + " generated successfully.", { type: "success" });
                    setTimeout(function () { location.reload(); }, 1000);
                } else {
                    var message = resultErrorMessage(out);
                    if (genError) { genError.textContent = message; genError.style.display = "block"; }
                    if (genInput) { genInput.value = ""; genInput.focus(); }
                }
            })
            .catch(function (err) {
                card.classList.remove("rp-generating");
                var message = (err && err.message) ? err.message : "Error generating report.";
                if (genError) { genError.textContent = message; genError.style.display = "block"; }
            });
        });
    }

    // ==========================================
    // Row downloads — password modal, then POST + blob save
    // ==========================================
    var dlModal = document.getElementById("rpDownloadPasswordModal");
    var dlForm = document.getElementById("rpDownloadPasswordForm");
    var dlInput = document.getElementById("rpDownloadPasswordInput");
    var dlText = document.getElementById("rpDownloadPasswordText");
    var dlError = document.getElementById("rpDownloadPasswordError");
    var dlCancel = document.getElementById("rpDownloadPasswordCancel");
    var pendingDownload = null;

    function hideDlModal() {
        if (dlModal) dlModal.classList.remove("active");
        if (dlError) { dlError.style.display = "none"; dlError.textContent = ""; }
        if (dlInput) dlInput.value = "";
        pendingDownload = null;
    }

    if (dlCancel) dlCancel.addEventListener("click", hideDlModal);
    if (dlModal) dlModal.addEventListener("click", function (e) {
        if (e.target === dlModal) hideDlModal();
    });

    document.querySelectorAll("[data-download-url]").forEach(function (btn) {
        btn.addEventListener("click", function (e) {
            // Same protection as the schedule opener above: this click is
            // fully handled here and must not reach document-level fallbacks.
            if (e.stopPropagation) e.stopPropagation();
            var url = btn.getAttribute("data-download-url");
            var name = btn.getAttribute("data-report-name") || "report";
            if (!url || !dlModal) return;

            pendingDownload = { url: url, name: name };
            if (dlText) dlText.textContent = 'Download "' + name + '"? Enter your login password to confirm it is you.';
            if (dlError) { dlError.style.display = "none"; dlError.textContent = ""; }
            dlModal.classList.add("active");
            if (dlInput) dlInput.focus();
        });
    });

    if (dlForm) {
        dlForm.addEventListener("submit", function (e) {
            e.preventDefault();
            if (!pendingDownload) return;

            fetch(pendingDownload.url, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json"
                },
                body: JSON.stringify({ password: dlInput ? dlInput.value : "" })
            })
            .then(function (res) {
                var contentType = res.headers.get("Content-Type") || "";
                if (contentType.indexOf("application/json") !== -1) {
                    // A JSON body on a download means the gate refused
                    // (wrong password): surface its message in the modal.
                    return res.json().then(function (data) {
                        throw new Error(resultErrorMessage({ status: res.status, data: data }));
                    });
                }
                if (!res.ok) {
                    throw new Error(httpFailureMessage(res));
                }
                var filename = pendingDownload.name;
                var disposition = res.headers.get("Content-Disposition") || "";
                var match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
                if (match && match[1]) filename = match[1].replace(/['"]/g, "");
                return res.blob().then(function (blob) {
                    return { blob: blob, filename: filename };
                });
            })
            .then(function (out) {
                var objectUrl = window.URL.createObjectURL(out.blob);
                var anchor = document.createElement("a");
                anchor.href = objectUrl;
                anchor.download = out.filename;
                document.body.appendChild(anchor);
                anchor.click();
                anchor.remove();
                setTimeout(function () { window.URL.revokeObjectURL(objectUrl); }, 4000);
                hideDlModal();
                HIMS.toast("Report downloaded.", { type: "success" });
            })
            .catch(function (err) {
                if (dlError) { dlError.textContent = err.message || "Download failed."; dlError.style.display = "block"; }
                if (dlInput) { dlInput.value = ""; dlInput.focus(); }
            });
        });
    }

    // ==========================================
    // Category sidebar filter
    // ==========================================
    var categoryItems = document.querySelectorAll(".rp-category-list li");
    categoryItems.forEach(function (item) {
        item.addEventListener("click", function () {
            categoryItems.forEach(function (c) { c.classList.remove("active"); });
            item.classList.add("active");
            var filter = item.getAttribute("data-filter") || "";
            // Keep the dropdown in step with the sidebar, then filter on all
            // three controls at once.
            if (catSelect) catSelect.value = filter;
            applyFilters();
        });
    });

    // ==========================================
    // Search box filter (server-side: the table is paginated 10 per page,
    // so a DOM-only search could never look past the visible rows)
    // ==========================================
    var searchBox = document.getElementById("rpSearchBox");
    var searchTimer = null;
    if (searchBox) {
        // The server renders the box prefilled when ?search= is present;
        // only navigate when the text actually changed.
        var initialSearch = searchBox.value || "";
        searchBox.addEventListener("input", function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                var term = searchBox.value || "";
                if (term === initialSearch) return;
                var params = new URLSearchParams(window.location.search);
                if (term) params.set("search", term);
                else params.delete("search");
                params.delete("reports_page");
                window.location.search = params.toString();
            }, 500);
        });
    }

    // ==========================================
    // Filter selects
    // ==========================================
    // Both selects drive the same row filter. They were previously reset by
    // "Clear Filters" but never read, so choosing a category or a format looked
    // like it worked and did nothing.
    var catSelect = document.getElementById("rpFilterCategory");
    var typeSelect = document.getElementById("rpFilterType");

    function activeFilters() {
        return {
            category: catSelect ? (catSelect.value || "") : "",
            format: typeSelect ? (typeSelect.value || "") : "",
            search: searchBox ? (searchBox.value || "") : ""
        };
    }

    function applyFilters() {
        var f = activeFilters();
        filterReportRows(f.category, f.search, f.format);
    }

    if (catSelect) catSelect.addEventListener("change", applyFilters);
    if (typeSelect) typeSelect.addEventListener("change", applyFilters);

    function filterReportRows(category, search, format) {
        var rows = document.querySelectorAll("#rpReportsBody tr[data-category]");
        var term = (search || "").toLowerCase();
        var fmt = (format || "").toUpperCase();
        var shown = 0;
        rows.forEach(function (row) {
            var rowCat = row.getAttribute("data-category") || "";
            var rowName = row.getAttribute("data-name") || "";
            var rowFmt = row.getAttribute("data-format") || "";
            var matchCat = !category || rowCat === category;
            var matchSearch = !term || rowName.indexOf(term) !== -1;
            var matchFmt = !fmt || rowFmt === fmt;
            var visible = matchCat && matchSearch && matchFmt;
            row.style.display = visible ? "" : "none";
            if (visible) shown++;
        });
        var empty = document.getElementById("rpNoMatches");
        if (empty) empty.style.display = shown === 0 ? "" : "none";
    }

    // ==========================================
    // Clear filters
    // ==========================================
    var clearBtn = document.getElementById("rpClearFilters");
    if (clearBtn) {
        clearBtn.addEventListener("click", function () {
            var catSelect = document.getElementById("rpFilterCategory");
            var typeSelect = document.getElementById("rpFilterType");
            if (catSelect) catSelect.selectedIndex = 0;
            if (typeSelect) typeSelect.selectedIndex = 0;
            if (searchBox) searchBox.value = "";
            var params = new URLSearchParams(window.location.search);
            if (params.has("search")) {
                // The search lives on the server (paginated table): dropping
                // it needs a reload, which also resets both page cursors.
                params.delete("search");
                params.delete("reports_page");
                params.delete("schedules_page");
                window.location.search = params.toString();
                return;
            }
            categoryItems.forEach(function (c) { c.classList.remove("active"); });
            var allItem = document.querySelector(".rp-category-list li[data-filter='']");
            if (allItem) allItem.classList.add("active");
            applyFilters();
            HIMS.toast("Filters cleared.", { type: "success" });
        });
    }

    // ==========================================
    // Schedule Report modal
    // ==========================================
    var scheduleModal = document.getElementById("rpScheduleModal");
    var addScheduleBtn = document.getElementById("rpAddScheduleBtn");
    var scheduleCancel = document.getElementById("rpScheduleCancel");
    var scheduleForm = document.getElementById("rpScheduleForm");

    if (addScheduleBtn && scheduleModal) {
        addScheduleBtn.addEventListener("click", function (e) {
            // Stop here: document-level delegated handlers (the global
            // click safety-net in app.js, print helpers) must not see this
            // click at all, or a label-based fallback can navigate away and
            // destroy the dialog that was just opened.
            if (e.stopPropagation) e.stopPropagation();
            scheduleModal.classList.add("active");
        });
    }
    if (scheduleCancel && scheduleModal) {
        scheduleCancel.addEventListener("click", function () {
            scheduleModal.classList.remove("active");
        });
    }
    if (scheduleModal) {
        scheduleModal.addEventListener("click", function (e) {
            if (e.target === scheduleModal) scheduleModal.classList.remove("active");
        });
    }

    if (scheduleForm) {
        scheduleForm.addEventListener("submit", function (e) {
            e.preventDefault();
            var formData = new FormData(scheduleForm);

            fetch(routes.scheduleStore, {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json"
                },
                body: formData
            })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.success) {
                    HIMS.toast("Report scheduled successfully.", { type: "success" });
                    scheduleModal.classList.remove("active");
                    scheduleForm.reset();
                    setTimeout(function () { location.reload(); }, 1000);
                } else {
                    HIMS.toast("Failed to schedule report.", { type: "danger" });
                }
            })
            .catch(function () {
                HIMS.toast("Error scheduling report.", { type: "danger" });
            });
        });
    }

    // ==========================================
    // Schedule toggle (pause/resume)
    // ==========================================
    document.addEventListener("click", function (e) {
        var toggleBtn = e.target.closest(".rp-schedule-toggle");
        if (!toggleBtn) return;
        var id = toggleBtn.getAttribute("data-id");
        if (!id) return;

        fetch(urls.scheduleBase + "/" + id + "/toggle", {
            method: "PATCH",
            headers: {
                "X-CSRF-TOKEN": csrfToken,
                "Accept": "application/json"
            }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data.success) {
                HIMS.toast(data.message, { type: "success" });
                setTimeout(function () { location.reload(); }, 800);
            }
        })
        .catch(function () {
            HIMS.toast("Error updating schedule.", { type: "danger" });
        });
    });

    // ==========================================
    // Schedule archive (soft delete — restorable from Analytics > Archive)
    // ==========================================
    document.addEventListener("click", function (e) {
        var deleteBtn = e.target.closest(".rp-schedule-delete");
        if (!deleteBtn) return;
        var id = deleteBtn.getAttribute("data-id");
        if (!id) return;
        if (!confirm("Archive this scheduled report? It can be restored from Analytics > Archive.")) return;

        fetch(urls.scheduleBase + "/" + id + "/archive", {
            method: "POST",
            headers: {
                "X-CSRF-TOKEN": csrfToken,
                "Accept": "application/json"
            }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data.success) {
                HIMS.toast("Schedule archived.", { type: "success" });
                var row = deleteBtn.closest("tr");
                if (row) row.remove();
            }
        })
        .catch(function () {
            HIMS.toast("Error archiving schedule.", { type: "danger" });
        });
    });

});
