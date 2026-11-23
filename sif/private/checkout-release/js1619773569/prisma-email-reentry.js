/* El correu principal admet enganxar; la reentrada no. No es desa cap dada. */
(function () {
    'use strict';
    var selector = 'input[name="email_conf"], input[name="billing_email_confirmation"]';
    var pasteMessage = 'Per confirmar el correu, escriu-lo de nou. No es pot enganxar.';
    var mismatchMessage = 'Els dos correus electrònics han de coincidir. Escriu el de confirmació de nou.';
    function confirmation(target) {
        return target && typeof target.matches === 'function' && target.matches(selector);
    }
    function block(event) {
        if (!confirmation(event.target)) return;
        event.preventDefault();
        event.target.setCustomValidity(pasteMessage);
        if (typeof event.target.reportValidity === 'function') event.target.reportValidity();
    }
    // Captura delegada: les inscripcions es munten també des d'AJAX.
    document.addEventListener('paste', block, true);
    document.addEventListener('drop', block, true);
    document.addEventListener('beforeinput', function (event) {
        if (event.inputType === 'insertFromPaste' || event.inputType === 'insertFromDrop') block(event);
    }, true);
    document.addEventListener('focusin', function (event) {
        if (!confirmation(event.target)) return;
        event.target.setAttribute('autocomplete', 'off');
        event.target.setAttribute('title', 'Escriu el correu de nou, sense copiar-lo ni enganxar-lo.');
    }, true);
    document.addEventListener('input', function (event) {
        if (confirmation(event.target)) event.target.setCustomValidity('');
    }, true);
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.elements || typeof form.elements.namedItem !== 'function') return;
        var email = form.elements.namedItem('billing_email');
        var repeated = form.elements.namedItem('billing_email_confirmation');
        if (!email || !repeated || typeof email.value !== 'string' || typeof repeated.value !== 'string') return;
        repeated.setCustomValidity('');
        if (!repeated.value.trim() || email.value.trim() !== repeated.value.trim()) {
            event.preventDefault();
            repeated.setCustomValidity(mismatchMessage);
            if (typeof repeated.reportValidity === 'function') repeated.reportValidity();
            if (typeof repeated.focus === 'function') repeated.focus();
        }
    }, true);
})();
