'use strict';

(() => {
    const form = document.getElementById('reconciliation-form');
    if (!form) return;
    const status = document.getElementById('request-status');
    const results = document.getElementById('results');
    const labels = {
        MATCHED: 'Coincidència amb el SIF', PENDING: 'Pendent', CONFLICT: 'Revisió necessària',
        MISSING_SOURCE: 'Sense origen SIF', REVIEW_REQUIRED: 'Cal revisar les evidències',
        INCOMPLETE_SCOPE: 'Abast incomplet: cal acotar la consulta',
        MULTIPLE_ENROLLMENTS_FOR_IDPAG: 'Diverses inscripcions comparteixen aquest IDPAG.',
        MULTIPLE_CONFIRMED_CHARGES_SAME_ORDER: 'Hi ha diversos càrrecs confirmats amb la mateixa comanda: cal revisar-los.',
        MULTIPLE_CHARGES_MAY_BE_INSTALLMENTS_OR_REQUIRE_REVIEW: 'Els càrrecs poden correspondre a fraccions o requerir revisió.',
        NO_CONFIRMED_SIF_CHARGE_IN_SCOPE: 'No s’ha trobat cap càrrec confirmat en aquest abast.',
        SIF_RELATION_MISSING: 'No s’ha trobat el pont de factura SIF.',
        WEB_ENROLLMENT_MISSING: 'No s’ha trobat la inscripció a WEB.',
        REDSYS_INTENT_WITHOUT_CONFIRMED_CHARGE: 'Hi ha un intent Redsys sense càrrec SIF confirmat en aquest abast; consulta la cua abans de concloure.'
    };
    let next = null;
    let busy = false;
    const nextButton = document.getElementById('next-candidates');
    const clearCursor = () => {
        next = null;
        if (nextButton) nextButton.hidden = true;
    };
    const node = (tag, text) => {
        const element = document.createElement(tag);
        if (text !== undefined) element.textContent = String(text);
        return element;
    };
    function table(headers, rows) {
        const t = node('table');
        const head = node('tr');
        headers.forEach(h => head.append(node('th', h)));
        const thead = node('thead'); thead.append(head); t.append(thead);
        const body = node('tbody');
        rows.forEach(row => {
            const tr = node('tr'); row.forEach(v => tr.append(node('td', v ?? '—'))); body.append(tr);
        });
        t.append(body); results.append(t);
    }
    function render(data) {
        clearCursor();
        results.replaceChildren();
        if (Array.isArray(data.candidates)) {
            results.append(node('p', 'Identitats repetides; no equivalen a pagaments duplicats.'));
            table(['IDPAG', 'Inscripcions'], data.candidates.map(r => [r.IDPAG, r.ENROLLMENT_COUNT]));
            if (data.candidates.length === 0) results.append(node('p', 'No hi ha més resultats.'));
            next = data.next_after_idpag ?? null;
            if (nextButton) nextButton.hidden = next === null;
        } else if (data.snapshot) {
            results.append(node('h2', 'IDPAG ' + data.idpag));
            results.append(node('p', labels[data.classification] || data.classification));
            (data.findings || []).forEach(f => results.append(node('p', labels[f] || f)));
            if (data.truncated_sources?.length) results.append(node('p', 'La consulta supera el límit de detall; no permet descartar incidències.'));
            results.append(node('h3', 'Inscripcions WEB'));
            table(['Inscripció', 'Tipus', 'Any', 'Mes', 'Curs', 'Estat'],
                data.snapshot.enrollments.map(r => [r.ID, r.TIPUS_INSC, r.ANY, r.MES, r.CURS, r.ACADEMIC_STATUS]));
            results.append(node('h3', 'Intents Redsys'));
            table(['Intent', 'Comanda', 'Origen', 'Import previst', 'Moneda', 'Estat'],
                (data.snapshot.intents || []).map(r => [r.UUID_INTENT, r.DS_ORDER, r.SOURCE_TYPE,
                    r.EXPECTED_AMOUNT, r.CURRENCY, r.STATUS]));
            results.append(node('h3', 'Cua de callbacks Redsys'));
            table(['Job', 'Intent', 'Comanda', 'Estat', 'Intents', 'Pagament', 'Factura'],
                (data.snapshot.jobs || []).map(r => [r.UUID_JOB, r.UUID_INTENT, r.DS_ORDER,
                    r.STATUS, r.ATTEMPTS, r.UUID_PAYMENT, r.UUID_FACTURA]));
            results.append(node('h3', 'Cobraments SIF'));
            table(['Pagament', 'Moviment', 'Estat', 'Import', 'Comanda'],
                data.snapshot.payments.map(r => [r.UUID_PAYMENT, r.TIPUS_MOVIMENT, r.ESTAT, r.IMPORT, r.DS_ORDER]));
            results.append(node('h3', 'Assignacions'));
            table(['Pagament', 'Factura', 'Import'], data.snapshot.allocations.map(r => [r.UUID_PAYMENT, r.UUID_FACTURA, r.IMPORT_ASSIGNAT]));
            results.append(node('h3', 'Notificacions Redsys'));
            table(['Comanda', 'Estat', 'Import'], data.snapshot.notifications.map(r => [r.DS_ORDER, r.STATUS, r.IMPORT]));
            results.append(node('h3', 'Evidències signades de les comandes vinculades'));
            table(['Comanda', 'Estat', 'Import'], data.snapshot.signed_evidence.map(r => [r.DS_ORDER, r.STATUS, r.IMPORT]));
            results.append(node('h3', 'Relacions de factura'));
            table(['Factura', 'Origen', 'Identificador', 'Comanda'],
                data.snapshot.relations.map(r => [r.UUID_FACTURA, r.SOURCE_TYPE, r.SOURCE_ID, r.DS_ORDER]));
            results.append(node('h3', 'Identitats de rebut vinculades'));
            table(['Pagament', 'Tipus de rebut'], data.snapshot.receipt_claims.map(r => [r.UUID_PAYMENT, r.RECEIPT_TYPE]));
            results.append(node('p', 'Les fonts WEB i SIF s’han llegit separadament. No és una verificació de liquidació bancària.'));
        } else {
            results.append(node('h2', 'Revisió ' + data.uuid_run));
            results.append(node('p', data.idempotency_reused ? 'S’ha recuperat la revisió conservada.' : 'Revisió conservada correctament.'));
            table(['Registre', 'Comanda', 'Moviment', 'Import', 'Resultat', 'Motiu'],
                (data.items || []).map(r => [r.difference?.source_line, r.SOURCE_REFERENCE,
                    r.difference?.movement_type, r.difference?.amount, labels[r.RESULT] || r.RESULT, r.DIFFERENCE_CODE]));
            results.append(node('p', (data.ignored_rows || []).length + ' registres no autoritzats, exclosos de la conciliació.'));
            results.append(node('p', 'El fitxer s’ha conservat per a aquesta revisió. La coincidència amb el SIF no acredita liquidació bancària.'));
        }
    }
    async function submit(data) {
        if (busy) return;
        busy = true;
        // A previous candidate cursor is never valid while another request is pending.
        clearCursor();
        status.textContent = 'Consultant…';
        const url = form.dataset.mode === 'tpv'
            ? '/ajax/alumnes/analitzarFitxerTPV.php' : '/ajax/alumnes/comprovarIdpags.php';
        try {
            const response = await fetch(url, {method: 'POST', body: data,
                credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});
            const payload = await response.json();
            if (!response.ok || payload.ok !== true) throw new Error(payload.error || 'No s’ha confirmat la consulta.');
            render(payload);
            status.textContent = 'Consulta completada.';
        } catch (error) {
            // Never show previous results as if they belonged to the failed query.
            clearCursor();
            results.replaceChildren();
            status.textContent = error.message || 'No s’ha pogut connectar. Reintenta la mateixa revisió.';
        } finally {
            busy = false;
        }
    }
    form.addEventListener('submit', event => {event.preventDefault(); submit(new FormData(form));});
    document.getElementById('new-review')?.addEventListener('click', () => {
        if (busy) return;
        form.elements.review_id.value = crypto.randomUUID();
        results.replaceChildren();
        status.textContent = 'Nova revisió preparada. Selecciona el fitxer i prem Analitzar.';
    });
    function candidates(after) {
        const data = new FormData();
        data.set('csrf_token', form.elements.csrf_token.value);
        data.set('action', 'search_idpag_candidates'); data.set('after_idpag', String(after));
        submit(data);
    }
    document.getElementById('search-candidates')?.addEventListener('click', () => candidates(0));
    document.getElementById('next-candidates')?.addEventListener('click', () => {if (next !== null) candidates(next);});
})();
