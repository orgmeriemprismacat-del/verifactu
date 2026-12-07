/* /perfils-professionals: original interactions, using the shared WEB summary. */
(function () {
    'use strict';

    function feedback(trigger, message) {
        var card = trigger.closest('.curs-perfil-container');
        if (!card) return;
        var text = card.nextElementSibling;
        if (text && !text.classList.contains('prisma-summary-feedback')) text = null;
        if (!text) {
            text = document.createElement('p');
            text.className = 'prisma-summary-feedback';
            text.setAttribute('role', 'status');
            text.setAttribute('aria-live', 'polite');
            card.insertAdjacentElement('afterend', text);
        }
        text.textContent = message;
    }

    function openSummary(trigger) {
        var code = trigger.getAttribute('data-codi') || '';
        if (!/^[A-Za-z0-9_-]{1,32}$/.test(code)) return;
        if (!window.PrismaSummary || !window.PrismaSummary.enabled()) {
            feedback(trigger, 'El tastet no està disponible. Pots consultar la fitxa del curs.');
            return;
        }
        // The shared modal controller owns loading and failure messages.
        // Never add a second failure when it already resolved false.
        Promise.resolve(window.PrismaSummary.open(code, '0', 'profile', trigger))
            .catch(function () {
                feedback(trigger, 'El tastet no està disponible. Pots consultar la fitxa del curs.');
            });
    }

    function fallbackAccordion(heading) {
        if (window.jQuery && window.jQuery.fn && window.jQuery.fn.collapse) {
            return; // Bootstrap owns the exact original accordion.
        }
        var id = heading.getAttribute('aria-controls');
        if (!id || !/^[A-Za-z0-9_-]{1,100}$/.test(id)) return;
        var panel = document.getElementById(id);
        if (!panel || !heading.closest('#accord') || !heading.closest('#accord').contains(panel)) return;
        var open = !panel.classList.contains('show');
        panel.classList.toggle('show', open);
        heading.classList.toggle('collapsed', !open);
        heading.setAttribute('aria-expanded', open ? 'true' : 'false');
        panel.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    document.addEventListener('click', function (event) {
        if (!(event.target instanceof Element)) return;
        var target = event.target;
        var button = target.closest('.prisma-perfil-tastet-trigger');
        if (button && button.closest('#contingut_perfils')) {
            event.preventDefault();
            openSummary(button);
            return;
        }
        var cover = target.closest('.prisma-perfil-cover-link[data-codi]');
        if (cover && cover.closest('#contingut_perfils') &&
            window.matchMedia('(min-width: 768px)').matches) {
            if (window.PrismaSummary && window.PrismaSummary.enabled()) {
                event.preventDefault();
                openSummary(cover);
            }
            return; // Mobile cover stays a normal link to the course.
        }
        var heading = target.closest('#accord .panel-heading[data-toggle="collapse"]');
        if (heading) fallbackAccordion(heading);
    });

    document.addEventListener('keydown', function (event) {
        if (!(event.target instanceof Element)) return;
        var heading = event.target.closest('#accord .panel-heading[role="button"]');
        if (heading && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            heading.click();
        }
    });
}());
