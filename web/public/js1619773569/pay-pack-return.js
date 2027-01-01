// Read-only PACK return. Never trust bank URLOK/URLKO as settlement evidence.
(function (root) {
    'use strict';
    const panel = root.document.getElementById('pay-pack-return-status');
    const retry = root.document.getElementById('pay-pack-return-recheck');
    const card = root.document.getElementById('pay-pack-return-card');
    if (!panel || !retry) return;
    if(card&&!/^pay(?:-dev|-test|-pre)?\.prisma\.cat$/.test(root.location.hostname))return;
    const values = new URLSearchParams(root.location.search).getAll('view');
    const view = values.length === 1 && /^[a-f0-9]{32}$/.test(values[0]) ? values[0] : null;
    let attempt = 0;
    let timer = null;
    let controller = null;
    let stopped = false;
    // Abort is advisory: ignore late results from superseded state reads.
    let readVersion = 0;
    const confirmedEmailNotice = 'Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.';
    const states = {
        PENDING: ['Pagament pendent de confirmació', 'Encara no hi ha confirmació d’aquest rebut. No tornis a pagar.'],
        PROCESSING: ['Cobrament en procés', 'El sistema està conciliant el rebut. Pots tornar a consultar sense repetir el pagament.'],
        CONFIRMED: ['El pagament s’ha registrat correctament', 'Hem rebut correctament el teu pagament.'],
        REJECTED: ['Cobrament rebutjat', 'Consulta secretaria abans d’iniciar cap altre intent.'],
        REVIEW: ['Pagament en revisió', 'El resultat necessita revisió administrativa. No repeteixis el pagament.'],
        CANCELLED: ['Intent cancel·lat', 'Aquest intent està cancel·lat. Consulta secretaria.']
    };
    function show(title, description, emailNotice = '') {
        const heading = root.document.createElement('h1');
        heading.textContent = title;
        const paragraph = root.document.createElement('p');
        paragraph.textContent = description;
        const children = [heading, paragraph];
        if (emailNotice) {
            const note = root.document.createElement('p');
            note.textContent = emailNotice;
            children.push(note);
        }
        panel.replaceChildren(...children);
    }
    function clearPending() {
        if (timer !== null) { root.clearTimeout(timer); timer = null; }
        if (controller !== null) { controller.abort(); controller = null; }
    }
    async function read() {
        const version = ++readVersion;
        if (stopped || !view) {
            show('No es pot consultar aquest rebut', 'La referència de consulta no és vàlida. Escriu a suport.informatic@prisma.cat i no repeteixis el pagament.');
            return;
        }
        clearPending();
        retry.disabled = true;
        if(card&&root.PrismaPayReturnUI)root.PrismaPayReturnUI.reset(card);
        controller = new AbortController();
        const ownController = controller;
        const timeout = root.setTimeout(function () { ownController.abort(); }, 10000);
        try {
            const response = await root.fetch('/ajax/consultar_estat_pagament_pack.php?view=' + view, {
                method: 'GET', credentials: 'same-origin', cache: 'no-store',
                redirect: 'error', signal: ownController.signal,
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}
            });
            if (version !== readVersion || stopped) return;
            if (!response.ok) throw new Error('unavailable');
            const data = await response.json();
            if (version !== readVersion || stopped) return;
            const payment = data && data.ok === true ? data.payment : null;
            if (!payment || !Object.prototype.hasOwnProperty.call(states, payment.status)
                || payment.document_status !== 'NOT_CHECKED') throw new Error('invalid response');
            show(states[payment.status][0], states[payment.status][1],
                payment.status === 'CONFIRMED' ? confirmedEmailNotice : '');
            if(card){var contact=card.querySelector('.prisma-course-return-contact');if(contact)contact.hidden=payment.status!=='REVIEW';card.setAttribute('data-state',payment.status);retry.hidden=payment.status==='CONFIRMED'||payment.status==='REJECTED'||payment.status==='CANCELLED';if(root.PrismaPayReturnUI)root.PrismaPayReturnUI.apply(card,payment);}
            if ((payment.status === 'PENDING' || payment.status === 'PROCESSING') && ++attempt <= 5) {
                timer = root.setTimeout(function () { timer = null; read(); }, Math.min(1000 * Math.pow(2, attempt), 10000));
            }
        } catch (_error) {
            if (version === readVersion && !stopped) {
                if(card){card.setAttribute('data-state','UNAVAILABLE');retry.hidden=false;}
                show('No podem comprovar el cobrament', 'La consulta no està disponible o la sessió ha caducat. Escriu a suport.informatic@prisma.cat; no tornis a pagar.');
            }
        } finally {
            root.clearTimeout(timeout);
            if (controller === ownController) controller = null;
            if (version === readVersion && !stopped) retry.disabled = false;
        }
    }
    retry.addEventListener('click', function () { attempt = 0; read(); });
    root.addEventListener('pagehide', function () { stopped = true; ++readVersion; clearPending(); if(card&&root.PrismaPayReturnUI)root.PrismaPayReturnUI.reset(card); });
    root.addEventListener('pageshow', function (event) {
        stopped = false;
        if (event.persisted) { attempt = 0; read(); }
    });
    read();
})(window);
