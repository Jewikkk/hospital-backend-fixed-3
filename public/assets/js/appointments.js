// ==========================================
// HIMS — Electronic Medical Records / Appointments
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    const table = document.getElementById("appointmentTable");
    const weekStrip = document.getElementById("aptWeekStrip");
    const statusFilter = document.getElementById("aptStatusFilter");

    if (!table) return;

    function applyFilters() {

        const activeDay = weekStrip ? weekStrip.querySelector(".apt-day-chip.active") : null;
        const selectedDate = activeDay ? activeDay.getAttribute("data-date") : "";
        const selectedStatus = statusFilter ? statusFilter.value : "";

        let visible = 0;

        table.querySelectorAll("tbody tr").forEach(function (row) {

            if (row.classList.contains("apt-empty-row")) return;

            const rowDate = row.getAttribute("data-date") || "";
            const rowStatus = row.getAttribute("data-status") || "";

            const dayMatch = !selectedDate || rowDate === selectedDate;
            const statusMatch = !selectedStatus || rowStatus === selectedStatus;

            const show = dayMatch && statusMatch;

            row.classList.toggle("apt-hidden", !show);

            if (show) visible++;

        });

        // Keep a useful empty state when filters hide everything.
        let emptyRow = table.querySelector("tbody tr.apt-empty-row");

        if (visible === 0 && !emptyRow) {
            emptyRow = document.createElement("tr");
            emptyRow.className = "apt-empty-row";
            emptyRow.innerHTML = '<td colspan="5" class="text-center">No appointments match the current filters.</td>';
            table.querySelector("tbody").appendChild(emptyRow);
        }

        if (emptyRow) {
            emptyRow.style.display = visible === 0 ? "" : "none";
        }

    }

    // ---- Week strip day chips ----

    if (weekStrip) {
        weekStrip.querySelectorAll(".apt-day-chip").forEach(function (chip) {
            chip.addEventListener("click", function () {
                weekStrip.querySelectorAll(".apt-day-chip").forEach(function (c) {
                    c.classList.remove("active");
                });
                chip.classList.add("active");
                applyFilters();
            });
        });
    }

    // ---- Status filter ----

    if (statusFilter) {
        statusFilter.addEventListener("change", applyFilters);
    }

    // ---- "Book Appointment" header button scrolls to the form ----

    const gotoFormBtn = document.querySelector("[data-apt-goto-form]");

    if (gotoFormBtn) {
        gotoFormBtn.addEventListener("click", function () {
            const bookingCard = document.getElementById("aptBookingCard");
            if (bookingCard) {
                bookingCard.scrollIntoView({ behavior: "smooth", block: "start" });
            }
        });
    }

});