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
buildUrSparkline("sparkTotalUsers", urData.totalUsers || [265, 272, 278, 284, 289, 293, 298], "#7C5CFC");
buildUrSparkline("sparkActiveUsers", urData.activeUsers || [242, 246, 250, 254, 258, 261, 264], "#0AA66A");
buildUrSparkline("sparkAdmins", urData.admins || [13, 13, 14, 14, 14, 15, 15], "#2563EB");
buildUrSparkline("sparkClinicalStaff", urData.clinical || [147, 150, 153, 156, 158, 160, 162], "#8B5CF6");
buildUrSparkline("sparkLocked", urData.locked || [10, 9, 9, 8, 9, 8, 8], "#E0538A");
buildUrSparkline("sparkPendingInv", urData.pending || [18, 19, 20, 21, 22, 23, 24], "#D97706");

const urRoleData = window.urRoleData || {};
const roleDonutCtx = document.getElementById("roleDistributionDonut");
if (roleDonutCtx) {
    new Chart(roleDonutCtx, {
        type: "doughnut",
        data: {
            datasets: [{
                data: urRoleData.percentages || [5.0, 7.4, 9.4, 11.7, 10.1, 8.7, 6.7, 22.8, 12.8, 5.4],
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
    var perPageSelect = document.getElementById("ur-per-page");
    var ajaxUrl = filterForm ? filterForm.dataset.ajaxUrl : null;

    var searchTimer = null;
    var loadCounter = 0;

    function loadUsers(page) {
        if (!ajaxUrl) return;
        var params = new URLSearchParams();
        var searchInput = document.querySelector('#urTableWrap').closest('.ur-table-card').querySelector('input[name="search"]');
        if (searchInput && searchInput.value) params.set("search", searchInput.value);
        if (page && page > 1) params.set("page", page);
        if (perPageSelect) params.set("per_page", perPageSelect.value);

        var url = ajaxUrl + (params.toString() ? "?" + params.toString() : "");
        var requestId = ++loadCounter;

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (requestId !== loadCounter) return;
            if (tableWrap) tableWrap.innerHTML = data.html;
            if (paginationFooter) paginationFooter.innerHTML = data.pagination;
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
});
