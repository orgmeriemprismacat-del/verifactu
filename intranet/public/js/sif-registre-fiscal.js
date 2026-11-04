(() => {
    'use strict';

    const app = document.getElementById('uc035-app');
    if (!app) return;
    const form = document.getElementById('uc035-query-form');
    const input = document.getElementById('uc035-invoice-uuid');
    const status = document.getElementById('uc035-status');
    const errorBox = document.getElementById('uc035-error');
    const result = document.getElementById('uc035-result');
    const uuidPattern = /^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
    const unavailable = 'No s’ha pogut obtenir una consulta fiscal completa. Torna-ho a provar quan el servei estigui disponible.';
    let generation = 0;
    let controller = null;

    const esc = value => String(value == null ? '—' : value).replace(/[&<>"']/g, ch => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[ch]));
    const object = value => value !== null && typeof value === 'object' && !Array.isArray(value);
    const strings = value => Array.isArray(value) && value.every(item => typeof item === 'string');
    const scalar = value => value === null || ['string', 'number', 'boolean'].includes(typeof value);
    const exactId = value => typeof value === 'string' && /^[1-9][0-9]*$/.test(value);
    const hasScalars = (row, keys) => object(row) && keys.every(key => Object.hasOwn(row, key) && scalar(row[key]));

    function assertReport(data, uuid) {
        if (!object(data) || data.contract_version !== 'uc035.v1'
            || typeof data.queried_at !== 'string' || typeof data.audit_event_uuid !== 'string'
            || !uuidPattern.test(data.audit_event_uuid)
            || !hasScalars(data.invoice, ['UUID_FACTURA', 'NUM_VISIBLE', 'ESTAT_FACTURA', 'ESTAT_COBRAMENT', 'ESTAT_AEAT'])
            || typeof data.invoice.UUID_FACTURA !== 'string' || data.invoice.UUID_FACTURA.toLowerCase() !== uuid
            || !Array.isArray(data.records) || !strings(data.warnings)
            || !object(data.chain) || !['PASS', 'FAIL', 'NOT_APPLICABLE'].includes(data.chain.status)
            || data.chain.scope !== 'INVOICE_AND_GLOBAL_NEIGHBOURS' || data.chain.full_chain_verified !== false
            || !strings(data.chain.issues)
            || !(data.chain.head === null || (hasScalars(data.chain.head, ['LAST_FISCAL_ORDER', 'LAST_HASH'])
                && (data.chain.head.LAST_FISCAL_ORDER === null
                    || (typeof data.chain.head.LAST_FISCAL_ORDER === 'string' && /^(0|[1-9][0-9]*)$/.test(data.chain.head.LAST_FISCAL_ORDER)))
                && (data.chain.head.LAST_FISCAL_ORDER !== null || data.chain.status === 'FAIL')))) {
            throw new Error(unavailable);
        }
        const checks = ['payload_hash', 'previous_link', 'aeat_hash', 'aeat_previous_link'];
        const seen = new Map();
        for (const record of data.records) {
            if (!hasScalars(record, ['ID', 'FISCAL_ORDER', 'TIPUS_REGISTRE', 'HASH_FACT', 'HASH_FACT_ANT', 'ESTAT_AEAT', 'DATE_CREATED', 'DATE_SENT'])
                || !(exactId(record.ID) || record.ID === null)
                || !(exactId(record.FISCAL_ORDER) || record.FISCAL_ORDER === null)
                || !object(record.integrity) || !['PASS', 'FAIL', 'NOT_AVAILABLE'].includes(record.integrity.status)
                || !checks.every(key => ['PASS', 'FAIL', 'NOT_AVAILABLE'].includes(record.integrity[key]))
                || !strings(record.integrity.issues)
                || !hasScalars(record.response, ['status', 'csv', 'error_code'])
                || !['ABSENT', 'RECORDED', 'INVALID'].includes(record.response.status)
                || !Array.isArray(record.queues) || !Array.isArray(record.attempts)) {
                throw new Error(unavailable);
            }
            // The backend deliberately reports damaged identifiers as null with
            // an integrity failure. Keep that evidence visible, without offering
            // any command or converting an ambiguous ID to a JavaScript number.
            if ((record.ID === null || record.FISCAL_ORDER === null) && record.integrity.status !== 'FAIL') {
                throw new Error(unavailable);
            }
            if (record.ID !== null && seen.has(record.ID)
                && !(record.integrity.status === 'FAIL' && seen.get(record.ID) === 'FAIL'
                    && record.integrity.issues.includes('DUPLICATE_RECORD_ID'))) {
                throw new Error(unavailable);
            }
            if (record.ID !== null) seen.set(record.ID, record.integrity.status);
            for (const queue of record.queues) {
                if (!hasScalars(queue, ['ID', 'STATUS', 'ATTEMPTS', 'NEXT_RETRY_AT', 'SENT_AT', 'AEAT_ERROR_CODE'])
                    || !exactId(queue.ID)) throw new Error(unavailable);
            }
            for (const attempt of record.attempts) {
                if (!hasScalars(attempt, ['UUID_ATTEMPT', 'ATTEMPT_NO', 'ENVIRONMENT', 'ENDPOINT_CODE', 'STATUS',
                    'RESPONSE_CODE', 'RESPONSE_CSV', 'ERROR_CODE', 'STARTED_AT', 'FINISHED_AT'])) {
                    throw new Error(unavailable);
                }
            }
        }
    }

    function badge(value) {
        const type = ['PASS', 'ACCEPTED'].includes(value) ? 'pass'
            : ['FAIL', 'REJECTED', 'INVALID', 'DEAD_LETTER'].includes(value) ? 'fail'
            : ['ACCEPTED_WITH_ERRORS', 'REVIEW', 'UNCERTAIN'].includes(value) ? 'attention' : '';
        return '<span class="badge ' + type + '">' + esc(value) + '</span>';
    }

    const fact = (label, value, asBadge = false) => '<dl><dt>' + esc(label) + '</dt><dd>'
        + (asBadge ? badge(value) : '<code>' + esc(value) + '</code>') + '</dd></dl>';
    const issues = (items, title) => items.length ? '<div class="message warning"><strong>' + esc(title)
        + '</strong><ul>' + items.map(item => '<li><code>' + esc(item) + '</code></li>').join('') + '</ul></div>' : '';
    const table = (headers, rows) => '<div class="table-scroll"><table><thead><tr>'
        + headers.map(text => '<th scope="col">' + esc(text) + '</th>').join('')
        + '</tr></thead><tbody>' + rows.join('') + '</tbody></table></div>';
    const cell = value => '<td><code>' + esc(value) + '</code></td>';

    function render(data) {
        const invoice = data.invoice;
        const chain = data.chain;
        const head = chain.head;
        let html = '<section class="panel"><h2>Factura</h2><div class="facts">'
            + fact('Número de factura', invoice.NUM_VISIBLE) + fact('UUID', invoice.UUID_FACTURA)
            + fact('Estat de la factura', invoice.ESTAT_FACTURA, true)
            + fact('Estat de cobrament', invoice.ESTAT_COBRAMENT, true)
            + fact('Resum AEAT de la factura', invoice.ESTAT_AEAT, true)
            + fact('Consulta feta', data.queried_at) + fact('Traça de la consulta', data.audit_event_uuid)
            + '</div></section>';
        html += '<section class="panel"><h2>Comprovació local de la cadena</h2><div class="facts">'
            + fact('Resultat en l’abast consultat', chain.status, true)
            + fact('Últim ordre fiscal de la cadena', head?.LAST_FISCAL_ORDER ?? null)
            + fact('Hash del cap de cadena', head?.LAST_HASH ?? null)
            + '</div><p class="muted">L’abast cobreix aquesta factura i els registres veïns de la cadena global. '
            + 'No és una verificació de tota la cadena ni una confirmació de recepció de l’AEAT.</p>'
            + issues(chain.issues, 'Incidències de la comprovació') + issues(data.warnings, 'Avisos de la consulta')
            + '</section>';
        if (data.records.length === 0) {
            return html + '<section class="panel"><h2>Registres fiscals</h2><p>No hi ha registres fiscals SIF associats a aquesta factura.</p></section>';
        }
        for (const record of data.records) {
            html += '<section class="panel"><div class="record-title"><h2>Registre · ordre '
                + esc(record.FISCAL_ORDER) + '</h2>' + badge(record.TIPUS_REGISTRE) + '</div><p class="muted">ID '
                + esc(record.ID) + '</p><div class="facts">'
                + fact('Resultat AEAT d’aquest registre', record.ESTAT_AEAT, true)
                + fact('Integritat del registre', record.integrity.status, true)
                + fact('Creació', record.DATE_CREATED) + fact('Enviament', record.DATE_SENT)
                + fact('Hash del payload local', record.HASH_FACT) + fact('Hash del predecessor local', record.HASH_FACT_ANT)
                + fact('Integritat del payload local', record.integrity.payload_hash, true)
                + fact('Vincle amb el predecessor local', record.integrity.previous_link, true)
                + fact('Recàlcul de la huella AEAT', record.integrity.aeat_hash, true)
                + fact('Vincle de la huella AEAT anterior', record.integrity.aeat_previous_link, true)
                + fact('Resposta individual conservada', record.response.status, true)
                + fact('CSV de la resposta', record.response.csv) + fact('Codi d’error de la resposta', record.response.error_code)
                + '</div>' + issues(record.integrity.issues, 'Incidències d’integritat del registre');
            html += '<h3>Cua de remissió</h3><p class="muted">SENT indica una tramesa processada; l’acceptació o el rebuig consta a l’estat AEAT del registre.</p>';
            html += record.queues.length ? table(['ID de cua', 'Estat de transport', 'Intents', 'Proper intent', 'Enviament', 'Codi d’error'],
                record.queues.map(queue => '<tr>' + cell(queue.ID) + '<td>' + badge(queue.STATUS) + '</td>'
                    + cell(queue.ATTEMPTS) + cell(queue.NEXT_RETRY_AT) + cell(queue.SENT_AT) + cell(queue.AEAT_ERROR_CODE) + '</tr>'))
                : '<p>No hi ha cap job de cua associat a aquest registre.</p>';
            html += '<h3>Historial d’intents</h3>';
            html += record.attempts.length ? table(['Intent', 'Número', 'Estat', 'Entorn / endpoint', 'Resposta / CSV', 'Error', 'Inici / fi'],
                record.attempts.map(attempt => '<tr>' + cell(attempt.UUID_ATTEMPT) + cell(attempt.ATTEMPT_NO)
                    + '<td>' + badge(attempt.STATUS) + '</td><td><code>' + esc(attempt.ENVIRONMENT) + '<br>' + esc(attempt.ENDPOINT_CODE)
                    + '</code></td><td><code>' + esc(attempt.RESPONSE_CODE) + '<br>' + esc(attempt.RESPONSE_CSV) + '</code></td>'
                    + cell(attempt.ERROR_CODE) + '<td><code>' + esc(attempt.STARTED_AT) + '<br>' + esc(attempt.FINISHED_AT) + '</code></td></tr>'))
                : '<p>No hi ha intents registrats per aquest registre.</p>';
            html += '</section>';
        }
        return html;
    }

    function clearResult() {
        result.hidden = true;
        result.innerHTML = '';
        errorBox.hidden = true;
        errorBox.textContent = '';
        status.textContent = '';
    }

    function cancelCurrent() {
        ++generation;
        if (controller) controller.abort();
        controller = null;
        app.setAttribute('aria-busy', 'false');
    }

    function failureMessage(httpStatus) {
        return ({
            401: 'La sessió ha caducat. Torna a iniciar sessió.',
            403: 'No tens permís o la sessió de consulta ha caducat. Torna a obrir la pàgina.',
            404: 'No s’ha trobat la factura dins l’àmbit de consulta autoritzat.',
            422: 'L’UUID de la factura no és vàlid.'
        })[httpStatus] || unavailable;
    }

    async function query(event) {
        event.preventDefault();
        cancelCurrent();
        clearResult();
        const uuid = input.value.trim().toLowerCase();
        if (!uuidPattern.test(uuid)) {
            errorBox.textContent = 'Introdueix un UUID de factura complet i vàlid.';
            errorBox.hidden = false;
            return;
        }
        const version = generation;
        const active = new AbortController();
        controller = active;
        app.setAttribute('aria-busy', 'true');
        status.textContent = 'Consultant el registre fiscal…';
        const timer = setTimeout(() => active.abort(), 20000);
        try {
            const response = await fetch('/intranet-dev/ajax/sif/sifFiscalAudit.php', {
                method: 'POST', credentials: 'same-origin', signal: active.signal,
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': app.dataset.csrf || ''},
                body: JSON.stringify({uuid_factura: uuid})
            });
            if (version !== generation) return;
            if (!response.ok) throw new Error(failureMessage(response.status));
            const payload = await response.json();
            if (version !== generation) return;
            if (!object(payload) || payload.ok !== true) throw new Error(unavailable);
            assertReport(payload.data, uuid);
            result.innerHTML = render(payload.data);
            result.hidden = false;
            status.textContent = 'Consulta completa: ' + payload.data.records.length + ' registres fiscals.';
        } catch (error) {
            if (version !== generation) return;
            clearResult();
            errorBox.textContent = error instanceof Error && [unavailable, failureMessage(401), failureMessage(403), failureMessage(404), failureMessage(422)].includes(error.message)
                ? error.message : unavailable;
            errorBox.hidden = false;
        } finally {
            clearTimeout(timer);
            if (version === generation) {
                controller = null;
                app.setAttribute('aria-busy', 'false');
            }
        }
    }

    form.addEventListener('submit', event => { void query(event); });
    document.getElementById('uc035-clear').addEventListener('click', () => {
        cancelCurrent();
        clearResult();
        input.value = '';
        input.focus();
    });
})();
