// Read-only REGAL return: poll only the canonical signed PAY/SIF status reader.
// Never infer payment success from Redsys URLOK/URLKO or start another charge.
(function (root) {
    'use strict';
    var panel = root.document.getElementById('pay-gift-return-status');
    if (!panel || !/^pay(?:-dev|-test|-pre)?\.prisma\.cat$/.test(root.location.hostname)) return;

    var values = new URLSearchParams(root.location.search).getAll('view');
    var title = panel.querySelector('h1');
    var message = panel.querySelector('.prisma-course-return-message');
    var advice = panel.querySelector('.prisma-course-return-advice');
    var progress = panel.querySelector('.prisma-course-return-progress');
    var contact = panel.querySelector('.prisma-course-return-contact');
    var documentNote = panel.querySelector('.prisma-course-return-document-note');
    var retry = panel.querySelector('#pay-gift-return-retry');
    if (!title || !message || !advice || !progress || !contact || !retry || !documentNote) return;

    var WAITING = 'Estem comprovant que el pagament s’hagi registrat correctament. Aquest procés pot trigar uns instants.';
    var AGAIN = 'No cal que facis res ni que tornis a pagar.';
    var DELAY_MS = 30000;
    var STOP_MS = 120000;
    var MAX_READS = 24; // Bound load even if the browser clock is unreliable.
    var active = null, timer = null, serial = 0, stopped = false;
    var reads = 0, startedAt = Date.now(), terminal = false;
    var endpoint = values.length === 1 && /^[a-f0-9]{32}$/.test(values[0])
        ? '/ajax/consultar_estat_pagament_regal.php?view=' + values[0] : null;

    function write(node, value) {
        if (node.textContent !== value) node.textContent = value;
    }
    function render(status, heading, description, extra, contactVisible, retryVisible) {
        panel.setAttribute('data-state', status);
        write(title, heading);
        write(message, description);
        write(advice, extra);
        advice.hidden = extra === '';
        contact.hidden = !contactVisible;
        retry.hidden = !retryVisible;
        var isConfirmed = status === 'CONFIRMED';
        write(documentNote, isConfirmed
            ? 'Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.'
            : '');
        documentNote.hidden = !isConfirmed;
        progress.hidden = status !== 'PENDING' && status !== 'PROCESSING';
    }
    function waiting() {
        var elapsed = Date.now() - startedAt;
        var late = elapsed >= DELAY_MS;
        var exhausted = elapsed >= STOP_MS || reads >= MAX_READS;
        render('PROCESSING', late ? 'Encara estem comprovant el pagament'
                : 'Estem confirmant el teu pagament',
            exhausted ? 'Encara no tenim una confirmació definitiva. Pots consultar-ne l’estat de nou sense repetir el pagament.'
                : WAITING, AGAIN, exhausted, exhausted);
        write(progress, exhausted ? '' : 'Actualitzant l’estat automàticament…');
        progress.hidden = exhausted;
        if (exhausted) terminal = true; // Stop polling, not the payment or worker.
        return !exhausted;
    }
    function unavailable(expired) {
        terminal = expired;
        render('UNAVAILABLE', 'No podem consultar l’estat del pagament',
            expired ? 'L’enllaç de consulta no és vàlid o ha caducat. Si necessites ajuda, escriu a suport.informatic@prisma.cat.'
                : 'Ara mateix no hem pogut consultar el resultat. Pots tornar-ho a provar sense repetir el pagament. Si el problema persisteix, escriu a suport.informatic@prisma.cat.',
            AGAIN, expired, !expired);
    }
    function schedule() {
        if (stopped || terminal || root.document.hidden) return;
        var delay = reads < 3 ? 3000 : reads < 7 ? 5000 : 8000;
        timer = root.setTimeout(function () { timer = null; read(); }, delay);
    }
    async function read() {
        if (active || stopped || root.document.hidden || !endpoint) return;
        var generation = ++serial;
        var controller = new root.AbortController();
        active = controller;
        retry.disabled = true;
        retry.hidden = true;
        if(root.PrismaPayReturnUI)root.PrismaPayReturnUI.reset(panel);
        reads++;
        var timeout = root.setTimeout(function () { controller.abort(); }, 10000);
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
            var payment = result && result.ok === true ? result.payment : null;
            var statuses = ['PENDING', 'PROCESSING', 'CONFIRMED', 'PARTIAL_CONFIRMED', 'REJECTED', 'REVIEW', 'CANCELLED'];
            if (!payment || statuses.indexOf(payment.status) === -1
                || payment.document_status !== 'NOT_CHECKED') {
                unavailable(false);
                return;
            }
            panel.setAttribute('data-payment-status', payment.status);
            panel.setAttribute('data-payment-state', payment.status);
            if (payment.status === 'PENDING' || payment.status === 'PROCESSING') {
                if (waiting()) schedule();
                if(root.PrismaPayReturnUI)root.PrismaPayReturnUI.apply(panel,payment);
                return;
            }
            terminal = true;
            if (payment.status === 'CONFIRMED') {
                render('CONFIRMED', 'El pagament s’ha registrat correctament',
                    'Hem confirmat el cobrament del teu regal.',
                    'Gràcies per regalar formació amb PrisMa.', false, false);
            } else if (payment.status === 'PARTIAL_CONFIRMED') {
                render('PARTIAL_CONFIRMED', 'Cobrament parcial confirmat',
                    'Hem registrat el teu pagament. El regal encara no està actiu.',
                    'Contacta amb Secretaria per completar el pagament.', true, false);
            } else if (payment.status === 'REJECTED') {
                render('REJECTED', 'No s’ha pogut completar aquest pagament',
                    'Aquest intent consta rebutjat. Consulta amb secretaria abans de tornar a pagar.',
                    '', true, false);
            } else if (payment.status === 'REVIEW') {
                render('REVIEW', 'Hem de revisar el resultat del pagament',
                    'No podem confirmar automàticament aquest cobrament. Secretaria el pot comprovar.',
                    'No tornis a pagar fins que s’hagi revisat.', true, true);
            } else {
                render('CANCELLED', 'Aquest intent de pagament no està disponible',
                    'Consulta amb secretaria abans d’iniciar un altre intent.', '', true, false);
            }
            if(root.PrismaPayReturnUI)root.PrismaPayReturnUI.apply(panel,payment);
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
        timer = null;
        terminal = false;
        reads = 0;
        startedAt = Date.now();
        read();
    });
    root.document.addEventListener('visibilitychange', function () {
        if (stopped || terminal) return;
        if (root.document.hidden) {
            if (timer !== null) root.clearTimeout(timer);
            timer = null;
        } else if (!active && timer === null) read();
    });
    root.addEventListener('pagehide', function () {
        stopped = true;
        if(root.PrismaPayReturnUI)root.PrismaPayReturnUI.reset(panel);
        ++serial;
        if (timer !== null) root.clearTimeout(timer);
        timer = null;
        if (active) active.abort();
        active = null;
    });
    root.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        stopped = false;
        terminal = false;
        reads = 0;
        startedAt = Date.now();
        read(); // Recheck after back/forward cache, never repost checkout.
    });
    if (!endpoint) unavailable(true);
    else read();
}(window));
