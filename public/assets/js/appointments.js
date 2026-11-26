// ==========================================
// HIMS — Electronic Medical Records / Appointments
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    var tableWrap = document.getElementById("aptTableWrap");
    var paginationFooter = document.getElementById("aptPaginationFooter");
    var filterForm = document.getElementById("aptFilterForm");
    var weekStrip = document.getElementById("aptWeekStrip");
    var statusFilter = document.getElementById("aptStatusFilter");
    var searchInput = document.getElementById("aptSearchInput");
    var ajaxUrl = filterForm ? filterForm.dataset.ajaxUrl : null;

    var searchTimer = null;
    var loadCounter = 0;

    function loadAppointments(page) {
        if (!ajaxUrl) return;
        var params = new URLSearchParams();
        if (searchInput && searchInput.value) params.set("search", searchInput.value);
        if (statusFilter && statusFilter.value) params.set("status", statusFilter.value);
        var activeDay = weekStrip ? weekStrip.querySelector(".apt-day-chip.active") : null;
        var selectedDate = activeDay ? activeDay.getAttribute("data-date") : "";
        if (selectedDate) params.set("date", selectedDate);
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
    if (searchInput) {
        searchInput.addEventListener("input", function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () { loadAppointments(1); }, 300);
        });
    }

    // Status filter: apply instantly on change
    if (statusFilter) {
        statusFilter.addEventListener("change", function () { loadAppointments(1); });
    }

    // Week strip day chips
    if (weekStrip) {
        weekStrip.querySelectorAll(".apt-day-chip").forEach(function (chip) {
            chip.addEventListener("click", function () {
                weekStrip.querySelectorAll(".apt-day-chip").forEach(function (c) { c.classList.remove("active"); });
                chip.classList.add("active");
                loadAppointments(1);
            });
        });
    }

    // Pagination (delegated)
    document.addEventListener("click", function (e) {
        var btn = e.target.closest(".page-btn");
        if (!btn || btn.disabled) return;
        var page = parseInt(btn.getAttribute("data-page"), 10);
        if (!page || page < 1) return;
        e.preventDefault();
        loadAppointments(page);
    });

    // "Book Appointment" header button scrolls to the form
    var gotoFormBtn = document.querySelector("[data-apt-goto-form]");
    if (gotoFormBtn) {
        gotoFormBtn.addEventListener("click", function () {
            var bookingCard = document.getElementById("aptBookingCard");
            if (bookingCard) bookingCard.scrollIntoView({ behavior: "smooth", block: "start" });
        });
    }
});
