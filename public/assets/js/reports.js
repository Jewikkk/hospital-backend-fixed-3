// ==========================================
// HIMS — Healthcare Analytics / Reports
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    // Report category selection
    const categories = document.querySelectorAll(".rp-category-list li");
    categories.forEach(function (item) {
        item.addEventListener("click", function () {
            categories.forEach(function (c) { c.classList.remove("active"); });
            item.classList.add("active");
        });
    });

    // Generated reports row highlight
    const rows = document.querySelectorAll(".rp-table tbody tr");
    rows.forEach(function (row) {
        row.addEventListener("click", function (e) {
            if (e.target.closest("button")) return;
            rows.forEach(function (r) { r.classList.remove("selected"); });
            row.classList.add("selected");
        });
    });

});
