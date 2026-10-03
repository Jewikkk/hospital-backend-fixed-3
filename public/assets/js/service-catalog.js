/**
 * Price list page.
 *
 * The edit modal is pre-filled from a data-item attribute on the button rather
 * than a second fetch, so opening it never needs a round trip and can never
 * render against a stale row.
 */
(function () {
    'use strict';

    var form = document.getElementById('editCatalogItemForm');

    document.querySelectorAll('[data-bs-target="#editCatalogItemModal"]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            var item;
            try {
                item = JSON.parse(trigger.getAttribute('data-item') || '{}');
            } catch (e) {
                return;
            }
            if (!form) return;

            form.action = form.action.replace(/\/\d+$/, '/' + encodeURIComponent(item.id || ''));

            // Scoped to the edit form: the Add dialog renders the same fields
            // with their own ids on the same page.
            var code = form.querySelector('#scEditCode');
            var fields = {
                name: item.name,
                category: item.category,
                unit: item.unit,
                price: item.price,
                department: item.department,
                sort: item.sort
            };

            Object.keys(fields).forEach(function (name) {
                var input = form.querySelector('[name="' + name + '"]');
                if (!input) return;
                input.value = fields[name] === null || fields[name] === undefined ? '' : fields[name];
            });

            if (code) {
                code.title = item.code ? 'Code ' + item.code : '';
            }
        });
    });
})();