// UC-088: explicit fiscal source on every fresh PACK/GRUP checkout.
// Only fills editable fields from signed SIF server proposals. The server
// rechecks the source choice, fiscal data, selection, scope and CSRF.
(function (root) {
    'use strict';
    var doc = root.document;
    if (!doc) return;
    var form = doc.getElementById('recipient-billing-entry-form');
    if (!form) return;
    var choices = Array.prototype.slice.call(
        form.querySelectorAll('input[name="billing_source_choice"]')
    );
    if (!choices.length) return;
    var fieldNames = [
        'name', 'nif', 'address', 'cp', 'city', 'province',
        'country', 'email', 'id_type', 'id_country'
    ];
    function control(field) {
        return form.elements.namedItem('billing_' + field);
    }
    function snapshot() {
        var values = {};
        fieldNames.forEach(function (field) {
            var input = control(field);
            if (input && typeof input.value === 'string') values[field] = input.value;
        });
        return values;
    }
    function fill(values) {
        fieldNames.forEach(function (field) {
            var input = control(field);
            if (!input || typeof input.value !== 'string') return;
            input.value = typeof values[field] === 'string' ? values[field] : '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }
    var custom = null;
    var previous = choices.find(function (choice) { return choice.checked; });
    choices.forEach(function (choice) {
        choice.addEventListener('change', function () {
            if (!choice.checked) return;
            if (previous && previous.value === 'other') custom = snapshot();
            if (choice.value === 'other') {
                // A fresh alternative starts blank; going back restores edits.
                fill(custom || { country: 'ES', id_type: 'NIF' });
            } else {
                var proposal = {};
                try {
                    proposal = JSON.parse(choice.getAttribute('data-billing-proposal') || '{}');
                } catch (_) {
                    // An unreadable proposal must not be treated as fiscal consent.
                    proposal = {};
                }
                fill(proposal);
            }
            previous = choice;
        });
    });
})(window);
