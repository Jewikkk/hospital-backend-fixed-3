// ==========================================
// HIMS — Insurance Claims / Claim Documents
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    var tableWrap = document.getElementById("cdocTableWrap");
    var paginationFooter = document.getElementById("cdocPaginationFooter");
    var filterForm = document.getElementById("cdocFilterForm");
    var ajaxUrl = filterForm ? filterForm.dataset.ajaxUrl : null;

    var searchTimer = null;
    var loadCounter = 0;

    function loadDocuments(page) {
        if (!ajaxUrl || !filterForm) return;
        var params = new URLSearchParams(new FormData(filterForm));
        if (page && page > 1) params.set("page", page);

        var url = ajaxUrl + (params.toString() ? "?" + params.toString() : "");
        var requestId = ++loadCounter;
        var skel = window.HIMSkeleton ? window.HIMSkeleton.table(tableWrap, 6, 6) : null;

        fetch(url, {
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (requestId !== loadCounter) return;
            if (tableWrap) tableWrap.innerHTML = data.html;
            if (paginationFooter) paginationFooter.innerHTML = data.pagination;
        })
        .catch(function () {})
        .finally(function () {
            if (skel) skel.stop();
        });
    }

    // Search input: live results as you type
    var searchInput = filterForm ? filterForm.querySelector('input[name="search"]') : null;
    if (searchInput) {
        searchInput.addEventListener("input", function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { loadDocuments(1); }, 300);
        });
    }

    // Filter selects: apply instantly on change
    if (filterForm) {
        filterForm.querySelectorAll('select').forEach(function (select) {
            select.addEventListener("change", function () { loadDocuments(1); });
        });
    }

    // Form submit (Search button)
    if (filterForm) {
        filterForm.addEventListener("submit", function (e) {
            e.preventDefault();
            loadDocuments(1);
        });
    }

    // Reset button
    var resetBtn = document.querySelector(".cdoc-reset-btn");
    if (resetBtn && filterForm) {
        resetBtn.addEventListener("click", function () {
            filterForm.reset();
            loadDocuments(1);
        });
    }

    // Pagination (delegated)
    document.addEventListener("click", function (e) {
        var btn = e.target.closest(".page-btn");
        if (!btn || btn.disabled) return;
        var page = parseInt(btn.getAttribute("data-page"), 10);
        if (!page || page < 1) return;
        e.preventDefault();
        loadDocuments(page);
    });

    // Claim documents chart
    var cdocData = window.claimDocsChartData || {};
    var storageDonutCtx = document.getElementById("storageDonut");
    if (storageDonutCtx && cdocData.storage) {
        new Chart(storageDonutCtx, {
            type: "doughnut",
            data: {
                labels: cdocData.storage.labels || [],
                datasets: [{
                    data: cdocData.storage.data || [],
                    backgroundColor: ["#2563EB", "#0AA66A", "#E0538A", "#94A3B8"],
                    borderWidth: 0,
                    hoverOffset: 4
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, cutout: "70%", plugins: { legend: { display: false }, tooltip: { enabled: true } } }
        });
    }
});
