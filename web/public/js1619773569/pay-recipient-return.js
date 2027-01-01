// Read-only recipient-specific PACK/GRUP return. Match the CURS return UX,
// never infer success from Redsys URL OK/KO or initiate another bank charge.
(function (root) {
    'use strict';
    var doc = root.document;
    if (!doc || !/^pay(?:-dev|-test|-pre)?\.prisma\.cat$/.test(root.location.hostname)) return;
    var panel = doc.getElementById('pay-course-return-status');
    var status = doc.getElementById('recipient-payment-status');
    var retry = doc.getElementById('recipient-payment-refresh');
    var summary = doc.getElementById('recipient-summary');
    var paid = doc.getElementById('recipient-paid');
    var pending = doc.getElementById('recipient-pending');
    if (!panel || !status || !retry) return;

    var title = status.querySelector('h1');
    var message = status.querySelector('.prisma-course-return-message');
    var advice = panel.querySelector('.prisma-course-return-advice');
    var progress = panel.querySelector('.prisma-course-return-progress');
    var contact = panel.querySelector('.prisma-course-return-contact');
    var documentNote = panel.querySelector('.prisma-course-return-document-note');
    if (!title || !message || !advice || !progress || !contact || !documentNote
        || !root.fetch || !root.AbortController) return;

    var query = new URLSearchParams(root.location.search);
    var views = query.getAll('view');
    var valid = views.length === 1 && Array.from(query.keys()).length === 1
        && /^[a-f0-9]{32}$/.test(views[0]);
    var endpoint = valid ? '/ajax/consultar_estat_pagament_receptor.php?view=' + views[0] : null;
    var WAITING = 'Estem comprovant que el pagament s’hagi registrat correctament. Aquest procés pot trigar uns instants.';
    var AGAIN = 'No cal que facis res ni que tornis a pagar.';
    var DELAY_MS = 30000;
    var STOP_MS = 120000;
    var MAX_READS = 24;
    var active = null, timer = null, serial = 0, stopped = false;
    var reads = 0, startedAt = Date.now(), terminal = false;
    var allowedStatuses = ['PENDING', 'PROCESSING', 'CONFIRMED', 'REJECTED', 'REVIEW', 'CANCELLED'];
    var allowedDocumentStates = ['NOT_CHECKED', 'PENDING', 'READY'];

    function write(node, value) {
        if (node.textContent !== value) node.textContent = value;
    }
    function render(state, heading, description, extra, showContact, showRetry, amounts) {
        panel.setAttribute('data-state', state);
        write(title, heading);
        write(message, description);
        write(advice, extra);
        advice.hidden = extra === '';
        contact.hidden = !showContact;
        retry.hidden = !showRetry;
        if (summary && paid && pending) {
            var validAmount = /^(0|[1-9][0-9]{0,12})\.[0-9]{2}$/;
            var visible = amounts && typeof amounts.paid === 'string' && typeof amounts.pending === 'string'
                && validAmount.test(amounts.paid) && validAmount.test(amounts.pending);
            write(paid, visible ? amounts.paid.replace('.', ',') + ' €' : '');
            write(pending, visible ? amounts.pending.replace('.', ',') + ' €' : '');
            summary.hidden = !visible;
        }
        var confirmed = state === 'CONFIRMED';
        write(documentNote, confirmed
            ? 'Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.'
            : '');
        documentNote.hidden = !confirmed;
        progress.hidden = state !== 'PENDING' && state !== 'PROCESSING';
    }
    function waiting() {
        var elapsed = Date.now() - startedAt;
        var late = elapsed >= DELAY_MS;
        var exhausted = elapsed >= STOP_MS || reads >= MAX_READS;
        render('PROCESSING', late ? 'Encara estem comprovant el pagament'
                : 'Estem confirmant el teu pagament',
            exhausted ? 'Encara no tenim una confirmació definitiva. Pots consultar-ne l’estat de nou sense repetir el pagament.'
                : WAITING, AGAIN, exhausted, exhausted, false);
        write(progress, exhausted ? '' : 'Actualitzant l’estat automàticament…');
        progress.hidden = exhausted;
        if (exhausted) terminal = true; // Only polling stops; the worker/payment never does.
        return !exhausted;
    }
    function unavailable(expired) {
        terminal = expired;
        render('UNAVAILABLE', 'No podem consultar l’estat del pagament',
            expired ? 'L’enllaç de consulta no és vàlid o ha caducat. Si necessites ajuda, escriu a suport.informatic@prisma.cat.'
                : 'Ara mateix no hem pogut consultar el resultat. Pots tornar-ho a provar sense repetir el pagament. Si el problema persisteix, escriu a suport.informatic@prisma.cat.',
            AGAIN, expired, !expired, false);
    }
    function schedule() {
        if (stopped || terminal || doc.hidden) return;
        var delay = reads < 3 ? 3000 : reads < 7 ? 5000 : 8000;
        timer = root.setTimeout(function () { timer = null; read(); }, delay);
    }
    async function read() {
        if (active || stopped || doc.hidden || !endpoint) return;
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
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (generation !== serial || stopped) return;
            if (!response.ok) {
                unavailable([400, 401, 403, 404, 409, 410, 422].indexOf(response.status) !== -1);
                return;
            }
            var result = await response.json();
            if (generation !== serial || stopped) return;
            var payment = result && result.ok === true ? result.payment : null;
            if (!payment || allowedStatuses.indexOf(payment.status) === -1
                || allowedDocumentStates.indexOf(payment.document_status) === -1) {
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
                    'Hem rebut correctament el teu pagament.',
                    '',
                    false, false, payment.summary);
            } else if (payment.status === 'REJECTED') {
                render('REJECTED', 'No s’ha pogut completar aquest pagament',
                    'Aquest intent ha estat rebutjat i no s’ha cobrat.',
                    'No repeteixis directament aquest cobrament.', false, false, payment.summary);
            } else if (payment.status === 'REVIEW') {
                render('REVIEW', 'Hem de revisar el resultat del pagament',
                    'No podem confirmar automàticament aquest cobrament. Secretaria el pot comprovar.',
                    'No tornis a pagar fins que s’hagi revisat.', true, true, false);
            } else if (payment.retry_verified === true) {
                render('CANCELLED', 'Aquest intent de pagament ha finalitzat sense cobrament',
                    'Aquest intent s’ha cancel·lat.',
                    'No es repetirà la comanda anterior.', false, false, payment.summary);
            } else {
                render('CANCELLED', 'Aquest intent de pagament no està disponible',
                    'Consulta amb secretaria abans d’iniciar un altre intent.', '', true, false, false);
            }
            if(root.PrismaPayReturnUI)root.PrismaPayReturnUI.apply(panel,payment);
        } catch (_) {
            if (generation === serial && !stopped) unavailable(false);
        } finally {
            root.clearTimeout(timeout);
            if (generation === serial) {
                active = null;
                retry.disabled = false;
            }
        }
    }

    retry.addEventListener('click', function () {
        if (active || stopped || retry.disabled || !endpoint) return;
        if (timer !== null) root.clearTimeout(timer);
        timer = null;
        terminal = false;
        reads = 0;
        startedAt = Date.now();
        read();
    });
    doc.addEventListener('visibilitychange', function () {
        if (stopped || terminal) return;
        if (doc.hidden) {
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
        read(); // Never repost the checkout from the back/forward cache.
    });
    if (!endpoint) unavailable(true);
    else read();
}(window));
