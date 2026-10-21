(function () {
    'use strict';

    /*
     * UC-002 / UC-023 transition boundary for the original "Consulta alumne"
     * payment modal. The legacy click handlers use unsafe GET writers that
     * changed A_PAGAR, PAGAMENT, IDPAG, FRACCIO and invoice references.
     *
     * Capture-phase interception precedes the legacy delegated jQuery
     * listeners. No money or notes are silently saved, no email is sent, and
     * a notification failure cannot repeat a payment.
     *
     * This is a protective consumer until the separately authenticated
     * observation-only writer/notification contract is available.
     */
    var selector = [
        '#modalConsultaInformacio #dades-pagament .editar-apartat',
        '#modalConsultaInformacio #dades-pagament .save-result',
        '#modalConsultaInformacio #dades-pagament .send-result'
    ].join(', ');

    function renderBlocked(control) {
        var panel = control.closest('#dades-pagament');
        if (!panel || typeof panel.querySelector !== 'function') {
            return;
        }
        var notice = panel.querySelector('[data-uc002-legacy-guard]');
        if (!notice) {
            notice = document.createElement('div');
            notice.setAttribute('data-uc002-legacy-guard', '1');
            notice.setAttribute('role', 'alert');
            notice.className = 'alert alert-warning mt-2';
            panel.insertBefore(notice, panel.firstChild);
        }

        // textContent is intentionally used for both economic and note actions:
        // the old form mixes protected ledger fields and freeform annotations.
        notice.textContent =
            'Aquest formulari antic no pot modificar imports, fraccions, '
            + 'factures ni observacions de cobrament. No s\'ha desat res '
            + 'ni s\'ha enviat cap correu. Consulta el recorregut SIF '
            + 'autoritzat; les observacions requereixen un consumidor separat.';
        if (!notice.querySelector('a')) {
            notice.appendChild(document.createTextNode(' '));
            var link = document.createElement('a');
            link.href = '/alumnes/pagaments/';
            link.textContent = 'Obrir el workspace de pagaments';
            link.rel = 'nofollow';
            notice.appendChild(link);
        }
    }

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target || typeof target.closest !== 'function') {
            return;
        }
        var button = target.closest(selector);
        if (!button) {
            return;
        }

        // Must happen in CAPTURE, before the legacy save / save-send handler.
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        renderBlocked(button);
    }, true);
}());
