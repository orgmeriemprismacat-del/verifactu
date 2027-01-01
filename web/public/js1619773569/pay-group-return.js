// Read-only GRUP return. The browser only knows an opaque PAY-session selector.
(function (root) {
    'use strict';
    if (!root.document || !/^pay(?:-dev|-test|-pre)?\.prisma\.cat$/.test(root.location.hostname)) return;
    var panel = root.document.getElementById('pay-course-return-status');
    if (!panel) return;
    var query = new URLSearchParams(root.location.search);
    var selectors = query.getAll('groupview');
    if (selectors.length !== 1 || query.has('view') || !/^[a-f0-9]{32}$/.test(selectors[0])) return;
    var title = panel.querySelector('h1'), message = panel.querySelector('p');
    if (!title || !message || !root.fetch || !root.AbortController) return;

    var note = root.document.createElement('p');
    note.hidden = true;
    note.className='prisma-course-return-document-note';
    panel.appendChild(note);
    var retry = root.document.createElement('button');
    retry.type = 'button';
    retry.className='prisma-course-return-retry';
    retry.textContent = 'Torna a consultar l’estat';
    retry.hidden = true;
    panel.appendChild(retry);

    var states = {
        PENDING: ['Estem confirmant el teu pagament', 'Estem comprovant que el pagament s’hagi registrat correctament. No tornis a pagar.'],
        PROCESSING: ['Estem confirmant el teu pagament', 'Estem comprovant que el pagament s’hagi registrat correctament. No tornis a pagar.'],
        CONFIRMED: ['El pagament s’ha registrat correctament', 'Hem rebut correctament el teu pagament.'],
        REJECTED: ['Intent de pagament rebutjat', 'El rebut no consta com a confirmat. Contacta amb secretaria abans d’iniciar un altre intent.'],
        REVIEW: ['Cobrament del grup en revisió', 'Cal comprovar aquest rebut amb secretaria. No iniciïs un segon cobrament.'],
        CANCELLED: ['Intent cancel·lat', 'Aquest intent no està disponible; contacta amb secretaria abans d’un altre pagament.']
    };
    var confirmedEmailNotice = 'Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.';
    var active = null, timeout = null, serial = 0, stopped = false, attempts = 0;
    var endpoint = '/ajax/consultar_estat_pagament_grup.php?groupview=' + selectors[0];

    function unavailable(expired) {
        note.hidden = true;
        note.textContent = '';
        title.textContent = 'Estat del rebut de grup no disponible';
        message.textContent = expired
            ? 'La referència o sessió és invàlida o ha caducat. Escriu a suport.informatic@prisma.cat; no repeteixis el pagament.'
            : 'No hem pogut recuperar el resultat. Pots reconsultar l’estat sense repetir el cobrament. Si el problema persisteix, escriu a suport.informatic@prisma.cat.';
        retry.hidden = expired;
    }

    async function read() {
        if (active || stopped) return;
        var generation = ++serial, controller = new root.AbortController();
        active = controller; attempts++; retry.disabled = true; retry.hidden = true;
        if(root.PrismaPayReturnUI)root.PrismaPayReturnUI.reset(panel);
        var deadline = root.setTimeout(function () { controller.abort(); }, 10000);
        try {
            var response = await root.fetch(endpoint, {
                method: 'GET', credentials: 'same-origin', cache: 'no-store',
                redirect: 'error', signal: controller.signal,
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
            });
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
                unavailable(false);
                return;
            }
            if(panel.setAttribute)panel.setAttribute('data-state',payment.status);
            title.textContent = states[payment.status][0];
            message.textContent = states[payment.status][1];
            var confirmed = payment.status === 'CONFIRMED';
            note.textContent = confirmed ? confirmedEmailNotice : '';
            note.hidden = !confirmed;
            if (payment.status === 'PENDING' || payment.status === 'PROCESSING') {
                if (attempts < 6) {
                    timeout = root.setTimeout(function () {
                        timeout = null; read();
                    }, Math.min(1000 * Math.pow(2, attempts - 1), 8000));
                } else retry.hidden = false;
            } else if (payment.status === 'REVIEW') {
                retry.hidden = false; // Manual re-read after reconciliation; no charge.
            }
            if(root.PrismaPayReturnUI)root.PrismaPayReturnUI.apply(panel,payment);
        } catch (_) {
            if (generation === serial && !stopped) unavailable(false);
        } finally {
            root.clearTimeout(deadline);
            if (generation === serial) { active = null; retry.disabled = false; }
        }
    }

    retry.addEventListener('click', function () {
        if (active || stopped || retry.disabled) return;
        if (timeout !== null) root.clearTimeout(timeout);
        timeout = null; attempts = 0; read();
    });
    root.addEventListener('pagehide', function () {
        stopped = true; ++serial;
        if(root.PrismaPayReturnUI)root.PrismaPayReturnUI.reset(panel);
        if (timeout !== null) root.clearTimeout(timeout);
        timeout = null;
        if (active) active.abort();
        active = null;
    });
    root.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        stopped = false; attempts = 0; read();
    });
    read();
}(window));
