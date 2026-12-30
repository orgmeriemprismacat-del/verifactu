/* El correu principal admet enganxar; la reentrada no. No es desa cap dada. */
(function () {
    'use strict';
    var selector = 'input[name="email_conf"]';
    var pasteMessage = 'Per confirmar el correu, escriu-lo de nou. No es pot enganxar.';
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
})();
