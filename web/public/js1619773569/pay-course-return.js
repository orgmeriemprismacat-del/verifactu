// Read-only browser consumer. An opaque selector is useless without its PAY session.
(function (root) {
    'use strict';
    var panel = root.document.getElementById('pay-course-return-status');
    if (!panel || !/^pay(?:-dev|-test|-pre)?\.prisma\.cat$/.test(root.location.hostname)) return;
    var values = new URLSearchParams(root.location.search).getAll('view');
    if (values.length !== 1 || !/^[a-f0-9]{32}$/.test(values[0])) return;
    var view = values[0];
    var title = panel.querySelector('h1'), message = panel.querySelector('p');
    if (!title || !message || !root.fetch || !root.AbortController) return;
    // A success indicator is decorative: the signed SIF status remains the only proof.
    var successMark = root.document.createElement('span');
    successMark.className = 'pay-return-success-mark';
    successMark.setAttribute('aria-hidden', 'true');
    successMark.textContent = '✓';
    successMark.hidden = true;
    if (typeof title.before === 'function') title.before(successMark);
    else panel.appendChild(successMark);

    var safetyText = 'No tornis a pagar des d’aquesta pantalla. La disponibilitat del document es comprova per separat.';
    var note = root.document.createElement('p');
    note.className = 'pay-return-payment-note';
    note.textContent = safetyText;
    panel.appendChild(note);
    var detail = root.document.createElement('p');
    detail.className = 'pay-return-document-note';
    detail.hidden = true;
    panel.appendChild(detail);
    var contactLink = panel.querySelector('a');
    var contactRow = contactLink ? contactLink.parentNode : null;
    var retry = root.document.createElement('button');
    retry.type = 'button'; retry.textContent = 'Torna a consultar l’estat'; retry.hidden = true;
    panel.appendChild(retry);
    var states = {
        PENDING: ['Pagament pendent de confirmació', 'Encara no hi ha confirmació del sistema per a aquest intent.'],
        PROCESSING: ['Pagament en processament', 'La notificació s’està processant. No repeteixis el pagament.'],
        CONFIRMED: ['El pagament s’ha registrat correctament', 'Hem confirmat el cobrament d’aquest pagament.'],
        REJECTED: ['Aquest intent consta rebutjat', 'Consulta el circuit de pagament o secretaria abans d’iniciar un altre intent.'],
        REVIEW: ['Pagament en revisió', 'Secretaria ha de revisar aquesta operació. No tornis a pagar.'],
        CANCELLED: ['Intent cancel·lat o bloquejat', 'Aquest intent no està disponible. Contacta amb secretaria.']
    };
    var active = null, timer = null, serial = 0, stopped = false, attempts = 0;
    var endpoint = '/ajax/consultar_estat_pagament_curs.php?view=' + view;
    function present(state) {
        var confirmed = state === 'CONFIRMED';
        panel.setAttribute('data-payment-state', state || '');
        successMark.hidden = !confirmed;
        note.textContent = confirmed
            ? 'Si has escollit un pagament fraccionat, poden quedar imports pendents.'
            : safetyText;
        detail.textContent = confirmed
            ? 'La factura i el correu de confirmació es gestionen per separat. Aquesta pantalla no acredita que el PDF estigui disponible ni que el correu s’hagi enviat.'
            : '';
        detail.hidden = !confirmed;
        if (contactRow) contactRow.hidden = confirmed;
    }
    function unavailable(terminal) {
        present('');
        title.textContent = 'Estat del cobrament no disponible';
        message.textContent = terminal
            ? 'La sessió o la referència no és vàlida o ha caducat. Contacta amb secretaria; no repeteixis el pagament.'
            : 'No hem pogut consultar el resultat. Pots tornar a consultar-lo sense repetir el cobrament.';
        retry.hidden = terminal;
    }
    async function read() {
        if (active || stopped) return;
        var generation = ++serial;
        var controller = new root.AbortController(); active = controller;
        retry.disabled = true; retry.hidden = true; attempts++;
        var timeout = root.setTimeout(function () { controller.abort(); }, 10000);
        try {
            var response = await root.fetch(endpoint, {method: 'GET', credentials: 'same-origin',
                cache: 'no-store', redirect: 'error', signal: controller.signal,
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            if (generation !== serial || stopped) return;
            if (!response.ok) {
                unavailable([400, 401, 403, 404, 409, 410, 422].indexOf(response.status) !== -1);
                return;
            }
            var result = await response.json();
            if (generation !== serial || stopped) return;
            var payment = result && result.payment;
            if (result.ok !== true || !payment || typeof payment.status !== 'string'
                || !Object.prototype.hasOwnProperty.call(states, payment.status)
                || payment.document_status !== 'NOT_CHECKED') {
                unavailable(false); return;
            }
            var state = payment.status;
            present(state);
            title.textContent = states[state][0]; message.textContent = states[state][1];
            if (state === 'PENDING' || state === 'PROCESSING') {
                if (attempts < 6) {
                    timer = root.setTimeout(function () { timer = null; read(); }, Math.min(1000 * Math.pow(2, attempts - 1), 8000));
                } else retry.hidden = false;
            }
        } catch (_) {
            if (generation === serial && !stopped) unavailable(false);
        } finally {
            root.clearTimeout(timeout);
            if (generation === serial) { active = null; retry.disabled = false; }
        }
    }
    retry.addEventListener('click', function () {
        if (active || stopped || retry.disabled) return;
        if (timer !== null) root.clearTimeout(timer);
        timer = null; attempts = 0; read();
    });
    root.addEventListener('pagehide', function () {
        stopped = true; ++serial;
        if (timer !== null) root.clearTimeout(timer);
        timer = null;
        if (active) active.abort(); active = null;
    });
    root.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        stopped = false; attempts = 0; read(); // Recheck after back/forward cache, never repost checkout.
    });
    read();
}(window));
