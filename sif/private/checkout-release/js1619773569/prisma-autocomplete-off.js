/* Indicació d'autocompletat per a formularis d'inscripció i facturació.
 * Els navegadors poden ignorar autocomplete=off; no esborrem dades emplenades.
 */
(function () {
    'use strict';
    var selector = 'form, input, select, textarea';

    function disableAutocomplete(element) {
        if (!element || !element.tagName) return;
        var tag = element.tagName.toLowerCase();
        if (tag !== 'form' && tag !== 'input' && tag !== 'select' && tag !== 'textarea') return;
        if (tag === 'input') {
            var type = (element.getAttribute('type') || 'text').toLowerCase();
            if (/^(hidden|submit|reset|button|image)$/.test(type)) return;
        }
        if (element.getAttribute('autocomplete') !== 'off') element.setAttribute('autocomplete', 'off');
    }

    function applyTo(root) {
        if (!root) return;
        if (root.nodeType === 1) disableAutocomplete(root);
        if (!root.querySelectorAll) return;
        var elements = root.querySelectorAll(selector);
        for (var i = 0; i < elements.length; i++) disableAutocomplete(elements[i]);
    }

    function start() {
        applyTo(document);
        if (typeof MutationObserver !== 'function' || !document.documentElement) return;
        var observer = new MutationObserver(function (changes) {
            for (var i = 0; i < changes.length; i++) {
                var nodes = changes[i].addedNodes;
                for (var j = 0; j < nodes.length; j++) {
                    if (nodes[j].nodeType === 1 || nodes[j].nodeType === 11) applyTo(nodes[j]);
                }
            }
        });
        observer.observe(document.documentElement, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
}());
