(() => {
    'use strict';

    const root = document.getElementById('uc035-workspace');
    if (!root) return;
    const el = id => document.getElementById(id);
    const output = el('uc035-workspace-result');
    const status = el('uc035-workspace-status');
    const errorBox = el('uc035-workspace-error');
    const exportPanel = el('uc035-export-panel');
    const unavailable = 'No s’ha pogut completar la consulta fiscal. Torna a començar quan el servei estigui disponible.';
    const uuidPattern = /^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
    const object = value => value !== null && typeof value === 'object' && !Array.isArray(value);
    const strings = value => Array.isArray(value) && value.every(item => typeof item === 'string');
    const scalar = value => value === null || ['string', 'number', 'boolean'].includes(typeof value);
    const decimal = (value, zero = false) => typeof value === 'string'
        && (zero ? /^(0|[1-9][0-9]*)$/ : /^[1-9][0-9]*$/).test(value)
        && value.length <= 19 && (value.length < 19 || value <= '9223372036854775807');
    const signedDecimal = value => {
        if (typeof value !== 'string' || !/^(0|-?[1-9][0-9]*)$/.test(value)) return false;
        const negative = value.startsWith('-');
        const digits = negative ? value.slice(1) : value;
        return digits.length < 19 || (digits.length === 19 && digits <= (negative ? '9223372036854775808' : '9223372036854775807'));
    };
    const cursor = value => typeof value === 'string' && value.length <= 3000 && /^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/.test(value);
    const has = (row, keys) => object(row) && keys.every(key => Object.hasOwn(row, key) && scalar(row[key]));
    const esc = value => String(value == null ? '—' : value).replace(/[&<>"']/g, ch => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[ch]));
    const fail = () => { throw new Error(unavailable); };
    const clone = value => JSON.parse(JSON.stringify(value));
    const canonical = value => JSON.stringify((function sort(item) {
        if (Array.isArray(item)) return item.map(sort);
        if (object(item)) return Object.fromEntries(Object.keys(item).sort().map(key => [key, sort(item[key])]));
        return item;
    })(value));
    const publicCriteria = value => {
        if (Array.isArray(value)) return value.map(publicCriteria);
        if (!object(value)) return value;
        return Object.fromEntries(Object.entries(value).filter(([key]) => !['cursor', 'queue_cursor', 'attempt_cursor'].includes(key))
            .map(([key, child]) => [key, key === 'filters' && Array.isArray(child) && child.length === 0 ? {} : publicCriteria(child)]));
    };
    let generation = 0;
    let controller = null;
    let selected = null;
    let commands = [];
    const canInternal = root.dataset.canInternal !== '0';
    let accessSelected = root.dataset.bound === '1';
    let activeScope = null;
    let accessRevision = root.dataset.accessRevision || '';
    const downloadUrls = new Set();

    function assertScope(scope) {
        if (!object(scope)) fail();
        if (scope.kind === 'INTERNAL') return;
        const keys = ['kind','source','role','projection','all_invoices','grant_id','grant_version','invoice_uuids',
            'can_export','valid_from','valid_until','granted_by'];
        if (scope.kind !== 'AUDITOR_GRANT' || canonical(Object.keys(scope).sort()) !== canonical(keys.sort())
            || scope.source !== 'UC045_059' || scope.projection !== 'UC035_REDACTED' || scope.all_invoices !== false
            || typeof scope.role !== 'string' || !scope.role || typeof scope.granted_by !== 'string' || !scope.granted_by
            || typeof scope.grant_id !== 'string' || !uuidPattern.test(scope.grant_id) || scope.grant_id[14] !== '4'
            || !decimal(scope.grant_version) || typeof scope.can_export !== 'boolean'
            || !Array.isArray(scope.invoice_uuids) || scope.invoice_uuids.length < 1 || scope.invoice_uuids.length > 100
            || scope.invoice_uuids.some(value => typeof value !== 'string' || !uuidPattern.test(value) || value !== value.toLowerCase())
            || new Set(scope.invoice_uuids).size !== scope.invoice_uuids.length
            || typeof scope.valid_from !== 'string' || typeof scope.valid_until !== 'string'
            || !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(scope.valid_from)
            || !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(scope.valid_until)
            || scope.valid_from >= scope.valid_until) fail();
    }

    function accessControls() {
        const restricted = accessSelected || !canInternal;
        if (el('uc035-chain')) el('uc035-chain').hidden = restricted;
        if (el('uc035-chain-link')) el('uc035-chain-link').hidden = restricted;
        exportPanel.hidden = selected === null || (activeScope?.kind === 'AUDITOR_GRANT' && !activeScope.can_export);
    }

    function assertHead(head, invalidAllowed = false) {
        if (head === null) return;
        if (!has(head, ['LAST_FISCAL_ORDER', 'LAST_HASH'])
            || !(decimal(head.LAST_FISCAL_ORDER, true) || (invalidAllowed && head.LAST_FISCAL_ORDER === null))
            || !(head.LAST_HASH === null || (typeof head.LAST_HASH === 'string' && /^[a-f0-9]{64}$/i.test(head.LAST_HASH)))) fail();
    }

    function assertChain(chain, global = false) {
        if (!object(chain) || !['PASS', 'FAIL', 'NOT_APPLICABLE'].includes(chain.status)
            || typeof chain.full_chain_verified !== 'boolean') fail();
        assertHead(chain.head, chain.status === 'FAIL');
        if (global) {
            if (chain.scope !== 'GLOBAL_SNAPSHOT' || typeof chain.complete !== 'boolean'
                || !decimal(chain.record_count, true) || !decimal(chain.issue_count, true)
                || typeof chain.issues_truncated !== 'boolean' || !strings(chain.warnings)
                || !Array.isArray(chain.issues)
                || (!chain.complete && (chain.status !== 'FAIL' || chain.full_chain_verified !== false))
                || (chain.full_chain_verified && chain.status !== 'PASS')
                || !chain.issues.every(issue => object(issue) && typeof issue.code === 'string'
                    && (issue.fiscal_order === null || decimal(issue.fiscal_order, true)))) fail();
        } else if (!['PAGE_AND_GLOBAL_NEIGHBOURS', 'RECORD_AND_GLOBAL_NEIGHBOURS', 'INVOICE_AND_GLOBAL_NEIGHBOURS', 'AUTHORIZED_INVOICE_AND_GLOBAL_LINKS'].includes(chain.scope)
            || chain.full_chain_verified !== false || !strings(chain.issues)) fail();
    }

    function assertInvoice(invoice, expected) {
        if (!has(invoice, ['UUID_FACTURA', 'NUM_VISIBLE', 'ESTAT_FACTURA', 'ESTAT_COBRAMENT', 'ESTAT_AEAT'])
            || typeof invoice.UUID_FACTURA !== 'string' || !uuidPattern.test(invoice.UUID_FACTURA)
            || (expected && invoice.UUID_FACTURA.toLowerCase() !== expected)) fail();
    }

    function assertRecord(record, expected) {
        if (!has(record, ['ID', 'FISCAL_ORDER', 'TIPUS_REGISTRE', 'HASH_FACT', 'HASH_FACT_ANT', 'ESTAT_AEAT', 'DATE_CREATED', 'DATE_SENT'])
            || !object(record.integrity) || !['PASS', 'FAIL', 'NOT_AVAILABLE'].includes(record.integrity.status)
            || !['payload_hash', 'previous_link', 'aeat_hash', 'aeat_previous_link'].every(key => ['PASS', 'FAIL', 'NOT_AVAILABLE'].includes(record.integrity[key]))
            || !strings(record.integrity.issues)
            || !has(record.response, ['status', 'csv', 'error_code'])
            || !['ABSENT', 'RECORDED', 'INVALID'].includes(record.response.status)
            || !Array.isArray(record.queues) || !Array.isArray(record.attempts)
            || !(decimal(record.ID) || (record.ID === null && record.integrity.status === 'FAIL'))
            || !(decimal(record.FISCAL_ORDER) || (record.FISCAL_ORDER === null && record.integrity.status === 'FAIL'))
            || (expected && record.ID !== expected)) fail();
    }

    function assertPage(page, transport = false) {
        if (!object(page) || typeof page.has_more !== 'boolean'
            || !(page.next_cursor === null || cursor(page.next_cursor))
            || page.has_more !== (page.next_cursor !== null)
            || !Number.isInteger(page.limit) || page.limit < 1 || page.limit > 100) fail();
        if (transport) {
            if (!Array.isArray(page.items)) fail();
        } else if (!object(page.anchor)
            || !(decimal(page.anchor.fiscal_order, true) || (page.anchor.valid === false && signedDecimal(page.anchor.fiscal_order)))
            || (Object.hasOwn(page.anchor, 'valid') && typeof page.anchor.valid !== 'boolean')
            || !(page.anchor.hash === null || (typeof page.anchor.hash === 'string' && /^[a-f0-9]{64}$/i.test(page.anchor.hash)))
            || (page.anchor.valid === true && (page.anchor.fiscal_order === '0' ? page.anchor.hash !== null : page.anchor.hash === null))
            || page.consistency !== 'FISCAL_HIGH_WATERMARK_LIVE_AEAT') fail();
    }

    function assertTransportItem(row, kind) {
        if (!object(row) || !['BOUND', 'OTHER_RECORD', 'INVALID'].includes(row.binding)
            || !(decimal(row.ID) || (row.ID === null && row.binding === 'INVALID'))) fail();
        const keys = kind === 'queues'
            ? ['STATUS', 'ATTEMPTS', 'NEXT_RETRY_AT', 'SENT_AT', 'AEAT_ERROR_CODE']
            : ['UUID_ATTEMPT', 'ATTEMPT_NO', 'ENVIRONMENT', 'ENDPOINT_CODE', 'STATUS', 'RESPONSE_CODE',
                'RESPONSE_CSV', 'ERROR_CODE', 'STARTED_AT', 'FINISHED_AT'];
        if (!has(row, keys)) fail();
        for (const key of ['FISCAL_QUEUE_ID', 'FACTURA_REGISTRE_ID']) {
            if (Object.hasOwn(row, key) && row[key] !== null && !decimal(row[key])) fail();
        }
    }

    function assertTransport(page, kind) {
        assertPage(page, true);
        for (const row of page.items) assertTransportItem(row, kind);
    }

    function assertResponse(data, query) {
        if (!object(data) || data.contract_version !== 'uc035.v2' || data.operation !== query.action
            || typeof data.queried_at !== 'string' || typeof data.audit_event_uuid !== 'string'
            || !uuidPattern.test(data.audit_event_uuid) || !object(data.scope)
            || !strings(data.warnings)) fail();
        assertScope(data.scope);
        if (data.scope.kind === 'AUDITOR_GRANT') {
            if (query.action === 'chain' || (data.chain && (data.chain.head !== null
                || data.chain.scope !== 'AUTHORIZED_INVOICE_AND_GLOBAL_LINKS' || data.chain.full_chain_verified !== false))) fail();
            if (data.invoice && !data.scope.invoice_uuids.includes(data.invoice.UUID_FACTURA)) fail();
            if (query.action === 'search' && (!Array.isArray(data.records)
                || data.records.some(row => !data.scope.invoice_uuids.includes(row.UUID_FACTURA)))) fail();
            if (query.action === 'export' && !data.scope.can_export) fail();
        } else if (accessSelected) fail();
        if (query.action === 'search' || query.action === 'history') {
            if (!Array.isArray(data.records)) fail();
            assertPage(data.page);
            for (const record of data.records) {
                assertRecord(record);
                if (query.action === 'search' && (!has(record, ['UUID_FACTURA', 'NUM_VISIBLE'])
                    || !(typeof record.UUID_FACTURA === 'string' && uuidPattern.test(record.UUID_FACTURA)))) fail();
            }
            if (query.action === 'history') {
                assertInvoice(data.invoice, query.uuid_factura); assertChain(data.chain);
                if (data.supplemental !== 'OPEN_RECORD_FOR_TRANSPORT') fail();
            } else if (!object(data.criteria) && !(Array.isArray(data.criteria) && data.criteria.length === 0)) fail();
        } else if (query.action === 'record') {
            assertInvoice(data.invoice); assertRecord(data.record, query.record_id); assertChain(data.chain);
            assertTransport(data.queues, 'queues'); assertTransport(data.attempts, 'attempts');
            if (!object(data.technical)) fail();
        } else if (query.action === 'chain') assertChain(data.chain, true);
        else if (query.action !== 'export') fail();
    }

    function badge(value) {
        const type = ['PASS', 'ACCEPTED', 'BOUND'].includes(value) ? 'pass'
            : ['FAIL', 'REJECTED', 'INVALID', 'DEAD_LETTER'].includes(value) ? 'fail'
            : ['ACCEPTED_WITH_ERRORS', 'REVIEW', 'UNCERTAIN', 'OTHER_RECORD'].includes(value) ? 'attention' : '';
        return '<span class="badge ' + type + '">' + esc(value) + '</span>';
    }
    const fact = (label, value, flagged = false) => '<dl><dt>' + esc(label) + '</dt><dd>'
        + (flagged ? badge(value) : '<code>' + esc(value) + '</code>') + '</dd></dl>';
    const cell = value => '<td><code>' + esc(value) + '</code></td>';
    const warnings = (items, title) => items.length ? '<div class="message warning"><strong>' + esc(title)
        + '</strong><ul>' + items.map(item => '<li><code>' + esc(item) + '</code></li>').join('') + '</ul></div>' : '';
    const table = (caption, headings, rows) => '<div class="table-scroll" tabindex="0" role="region" aria-label="' + esc(caption)
        + '"><table><caption>' + esc(caption) + '</caption><thead><tr>' + headings.map(heading => '<th scope="col">' + esc(heading)
            + '</th>').join('') + '</tr></thead><tbody>' + rows.join('') + '</tbody></table></div>';
    function command(label, query) {
        commands.push(clone(query));
        return '<button type="button" class="secondary" data-uc035-command="' + (commands.length - 1) + '">' + esc(label) + '</button>';
    }
    const limit = () => Number(el('uc035-page-size').value || 25);

    function invoiceHtml(invoice) {
        return '<section class="panel"><h2>Factura</h2><div class="facts">'
            + fact('Número', invoice.NUM_VISIBLE) + fact('UUID', invoice.UUID_FACTURA)
            + fact('Estat de factura', invoice.ESTAT_FACTURA, true) + fact('Estat de cobrament', invoice.ESTAT_COBRAMENT, true)
            + fact('Resum AEAT de factura', invoice.ESTAT_AEAT, true) + '</div></section>';
    }

    function chainHtml(chain, global = false) {
        let html = '<section class="panel"><h2>' + (global ? 'Resultat de la comprovació global' : 'Comprovació en l’abast consultat')
            + '</h2><div class="facts">' + fact('Integritat local', chain.status, true)
            + fact('Ordre del cap', chain.head?.LAST_FISCAL_ORDER ?? null) + fact('Hash del cap', chain.head?.LAST_HASH ?? null);
        if (global) {
            html += fact('Registres recorreguts', chain.record_count) + fact('Incidències totals', chain.issue_count)
                + (chain.complete ? '</div><p>Comprovació acabada sobre un snapshot global. '
                    : '</div><p class="message warning">Comprovació global incompleta: no s’ha pogut cobrir tot el recorregut. ')
                + (chain.full_chain_verified ? 'Tota la cadena llegida ha superat la comprovació local.' : 'No s’acredita integritat global satisfactòria.')
                + ' Aquest resultat no confirma la recepció de l’AEAT.</p>';
            html += warnings(chain.issues.map(issue => issue.code + ' · ordre ' + (issue.fiscal_order ?? 'no disponible')), 'Incidències de cadena');
            if (chain.issues_truncated) html += '<p class="message warning">La llista d’incidències mostrada és parcial; el recompte total inclou totes les detectades.</p>';
            html += warnings(chain.warnings, 'Avisos de la comprovació');
        } else {
            html += '</div><p class="muted">' + (chain.scope === 'AUTHORIZED_INVOICE_AND_GLOBAL_LINKS'
                ? 'Comprovació limitada a les factures autoritzades i els seus vincles. El cap global no es revela. '
                : 'Comprovació dels registres consultats i els predecessors globals. ')
                + 'No és una verificació de tota la cadena ni una confirmació de recepció de l’AEAT.</p>'
                + warnings(chain.issues, 'Incidències de la comprovació');
        }
        return html + '</section>';
    }

    function recordHtml(record, uuid, detailed = false) {
        let html = '<section class="panel"><h2>Registre ' + esc(record.ID) + ' · ordre ' + esc(record.FISCAL_ORDER) + '</h2>'
            + '<div class="facts">' + fact('Tipus', record.TIPUS_REGISTRE) + fact('Estat AEAT individual', record.ESTAT_AEAT, true)
            + fact('Integritat', record.integrity.status, true) + fact('Creació', record.DATE_CREATED)
            + fact('Enviament', record.DATE_SENT) + fact('Hash del payload local', record.HASH_FACT)
            + fact('Hash del predecessor local', record.HASH_FACT_ANT)
            + fact('Payload local', record.integrity.payload_hash, true) + fact('Predecessor local', record.integrity.previous_link, true)
            + fact('Recàlcul huella AEAT', record.integrity.aeat_hash, true) + fact('Vincle huella AEAT anterior', record.integrity.aeat_previous_link, true)
            + fact('Resposta conservada', record.response.status, true) + fact('CSV', record.response.csv) + fact('Error individual', record.response.error_code)
            + '</div>' + warnings(record.integrity.issues, 'Incidències del registre') + '<div class="record-actions">';
        if (decimal(record.ID)) {
            if (!detailed) html += command('Obrir registre ' + record.ID, {action: 'record', record_id: record.ID, limit: limit()});
            html += '<a href="?record_id=' + encodeURIComponent(record.ID) + '">Enllaç al registre</a>';
        }
        if (uuidPattern.test(uuid || '')) html += command('Història de la factura', {action: 'history', uuid_factura: uuid.toLowerCase(), limit: limit()})
            + '<a href="?uuid_factura=' + encodeURIComponent(uuid) + '">Enllaç a la història</a>';
        return html + '</div></section>';
    }

    function pagination(page, query, key = 'cursor', noun = 'registres') {
        let html = '<div class="pager"><p>' + (page.has_more ? 'Hi ha més ' + noun + '. Aquesta pàgina no és el conjunt complet.' : 'Final de la selecció: no hi ha més ' + noun + '.') + '</p>';
        if (page.has_more) html += command('Pàgina següent de ' + noun, {...query, [key]: page.next_cursor});
        if (query[key]) { const first = {...query}; delete first[key]; html += command('Tornar a l’inici de ' + noun, first); }
        return html + '</div>';
    }

    function transportHtml(data, query) {
        let html = '<section class="panel"><h2>Transport i intents de la factura</h2><p>Les pàgines inclouen elements de la factura per mostrar també incoherències. '
            + 'BOUND pertany al registre obert; OTHER_RECORD correspon a un altre registre; INVALID indica vinculació no fiable. SENT no equival a acceptació AEAT.</p>';
        html += data.queues.items.length ? table('Cues de la factura', ['ID', 'Vinculació', 'Estat de transport', 'Intents', 'Proper intent', 'Enviament', 'Error'],
            data.queues.items.map(row => '<tr>' + cell(row.ID) + '<td>' + badge(row.binding) + '</td><td>' + badge(row.STATUS)
                + '</td>' + cell(row.ATTEMPTS) + cell(row.NEXT_RETRY_AT) + cell(row.SENT_AT) + cell(row.AEAT_ERROR_CODE) + '</tr>'))
            : '<p>No hi ha cues en aquesta pàgina.</p>';
        html += pagination(data.queues, query, 'queue_cursor', 'cues');
        html += data.attempts.items.length ? table('Intents de la factura', ['ID / UUID', 'Vinculació', 'Registre / cua', 'Estat', 'Entorn / endpoint', 'Resposta / CSV', 'Error', 'Inici / fi'],
            data.attempts.items.map(row => '<tr><td><code>' + esc(row.ID) + '<br>' + esc(row.UUID_ATTEMPT) + '</code></td><td>' + badge(row.binding)
                + '</td><td><code>' + esc(row.FACTURA_REGISTRE_ID) + '<br>' + esc(row.FISCAL_QUEUE_ID) + '</code></td><td>' + badge(row.STATUS)
                + '</td><td><code>' + esc(row.ENVIRONMENT) + '<br>' + esc(row.ENDPOINT_CODE) + '</code></td><td><code>' + esc(row.RESPONSE_CODE)
                + '<br>' + esc(row.RESPONSE_CSV) + '</code></td>' + cell(row.ERROR_CODE) + '<td><code>' + esc(row.STARTED_AT) + '<br>' + esc(row.FINISHED_AT) + '</code></td></tr>'))
            : '<p>No hi ha intents en aquesta pàgina.</p>';
        return html + pagination(data.attempts, query, 'attempt_cursor', 'intents') + '</section>';
    }

    function render(data, query) {
        commands = [];
        let html = '<section class="panel"><h2>Consulta autoritzada</h2><div class="facts">'
            + fact('Data de consulta', data.queried_at) + fact('Event d’accés', data.audit_event_uuid)
            + fact('Abast', data.scope.kind === 'AUDITOR_GRANT' ? 'Accés temporal a factures seleccionades' : 'Operador intern autoritzat');
        if (data.scope.kind === 'AUDITOR_GRANT') html += fact('Concessió',data.scope.grant_id) + fact('Versió',data.scope.grant_version)
            + fact('Concedida per',data.scope.granted_by) + fact('Vigència fins a (UTC)',data.scope.valid_until)
            + fact('Exportació',data.scope.can_export ? 'Autoritzada' : 'No autoritzada');
        html += '</div>' + warnings(data.warnings, 'Avisos de la consulta') + '</section>';
        if (query.action === 'chain') return html + chainHtml(data.chain, true);
        if (data.invoice) html += invoiceHtml(data.invoice);
        if (data.chain) html += chainHtml(data.chain);
        if (query.action === 'search' || query.action === 'history') {
            html += '<section class="panel"><h2>' + (query.action === 'search' ? 'Registres trobats' : 'Pàgina de la història fiscal') + '</h2>'
                + '<p>' + data.records.length + ' registres en aquesta pàgina. Ancoratge fiscal: <code>' + esc(data.page.anchor.fiscal_order)
                + '</code>. Els estats AEAT són els vigents en cada consulta.</p>';
            if (data.page.anchor.valid === false) html += '<p class="message warning">Ancoratge fiscal invàlid: es mostren les dades diagnosticades sense acreditar integritat de la cadena.</p>';
            if (!data.records.length) html += '<p>No hi ha registres per als criteris d’aquesta pàgina.</p>';
            if (query.action === 'search') html += '<details><summary>Criteris aplicats</summary><pre>' + esc(JSON.stringify(data.criteria, null, 2)) + '</pre></details>';
            html += pagination(data.page, query) + '</section>';
            for (const record of data.records) {
                if (query.action === 'search') html += '<p>Número: <code>' + esc(record.NUM_VISIBLE) + '</code> · UUID: <code>' + esc(record.UUID_FACTURA) + '</code></p>';
                html += recordHtml(record, data.invoice?.UUID_FACTURA || record.UUID_FACTURA);
            }
            if (query.action === 'history') html += '<p class="muted">Obre un registre per consultar-ne les cues i els intents paginats.</p>';
        } else {
            html += recordHtml(data.record, data.invoice.UUID_FACTURA, true) + transportHtml(data, query)
                + '<section class="panel"><h2>Detall tècnic autoritzat</h2><pre>' + esc(JSON.stringify(data.technical, null, 2)) + '</pre></section>';
        }
        return html;
    }

    function cancel(clear = true) {
        ++generation;
        if (controller) controller.abort();
        controller = null;
        root.setAttribute('aria-busy', 'false');
        errorBox.hidden = true; errorBox.textContent = '';
        for (const url of downloadUrls) URL.revokeObjectURL(url);
        downloadUrls.clear();
        if (clear) {
            selected = null; activeScope = null; commands = []; output.hidden = true; output.innerHTML = ''; exportPanel.hidden = true;
        }
    }

    function message(code) {
        return ({401: 'La sessió ha caducat. Torna a iniciar sessió.',
            403: 'No tens permís, la concessió ha caducat o ha estat revocada. Comprova l’accés temporal o torna a obrir la pàgina.',
            404: 'No s’ha trobat la factura o el registre dins l’abast autoritzat.',
            409: 'El cursor ha caducat o la consulta ha canviat. Torna a començar.',
            422: 'Revisa els identificadors, les dates, els filtres i el motiu de la consulta.'})[code] || unavailable;
    }

    async function download(data, query, version) {
        const item = data.export;
        const temporary = data.scope.kind === 'AUDITOR_GRANT';
        if (!object(item) || item.mime !== 'application/json' || item.scope !== 'SELECTED_QUERY_PAGE'
            || typeof item.filename !== 'string' || !/^[a-z0-9][a-z0-9._-]{0,179}\.json$/i.test(item.filename) || item.filename.includes('..')
            || typeof item.content !== 'string' || !Number.isInteger(item.bytes) || item.bytes < 2
            || typeof item.sha256 !== 'string' || !/^[a-f0-9]{64}$/.test(item.sha256)
            || typeof item.actor_id !== 'string' || item.actor_id === ''
            || item.authorized_by !== (temporary ? data.scope.granted_by : item.actor_id)
            || item.authorization_basis !== (temporary ? 'TEMPORARY_AUDITOR_GRANT' : 'INTERNAL_READ_ROLE')
            || (temporary && (!data.scope.can_export || item.authorization_role !== data.scope.role))
            || typeof item.authorization_role !== 'string' || !item.authorization_role
            || typeof item.created_at !== 'string' || !uuidPattern.test(item.request_id || '')
            || item.reason !== query.reason || canonical(publicCriteria(item.criteria)) !== canonical(publicCriteria(query.query))) fail();
        let decoded;
        try { decoded = JSON.parse(item.content); } catch (_) { fail(); }
        if (!object(decoded) || decoded.contract_version !== 'uc035.export.v1' || !object(decoded.metadata)
            || !object(decoded.data) || decoded.data.contract_version !== 'uc035.v2'
            || decoded.data.operation !== query.query.action || canonical(decoded.data.scope) !== canonical(data.scope)
            || !object(item.selection) || !/^[a-f0-9]{64}$/.test(item.selection.query_sha256 || '')) fail();
        for (const key of ['filename', 'mime', 'scope', 'criteria', 'selection', 'reason', 'actor_id', 'authorized_by',
            'authorization_basis', 'authorization_role', 'created_at', 'request_id']) {
            if (canonical(decoded.metadata[key]) !== canonical(item[key])) fail();
        }
        const selectedRows = {
            record_ids: decoded.data.records || (decoded.data.record ? [decoded.data.record] : []),
            queue_ids: decoded.data.queues?.items || [], attempt_ids: decoded.data.attempts?.items || []
        };
        for (const [key, rows] of Object.entries(selectedRows)) {
            if (!Array.isArray(rows) || !Array.isArray(item.selection[key])
                || !item.selection[key].every(id => id === null || decimal(id))
                || canonical(rows.map(row => row.ID)) !== canonical(item.selection[key])) fail();
            for (const row of rows) {
                if (key === 'record_ids') assertRecord(row);
                else assertTransportItem(row, key === 'queue_ids' ? 'queues' : 'attempts');
            }
        }
        if (canonical(item.selection.record_page) !== canonical(decoded.data.page || null)
            || item.selection.queues_have_more !== (decoded.data.queues?.has_more || false)
            || item.selection.attempts_have_more !== (decoded.data.attempts?.has_more || false)
            || item.selection.queues_after_id !== (decoded.data.queues?.after_id ?? null)
            || item.selection.attempts_after_id !== (decoded.data.attempts?.after_id ?? null)) fail();
        const noCursors = value => !object(value) && !Array.isArray(value) ? true
            : Object.entries(value).every(([key, child]) => !['cursor', 'next_cursor', 'queue_cursor', 'attempt_cursor',
                'token','TOKEN_HASH','AUTHORIZATION_DIGEST','access','fiscal_audit_access'].includes(key) && noCursors(child));
        if (!noCursors(decoded)) fail();
        const bytes = new TextEncoder().encode(item.content);
        if (bytes.byteLength !== item.bytes) fail();
        const digest = await crypto.subtle.digest('SHA-256', bytes);
        if (version !== generation) return;
        const actual = Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
        if (actual !== item.sha256) fail();
        const url = URL.createObjectURL(new Blob([bytes], {type: 'application/json'}));
        downloadUrls.add(url);
        const link = document.createElement('a'); link.href = url; link.download = item.filename;
        document.body.appendChild(link); link.click(); link.remove();
        setTimeout(() => { URL.revokeObjectURL(url); downloadUrls.delete(url); }, 1000);
        status.textContent = 'Exportació de la pàgina seleccionada descarregada. Event ' + data.audit_event_uuid + '. Autorització: ' + item.authorized_by + ' (' + item.authorization_role + ').';
    }

    async function run(query) {
        const exporting = query.action === 'export';
        if (query.action === 'chain' && (accessSelected || !canInternal)) return;
        if (exporting && activeScope?.kind === 'AUDITOR_GRANT' && !activeScope.can_export) return;
        cancel(!exporting);
        const version = generation;
        const active = new AbortController(); controller = active;
        root.setAttribute('aria-busy', 'true');
        status.textContent = query.action === 'chain' ? 'Comprovant tota la cadena… Esperant el resultat complet.'
            : exporting ? 'Preparant l’exportació autoritzada…' : 'Consultant les dades fiscals…';
        const timer = setTimeout(() => active.abort(), 45000);
        try {
            const response = await fetch('/intranet-dev/ajax/sif/sifFiscalAudit.php', {
                method: 'POST', credentials: 'same-origin', signal: active.signal,
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': root.dataset.csrf || ''},
                body: JSON.stringify(query)
            });
            if (version !== generation) return;
            if (!response.ok) throw new Error(message(response.status));
            const envelope = await response.json();
            if (version !== generation) return;
            if (!object(envelope) || envelope.ok !== true) fail();
            assertResponse(envelope.data, query);
            if (exporting) await download(envelope.data, query, version);
            else {
                output.innerHTML = render(envelope.data, query); output.hidden = false;
                activeScope = envelope.data.scope;
                if (activeScope.kind === 'AUDITOR_GRANT') accessSelected = true;
                selected = ['search', 'history', 'record'].includes(query.action) ? clone(query) : null;
                accessControls();
                status.textContent = query.action === 'chain' ? 'Comprovació global ' + (envelope.data.chain.complete ? 'acabada' : 'incompleta') + ': ' + envelope.data.chain.status + '.'
                    : 'Pàgina consultada. Els resultats i els límits es mostren a continuació.';
                output.focus();
            }
        } catch (error) {
            if (version !== generation) return;
            if (!exporting) { output.hidden = true; output.innerHTML = ''; exportPanel.hidden = true; selected = null; }
            status.textContent = '';
            errorBox.textContent = error instanceof Error && [unavailable, ...[401, 403, 404, 409, 422].map(message)].includes(error.message)
                ? error.message : unavailable;
            errorBox.hidden = false;
        } finally {
            clearTimeout(timer);
            if (version === generation) { controller = null; root.setAttribute('aria-busy', 'false'); }
        }
    }

    async function accessCommand(query) {
        cancel();
        if (query.action === 'access_bind') accessSelected = true;
        accessControls();
        const version = generation, active = new AbortController(); controller = active;
        root.setAttribute('aria-busy','true');
        status.textContent = query.action === 'access_bind' ? 'Validant la concessió per al teu compte…' : 'Desvinculant la credencial de la sessió…';
        const timer = setTimeout(() => active.abort(),20000);
        try {
            if (!/^[a-f0-9]{32}$/.test(accessRevision)) fail();
            const response = await fetch('/intranet-dev/ajax/sif/sifFiscalAudit.php',{method:'POST',credentials:'same-origin',signal:active.signal,
                headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-Token':root.dataset.csrf || ''},body:JSON.stringify({...query,access_revision:accessRevision})});
            if (version !== generation) return;
            const body = await response.json(); if (version !== generation) return;
            if (object(body) && typeof body.access_revision === 'string' && /^[a-f0-9]{32}$/.test(body.access_revision)) {
                accessRevision = body.access_revision;
            } else if (response.ok) fail();
            if (!response.ok) throw new Error(response.status === 409
                ? 'La selecció d’accés ha canviat. Revisa l’estat, recarrega la pàgina si cal i torna a validar-la explícitament.' : message(response.status));
            if (!object(body) || body.ok !== true || !object(body.data) || body.data.contract_version !== 'uc035.access.v1'
                || body.data.operation !== query.action) fail();
            if (query.action === 'access_bind') {
                assertScope(body.data.scope);
                if (body.data.scope.kind !== 'AUDITOR_GRANT' || body.data.scope.grant_id !== query.grant_id
                    || !uuidPattern.test(body.data.audit_event_uuid || '')) fail();
                activeScope = body.data.scope;
                el('uc035-access-status').textContent = 'Accés validat per a ' + activeScope.invoice_uuids.length
                    + ' factures fins a ' + activeScope.valid_until + '. Exportació ' + (activeScope.can_export ? 'autoritzada.' : 'no autoritzada.')
                    + ' Es revalidarà en cada consulta.';
            } else {
                if (body.data.bound !== false) fail();
                accessSelected = false; activeScope = null;
                el('uc035-access-grant').value = '';
                el('uc035-access-status').textContent = 'Credencial desvinculada d’aquesta sessió. La concessió no s’ha revocat.';
            }
            status.textContent = 'Estat d’accés actualitzat. Torna a seleccionar la consulta.'; accessControls();
        } catch (error) {
            if (version !== generation) return;
            status.textContent = ''; errorBox.textContent = error instanceof Error && [unavailable,
                'La selecció d’accés ha canviat. Revisa l’estat, recarrega la pàgina si cal i torna a validar-la explícitament.',
                ...[401,403,404,409,422].map(message)].includes(error.message)
                ? error.message : unavailable;
            errorBox.hidden = false;
            if (query.action === 'access_bind') el('uc035-access-status').textContent = 'Accés sense confirmar. Torna a validar-lo o desvincula’l explícitament; no s’utilitza un abast més ampli.';
        } finally {
            clearTimeout(timer);
            if (version === generation) { controller = null; root.setAttribute('aria-busy','false'); }
        }
    }

    function invalid(field, text, keepSelection = false) {
        cancel(!keepSelection); status.textContent = ''; errorBox.textContent = text; errorBox.hidden = false;
        field.setAttribute('aria-invalid', 'true'); field.setAttribute('aria-describedby', 'uc035-workspace-error'); field.focus();
    }
    function resetValidity() {
        for (const id of ['uc035-filter-uuid', 'uc035-filter-record', 'uc035-filter-number', 'uc035-filter-from', 'uc035-filter-to',
            'uc035-history-uuid', 'uc035-record-id', 'uc035-export-reason']) {
            el(id).removeAttribute('aria-invalid');
            if (id === 'uc035-filter-from' || id === 'uc035-filter-to') el(id).setAttribute('aria-describedby', 'uc035-period-help');
            else el(id).removeAttribute('aria-describedby');
        }
    }
    function validDate(value) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
        const date = new Date(value + 'T00:00:00Z');
        return !Number.isNaN(date.valueOf()) && date.toISOString().slice(0, 10) === value;
    }
    el('uc035-search-form').addEventListener('submit', event => {
        event.preventDefault(); resetValidity(); const filters = {};
        for (const [key, id] of [['number', 'uc035-filter-number'], ['uuid_factura', 'uc035-filter-uuid'], ['record_id', 'uc035-filter-record'],
            ['from', 'uc035-filter-from'], ['to', 'uc035-filter-to'], ['aeat_state', 'uc035-filter-state']]) {
            const value = el(id).value.trim(); if (value) filters[key] = key === 'uuid_factura' ? value.toLowerCase() : value;
        }
        if (filters.uuid_factura && !uuidPattern.test(filters.uuid_factura)) return invalid(el('uc035-filter-uuid'), 'Introdueix un UUID vàlid.');
        if (filters.record_id && !decimal(filters.record_id)) return invalid(el('uc035-filter-record'), 'Introdueix un ID decimal exacte.');
        for (const key of ['from', 'to']) if (filters[key] && !validDate(filters[key])) return invalid(el('uc035-filter-' + key), 'Introdueix una data vàlida.');
        if (filters.from && filters.to && filters.from > filters.to) return invalid(el('uc035-filter-to'), 'La data final ha de ser igual o posterior a la inicial.');
        void run({action: 'search', filters, limit: limit()});
    });
    el('uc035-history-form').addEventListener('submit', event => {
        event.preventDefault(); resetValidity(); const uuid = el('uc035-history-uuid').value.trim().toLowerCase();
        if (!uuidPattern.test(uuid)) return invalid(el('uc035-history-uuid'), 'Introdueix un UUID de factura vàlid.');
        void run({action: 'history', uuid_factura: uuid, limit: limit()});
    });
    el('uc035-record-form').addEventListener('submit', event => {
        event.preventDefault(); resetValidity(); const id = el('uc035-record-id').value.trim();
        if (!decimal(id)) return invalid(el('uc035-record-id'), 'Introdueix un ID decimal exacte.');
        void run({action: 'record', record_id: id, limit: limit()});
    });
    el('uc035-chain-form').addEventListener('submit', event => { event.preventDefault(); resetValidity(); void run({action: 'chain'}); });
    el('uc035-workspace-cancel').addEventListener('click', () => {
        cancel(); status.textContent = 'Consulta tancada. No es presenta cap conclusió parcial.'; el('uc035-filter-number').focus();
    });
    el('uc035-export-form').addEventListener('submit', event => {
        event.preventDefault(); resetValidity(); if (!selected) return;
        const reason = el('uc035-export-reason').value.trim();
        if (!reason || Array.from(reason).length > 240 || /\p{Cc}/u.test(reason)) return invalid(el('uc035-export-reason'), 'Indica un motiu d’entre 1 i 240 caràcters.', true);
        void run({action: 'export', query: clone(selected), reason});
    });
    output.addEventListener('click', event => {
        const button = event.target.closest('button[data-uc035-command]');
        if (!button || !output.contains(button)) return;
        const index = Number(button.dataset.uc035Command);
        if (Number.isInteger(index) && commands[index]) void run(clone(commands[index]));
    });
    if (el('uc035-access-form')) {
        el('uc035-access-form').addEventListener('submit',event => {
            event.preventDefault(); const grant = el('uc035-access-grant').value.trim().toLowerCase();
            const token = el('uc035-access-token').value; el('uc035-access-token').value = '';
            if (!uuidPattern.test(grant) || grant[14] !== '4') return invalid(el('uc035-access-grant'),'Introdueix l’identificador UUID v4 de la concessió.');
            if (!/^[A-Za-z0-9_-]{42}[AEIMQUYcgkosw048]$/.test(token)) return invalid(el('uc035-access-token'),'Introdueix la credencial exacta de 43 caràcters.');
            void accessCommand({action:'access_bind',grant_id:grant,token});
        });
        el('uc035-access-clear').addEventListener('click',() => {
            el('uc035-access-token').value = ''; void accessCommand({action:'access_clear'});
        });
    }
    accessControls();
    if (typeof window.addEventListener === 'function') window.addEventListener('pagehide',() => {
        cancel(); if (el('uc035-access-token')) el('uc035-access-token').value = '';
    });
    const params = new URLSearchParams(window.location.search);
    const linkedUuid = params.get('uuid_factura'), linkedRecord = params.get('record_id');
    if (linkedUuid && linkedRecord) invalid(el('uc035-history-uuid'), 'L’enllaç ha d’identificar una factura o un registre, sense combinar-los.');
    else if (linkedUuid) {
        el('uc035-history-uuid').value = linkedUuid;
        if (uuidPattern.test(linkedUuid)) void run({action: 'history', uuid_factura: linkedUuid.toLowerCase(), limit: limit()});
        else invalid(el('uc035-history-uuid'), 'L’UUID de l’enllaç no és vàlid.');
    } else if (linkedRecord) {
        el('uc035-record-id').value = linkedRecord;
        if (decimal(linkedRecord)) void run({action: 'record', record_id: linkedRecord, limit: limit()});
        else invalid(el('uc035-record-id'), 'L’ID de registre de l’enllaç no és vàlid.');
    }
})();
