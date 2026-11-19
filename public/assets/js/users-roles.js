// ==========================================
// HIMS — Administration / Users & Roles
// ==========================================

function buildUrSparkline(canvasId, data, color) {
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

const urData = window.urChartData || {};
buildUrSparkline("sparkTotalUsers", urData.totalUsers || [0,0,0,0,0,0,0], "#7C5CFC");
buildUrSparkline("sparkActiveUsers", urData.activeUsers || [0,0,0,0,0,0,0], "#0AA66A");
buildUrSparkline("sparkAdmins", urData.admins || [0,0,0,0,0,0,0], "#2563EB");
buildUrSparkline("sparkClinicalStaff", urData.clinical || [0,0,0,0,0,0,0], "#8B5CF6");
buildUrSparkline("sparkLocked", urData.locked || [0,0,0,0,0,0,0], "#E0538A");
buildUrSparkline("sparkPendingInv", urData.pending || [0,0,0,0,0,0,0], "#D97706");

const urRoleData = window.urRoleData || {};
const roleDonutCtx = document.getElementById("roleDistributionDonut");
if (roleDonutCtx) {
    new Chart(roleDonutCtx, {
        type: "doughnut",
        data: {
            datasets: [{
                data: urRoleData.percentages || [0,0,0,0,0,0,0,0,0,0],
                backgroundColor: ["#7C5CFC", "#2563EB", "#0AA66A", "#D97706", "#0FA98A", "#E0538A", "#0AA6C9", "#94A3B8", "#B45309", "#475569"],
                borderWidth: 0,
                hoverOffset: 4
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, cutout: "68%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
    });
}

// ---- AJAX filtering & pagination ----

document.addEventListener("DOMContentLoaded", function () {

    var tableWrap = document.getElementById("urTableWrap");
    var paginationFooter = document.getElementById("urPaginationFooter");
    var filterForm = document.getElementById("urFilterForm");
    var resetBtn = document.getElementById("urResetFilters");
    var searchInput = filterForm ? filterForm.querySelector('input[name="search"]') : null;
    var perPageSelect = document.getElementById("ur-per-page");
    var ajaxUrl = filterForm ? filterForm.dataset.ajaxUrl : null;

    var searchTimer = null;
    var loadCounter = 0;

    function buildParams(page) {
        var params = new URLSearchParams();
        if (filterForm) {
            var fd = new FormData(filterForm);
            fd.forEach(function (value, key) {
                var v = String(value).trim();
                if (v !== "") params.append(key, v);
            });
        }
        if (perPageSelect) params.set("per_page", perPageSelect.value);
        if (page && page > 1) params.set("page", String(page));
        return params;
    }

    function pushState(params) {
        try {
            history.replaceState(null, "", window.location.pathname + "?" + params.toString());
        } catch (e) {}
    }

    function loadUsers(page) {
        if (!ajaxUrl) return;
        var params = buildParams(page);
        pushState(params);
        var url = ajaxUrl + (params.toString() ? "?" + params.toString() : "");
        var requestId = ++loadCounter;

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" }
        })
        .then(function (res) {
            if (!res.ok) throw new Error("HTTP " + res.status);
            return res.json();
        })
        .then(function (data) {
            if (requestId !== loadCounter) return;
            if (tableWrap) tableWrap.innerHTML = data.html;
            if (paginationFooter) paginationFooter.innerHTML = data.pagination;
        })
        .catch(function (err) {
            console.error("[UsersRoles] fetch failed:", err);
            if (window.HIMS && window.HIMS.toast) window.HIMS.toast("Could not load users — please try again.", { type: "danger" });
        });
    }

    // Filter form submit (Search button / Enter)
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            loadUsers(1);
        });
        // Auto-apply Role / Department / Status changes without needing Search
        filterForm.querySelectorAll("select[name]").forEach(function (sel) {
            sel.addEventListener("change", function () { loadUsers(1); });
        });
    }

    // Debounced live search on the keyword field
    if (searchInput) {
        searchInput.addEventListener("input", function () {
            if (searchTimer) clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { loadUsers(1); }, 350);
        });
    }

    // Reset — clear controls explicitly because the rendered `value`/`selected`
    // attributes may reflect an inbound ?query string.
    if (resetBtn) {
        resetBtn.addEventListener("click", function (e) {
            e.preventDefault();
            if (searchInput) searchInput.value = "";
            if (filterForm) {
                filterForm.querySelectorAll("select[name]").forEach(function (sel) { sel.value = ""; });
            }
            loadUsers(1);
        });
    }

    // Per-page change
    if (perPageSelect) {
        perPageSelect.addEventListener("change", function () { loadUsers(1); });
    }

    // Pagination (delegated)
    document.addEventListener("click", function (e) {
        var btn = e.target.closest(".page-btn");
        if (!btn || btn.disabled) return;
        var page = parseInt(btn.getAttribute("data-page"), 10);
        if (!page || page < 1) return;
        e.preventDefault();
        loadUsers(page);
    });

    // Row selection
    document.addEventListener("click", function (e) {
        if (e.target.closest("button") || e.target.closest("input") || e.target.closest("form")) return;
        var row = e.target.closest(".ur-table tbody tr");
        if (!row) return;
        document.querySelectorAll(".ur-table tbody tr.selected").forEach(function (r) { r.classList.remove("selected"); });
        row.classList.add("selected");
    });

    // ---- Quick live validation for Add User modal ----
    var addForm = document.getElementById("addUserForm");
    if (addForm) {
        var checkUrl = addForm.getAttribute("data-check-url") || "/admin/users/check-availability";
        var nameInput = document.getElementById("ur-add-name");
        var emailInput = document.getElementById("ur-add-email");
        var empInput = document.getElementById("ur-add-emp-id");
        var deptInput = document.getElementById("ur-add-department");
        var roleSelect = document.getElementById("ur-add-role");
        var passInput = document.getElementById("ur-add-password");
        var passConfirmInput = document.getElementById("ur-add-password-confirm");
        var createBtn = document.getElementById("ur-create-btn");
        var checklist = document.getElementById("ur-password-checklist");

        function setFeedback(field, message, type) {
            var el = document.getElementById("ur-feedback-" + field.replace("_","-"));
            if (!el) return;
            el.textContent = message || "";
            el.className = "ur-validation-feedback" + (type ? " " + type : "");
            // aria
            if (message) el.setAttribute("role", "status");
            else el.removeAttribute("role");
        }

        function setInputState(input, state) {
            if (!input) return;
            input.classList.remove("is-valid","is-invalid","is-checking");
            if (state === "valid") input.classList.add("is-valid");
            else if (state === "invalid") input.classList.add("is-invalid");
            else if (state === "checking") input.classList.add("is-checking");
        }

        // Debounced availability check
        var debounceTimers = {};
        function debouncedCheck(field, value, callback) {
            if (debounceTimers[field]) clearTimeout(debounceTimers[field]);
            if (!value || String(value).trim() === "") {
                setFeedback(field, "", "");
                setInputState(field === "email" ? emailInput : empInput, "");
                if (callback) callback(false);
                return;
            }
            setFeedback(field, "Checking availability…", "checking");
            setInputState(field === "email" ? emailInput : empInput, "checking");
            debounceTimers[field] = setTimeout(function(){
                var url = checkUrl + "?field=" + encodeURIComponent(field) + "&value=" + encodeURIComponent(value.trim());
                fetch(url, { headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" } })
                .then(function(res){ return res.json().then(function(j){ return { ok: res.ok, body: j }; }); })
                .then(function(r){
                    var j = r.body;
                    if (j.available) {
                        setFeedback(field, j.message || (field + " is available."), "success");
                        setInputState(field === "email" ? emailInput : empInput, "valid");
                        if (callback) callback(true);
                    } else {
                        setFeedback(field, j.message || (field + " already taken."), "danger");
                        setInputState(field === "email" ? emailInput : empInput, "invalid");
                        if (callback) callback(false);
                    }
                    updateCreateState();
                })
                .catch(function(){
                    setFeedback(field, "Could not verify — try again.", "warning");
                    setInputState(field === "email" ? emailInput : empInput, "");
                    if (callback) callback(false);
                    updateCreateState();
                });
            }, 380);
        }

        function validateName() {
            if (!nameInput) return true;
            var v = nameInput.value.trim();
            if (!v) { setFeedback("name", "Full name is required.", "danger"); setInputState(nameInput,"invalid"); return false; }
            if (v.length < 2) { setFeedback("name", "Name too short.", "danger"); setInputState(nameInput,"invalid"); return false; }
            setFeedback("name", "Looks good.", "success"); setInputState(nameInput,"valid"); return true;
        }
        function validateDepartment() {
            if (!deptInput) return true;
            var v = deptInput.value.trim();
            if (!v) { setFeedback("department", "Department is required.", "danger"); setInputState(deptInput,"invalid"); return false; }
            setFeedback("department", "Looks good.", "success"); setInputState(deptInput,"valid"); return true;
        }
        function validateRole() {
            if (!roleSelect) return true;
            var v = roleSelect.value;
            if (!v) { setFeedback("role", "Please select a role.", "danger"); roleSelect.classList.add("is-invalid"); roleSelect.classList.remove("is-valid"); return false; }
            setFeedback("role", "Role selected.", "success"); roleSelect.classList.remove("is-invalid"); roleSelect.classList.add("is-valid"); return true;
        }

        function updatePasswordChecklist() {
            if (!passInput || !checklist) return { allValid: false };
            var val = passInput.value || "";
            var checks = {
                length: val.length >= 8,
                upper: /[A-Z]/.test(val),
                lower: /[a-z]/.test(val),
                number: /[0-9]/.test(val),
                symbol: /[^A-Za-z0-9]/.test(val)
            };
            checklist.querySelectorAll("li[data-rule]").forEach(function(li){
                var rule = li.getAttribute("data-rule");
                var ok = !!checks[rule];
                li.classList.toggle("valid", ok);
                li.classList.toggle("invalid", !ok && val.length>0);
                var icon = li.querySelector("i");
                if (icon) {
                    icon.className = ok ? "fa-solid fa-circle-check" : (val.length>0 ? "fa-solid fa-circle-xmark" : "fa-regular fa-circle");
                    icon.style.color = ok ? "var(--primary)" : (val.length>0 ? "var(--danger-red)" : "var(--text-light)");
                }
            });
            var allValid = checks.length && checks.upper && checks.lower && checks.number && checks.symbol;
            if (!val) {
                setFeedback("password", "Password is required.", "danger"); setInputState(passInput,"invalid");
            } else if (!allValid) {
                var missing = [];
                if (!checks.length) missing.push("8 characters");
                if (!checks.upper) missing.push("uppercase");
                if (!checks.lower) missing.push("lowercase");
                if (!checks.number) missing.push("number");
                if (!checks.symbol) missing.push("special character");
                setFeedback("password", "Missing: " + missing.join(", ") + ".", "danger"); setInputState(passInput,"invalid");
            } else {
                setFeedback("password", "Strong password.", "success"); setInputState(passInput,"valid");
            }
            return { allValid: allValid, checks: checks };
        }

        function validateConfirm() {
            if (!passInput || !passConfirmInput) return true;
            var p = passInput.value || "";
            var c = passConfirmInput.value || "";
            if (!c) { setFeedback("password-confirm", "", ""); setInputState(passConfirmInput,""); return false; }
            if (p !== c) { setFeedback("password-confirm", "Passwords do not match.", "danger"); setInputState(passConfirmInput,"invalid"); return false; }
            if (p && c && p===c) {
                var pwOk = updatePasswordChecklist().allValid;
                if (!pwOk) { setFeedback("password-confirm", "Fix password requirements first.", "danger"); setInputState(passConfirmInput,"invalid"); return false; }
                setFeedback("password-confirm", "Passwords match.", "success"); setInputState(passConfirmInput,"valid"); return true;
            }
            return false;
        }

        function updateCreateState() {
            var nameOk = nameInput ? nameInput.value.trim().length>=2 : true;
            var emailOk = emailInput && emailInput.classList.contains("is-valid");
            var empOk = empInput && empInput.classList.contains("is-valid");
            var deptOk = deptInput ? deptInput.value.trim() !== "" : true;
            var roleOk = roleSelect ? !!roleSelect.value : true;
            var pwCheck = updatePasswordChecklist();
            var pwOk = pwCheck.allValid;
            var confirmOk = passConfirmInput ? (passInput.value && passConfirmInput.value && passInput.value===passConfirmInput.value && pwOk) : true;
            // also consider email/emp still checking -> disable
            var checking = (emailInput && emailInput.classList.contains("is-checking")) || (empInput && empInput.classList.contains("is-checking"));
            var allOk = nameOk && emailOk && empOk && deptOk && roleOk && pwOk && confirmOk && !checking;
            if (createBtn) {
                createBtn.disabled = !allOk;
                createBtn.title = allOk ? "Create account" : "Fix validation errors before creating";
                createBtn.style.opacity = allOk ? "" : "0.6";
                createBtn.style.cursor = allOk ? "" : "not-allowed";
            }
            return allOk;
        }

        // Listeners
        if (nameInput) {
            nameInput.addEventListener("input", function(){ validateName(); updateCreateState(); });
            nameInput.addEventListener("blur", function(){ validateName(); updateCreateState(); });
        }
        if (deptInput) {
            deptInput.addEventListener("change", function(){ validateDepartment(); updateCreateState(); });
            deptInput.addEventListener("input", function(){ validateDepartment(); updateCreateState(); });
            deptInput.addEventListener("blur", function(){ validateDepartment(); updateCreateState(); });
        }
        if (roleSelect) {
            roleSelect.addEventListener("change", function(){ validateRole(); updateCreateState(); });
        }
        if (emailInput) {
            emailInput.addEventListener("input", function(){
                var v = emailInput.value.trim();
                // quick format check before server
                if (!v) { setFeedback("email","",""); setInputState(emailInput,""); updateCreateState(); return; }
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) {
                    setFeedback("email","Invalid email format.", "danger"); setInputState(emailInput,"invalid"); updateCreateState(); return;
                }
                debouncedCheck("email", v, function(){});
            });
            emailInput.addEventListener("blur", function(){
                var v = emailInput.value.trim();
                if (!v) return;
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) return;
                debouncedCheck("email", v, function(){});
            });
        }
        if (empInput) {
            empInput.addEventListener("input", function(){
                var v = empInput.value.trim();
                if (!v) { setFeedback("emp-id","",""); setInputState(empInput,""); updateCreateState(); return; }
                if (v.length < 3) { setFeedback("emp-id","Employee ID too short.", "danger"); setInputState(empInput,"invalid"); updateCreateState(); return; }
                debouncedCheck("emp_id", v, function(){});
            });
            empInput.addEventListener("blur", function(){
                var v = empInput.value.trim();
                if (v && v.length>=3) debouncedCheck("emp_id", v, function(){});
            });
        }
        if (passInput) {
            passInput.addEventListener("input", function(){ updatePasswordChecklist(); validateConfirm(); updateCreateState(); });
        }
        if (passConfirmInput) {
            passConfirmInput.addEventListener("input", function(){ validateConfirm(); updateCreateState(); });
        }

        // Initial state and when modal opens
        var modalEl = document.getElementById("addUserModal");
        if (modalEl) {
            modalEl.addEventListener("shown.bs.modal", function(){
                updatePasswordChecklist();
                updateCreateState();
                if (nameInput) nameInput.focus();
            });
            modalEl.addEventListener("hidden.bs.modal", function(){
                // reset visual states on close
                [nameInput, emailInput, empInput, deptInput, passInput, passConfirmInput].forEach(function(inp){ if(inp){ inp.classList.remove("is-valid","is-invalid","is-checking"); }});
                if (roleSelect) roleSelect.classList.remove("is-valid","is-invalid");
                ["name","email","emp-id","department","role","password","password-confirm"].forEach(function(f){ setFeedback(f,"",""); });
                if (checklist) checklist.querySelectorAll("li").forEach(function(li){
                    li.classList.remove("valid","invalid");
                    var ic = li.querySelector("i"); if(ic){ ic.className="fa-regular fa-circle"; ic.style.color=""; }
                });
                updateCreateState();
            });
        }

        // Form submit guard — prevent submit if not all valid, show first error
        addForm.addEventListener("submit", function(e){
            var okName = validateName();
            var okDept = validateDepartment();
            var okRole = validateRole();
            var pwCheck = updatePasswordChecklist();
            var okConfirm = validateConfirm();
            var emailValid = emailInput && emailInput.classList.contains("is-valid");
            var empValid = empInput && empInput.classList.contains("is-valid");
            if (!emailValid) { setFeedback("email", emailInput && emailInput.value.trim() ? "Email must be available." : "Email is required.", "danger"); setInputState(emailInput,"invalid"); }
            if (!empValid) { setFeedback("emp-id", empInput && empInput.value.trim() ? "Employee ID must be available." : "Employee ID is required.", "danger"); setInputState(empInput,"invalid"); }
            var allOk = okName && okDept && okRole && pwCheck.allValid && okConfirm && emailValid && empValid;
            if (!allOk) {
                e.preventDefault();
                e.stopPropagation();
                if (window.HIMS && window.HIMS.toast) window.HIMS.toast("Please fix validation errors before creating account.", { type: "warning" });
                updateCreateState();
                // focus first invalid
                var firstInvalid = addForm.querySelector(".is-invalid");
                if (firstInvalid) firstInvalid.focus();
                return false;
            }
            // allow normal submit
            if (createBtn) { createBtn.disabled = true; createBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Creating…'; }
        });

        // Initial run for old values (when validation failed and modal reopened)
        setTimeout(function(){ 
            if (nameInput && nameInput.value) validateName();
            if (deptInput && deptInput.value) validateDepartment();
            if (roleSelect && roleSelect.value) validateRole();
            if (emailInput && emailInput.value) debouncedCheck("email", emailInput.value.trim(), function(){});
            if (empInput && empInput.value) debouncedCheck("emp_id", empInput.value.trim(), function(){});
            updatePasswordChecklist(); validateConfirm(); updateCreateState();
        }, 200);
    }
});
