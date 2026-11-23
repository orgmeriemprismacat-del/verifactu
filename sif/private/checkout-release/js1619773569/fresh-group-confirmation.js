(function () {
    'use strict';
    // Runs only in the newly authorized GRUP confirmation continuation.
    // This script grants no access and never constructs a payment token.
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('frm');
        const action = document.getElementById('form_enviar_dades');
        const proof = form && form.querySelector('input[name="fresh_authorization"]');
        if (!form || !action || !proof || !/^[a-f0-9]{64}$/.test(proof.value)) return;

        const submit = function (event) {
            event.preventDefault();
            if (action.dataset.submitting === '1') return;
            const amount = form.querySelector('input[name="importPagare"]');
            if (amount && (typeof amount.value !== 'string'
                || !/^\d{1,7}(?:[.,]\d{1,2})?$/.test(amount.value.trim())
                || Number(amount.value.trim().replace(',', '.')) <= 0)) {
                amount.setCustomValidity('Revisa la quantitat que vols pagar.');
                amount.reportValidity();
                return;
            }
            if (amount) amount.setCustomValidity('');
            action.dataset.submitting = '1';
            form.requestSubmit ? form.requestSubmit() : form.submit();
        };
        action.addEventListener('click', submit);
        action.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') submit(event);
        });
    });
})();
