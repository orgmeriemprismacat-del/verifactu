#!/usr/bin/env node
'use strict';

// Execute the real v2 workspace with a synthetic DOM, deferred fetch and real
// WebCrypto export digest. No browser, app session, network or SQL is opened.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const {webcrypto, createHash} = require('node:crypto');
const source = fs.readFileSync(path.join(__dirname, '..', 'js', 'sif-fiscal-workspace.js'), 'utf8');
const uuid = 'a1111111-b222-4333-8444-e55555555555';
const otherUuid = 'b1111111-b222-4333-8444-e55555555555';
const eventUuid = 'c1111111-b222-4333-8444-e55555555555';
const big = '9007199254740993';
let passed = 0;
const check = (condition, message) => { assert.ok(condition, message); ++passed; };
const flush = async () => { for (let i = 0; i < 8; i++) await new Promise(resolve => setImmediate(resolve)); };
// WebCrypto uses the native worker pool. Wait for the observable result rather
// than assuming a fixed number of microtask turns, including under parallel CI.
const exportResult = async h => {
    const deadline = Date.now() + 2000;
    while (!h.downloads.length && h.element('uc035-workspace-error').hidden && Date.now() < deadline) {
        await new Promise(resolve => setTimeout(resolve, 5));
    }
};
const copy = value => JSON.parse(JSON.stringify(value));
function record(id = big) {
    return {ID: id, UUID_FACTURA: uuid, NUM_VISIBLE: 'A-001', FISCAL_ORDER: big, TIPUS_REGISTRE: 'ALTA',
        HASH_FACT: 'a'.repeat(64), HASH_FACT_ANT: 'b'.repeat(64), ESTAT_AEAT: 'REJECTED',
        DATE_CREATED: '2026-10-28 10:00:00', DATE_SENT: '2026-10-28 10:00:01',
        integrity: {status: 'PASS', payload_hash: 'PASS', previous_link: 'PASS', aeat_hash: 'PASS', aeat_previous_link: 'PASS', issues: []},
        response: {status: 'RECORDED', csv: 'synthetic', error_code: 'E001'}, queues: [], attempts: []};
}
const invoice = () => ({UUID_FACTURA: uuid, NUM_VISIBLE: 'A-001', ESTAT_FACTURA: 'ISSUED', ESTAT_COBRAMENT: 'PENDING', ESTAT_AEAT: 'REJECTED'});
const chain = () => ({status: 'PASS', scope: 'PAGE_AND_GLOBAL_NEIGHBOURS', full_chain_verified: false,
    head: {LAST_FISCAL_ORDER: big, LAST_HASH: 'a'.repeat(64)}, issues: []});
const page = (next = null) => ({next_cursor: next, has_more: next !== null, limit: 25,
    anchor: {fiscal_order: big, hash: 'a'.repeat(64)}, consistency: 'FISCAL_HIGH_WATERMARK_LIVE_AEAT'});
const transportPage = items => ({items, next_cursor: null, has_more: false, limit: 25});
function data(operation) {
    const common = {contract_version: 'uc035.v2', operation, queried_at: '2026-10-28T10:00:00+01:00',
        audit_event_uuid: eventUuid, scope: {kind: 'INTERNAL'}, warnings: []};
    if (operation === 'search') return {...common, records: [record()], page: page(), criteria: {}};
    if (operation === 'history') return {...common, invoice: invoice(), records: [record()], chain: chain(), page: page(), supplemental: 'OPEN_RECORD_FOR_TRANSPORT'};
    if (operation === 'record') return {...common, invoice: invoice(), record: record(), technical: {fiscal_order: big, payload_available: true}, chain: chain(),
        queues: transportPage([{ID: big, STATUS: 'SENT', ATTEMPTS: '1', NEXT_RETRY_AT: null, SENT_AT: '2026-10-28', AEAT_ERROR_CODE: null, binding: 'BOUND'},
            {ID: '9007199254740994', STATUS: 'RETRY', ATTEMPTS: '2', NEXT_RETRY_AT: null, SENT_AT: null, AEAT_ERROR_CODE: 'OTHER', binding: 'OTHER_RECORD'}]),
        attempts: transportPage([{ID: big, UUID_ATTEMPT: eventUuid, ATTEMPT_NO: '1', ENVIRONMENT: 'test', ENDPOINT_CODE: 'AEAT_TEST', STATUS: 'REJECTED',
            RESPONSE_CODE: 'REJECTED', RESPONSE_CSV: null, ERROR_CODE: 'E001', STARTED_AT: null, FINISHED_AT: null,
            FACTURA_REGISTRE_ID: big, FISCAL_QUEUE_ID: big, binding: 'BOUND'}])};
    if (operation === 'chain') return {...common, chain: {status: 'PASS', scope: 'GLOBAL_SNAPSHOT', complete: true, full_chain_verified: true,
        record_count: '10001', head: chain().head, issues: [], warnings: [], issue_count: '0', issues_truncated: false}};
    return common;
}
function grantScope(canExport = true) {
    return {kind:'AUDITOR_GRANT',source:'UC045_059',role:'AUDITOR',projection:'UC035_REDACTED',all_invoices:false,
        grant_id:eventUuid,grant_version:'9007199254740993',invoice_uuids:[uuid],can_export:canExport,
        valid_from:'2026-10-28T00:00:00Z',valid_until:'2026-10-29T00:00:00Z',granted_by:'Manager'};
}
function granted(operation, canExport = true) {
    const value = data(operation); value.scope = grantScope(canExport);
    if (value.chain) { value.chain.scope = 'AUTHORIZED_INVOICE_AND_GLOBAL_LINKS'; value.chain.head = null; }
    return value;
}
function exported(query, reason = 'Auditoria interna') {
    const body = data(query.action);
    if (body.page) delete body.page.next_cursor;
    const metadata = {filename: 'uc035-export.json', mime: 'application/json', scope: 'SELECTED_QUERY_PAGE', criteria: copy(query),
        selection: {record_ids: (body.records || [body.record]).map(row => row.ID),
            queue_ids: (body.queues?.items || []).map(row => row.ID), attempt_ids: (body.attempts?.items || []).map(row => row.ID),
            record_page: body.page || null, queues_have_more: false, attempts_have_more: false,
            queues_after_id: null, attempts_after_id: null, query_sha256: createHash('sha256').update(JSON.stringify(query)).digest('hex')},
        reason, actor_id: 'server-reader', authorized_by: 'server-reader', authorization_basis: 'INTERNAL_READ_ROLE',
        authorization_role: 'READER', created_at: '2026-10-28T10:00:00+01:00', request_id: eventUuid};
    const content = JSON.stringify({contract_version: 'uc035.export.v1', metadata, data: body});
    return {...data('export'), export: {...metadata, content,
        sha256: createHash('sha256').update(content).digest('hex'), bytes: Buffer.byteLength(content)}};
}

function harness(search = '', settings = {}) {
    const elements = new Map(), requests = [], timers = new Map(), downloads = [], blobs = new Map();
    let timer = 0, blob = 0;
    const element = id => {
        if (!elements.has(id)) elements.set(id, {id, dataset: {csrf: 'synthetic-token'}, listeners: {}, attributes: {},
            value: id === 'uc035-page-size' ? '25' : '', innerHTML: '', textContent: '', hidden: true,
            addEventListener(type, callback) {this.listeners[type] = callback;},
            setAttribute(key, value) {this.attributes[key] = value;}, removeAttribute(key) {delete this.attributes[key];},
            focus() {this.focused = true;}, contains() {return true;}});
        return elements.get(id);
    };
    const document = {getElementById: element, body: {appendChild() {}}, createElement() {
        return {click() {downloads.push({href: this.href, filename: this.download, blob: blobs.get(this.href)});}, remove() {}};
    }};
    Object.assign(element('uc035-workspace').dataset, {accessRevision:'a'.repeat(32)}, settings);
    vm.runInNewContext(source, {document, window: {location: {search}}, URLSearchParams, AbortController,
        fetch: (url, options) => new Promise((resolve, reject) => requests.push({url, options, resolve, reject})),
        setTimeout(callback, delay) {timers.set(++timer, {callback, delay}); return timer;}, clearTimeout(id) {timers.delete(id);},
        URL: {createObjectURL(value) {const id = 'blob:synthetic-' + (++blob); blobs.set(id, value); return id;}, revokeObjectURL(id) {blobs.delete(id);}},
        Blob, TextEncoder, Uint8Array, crypto: webcrypto}, {timeout: 500, filename: 'sif-fiscal-workspace.js'});
    const submit = id => element('uc035-' + id + '-form').listeners.submit({preventDefault() {}});
    const respond = (index, value, code = 200) => requests[index].resolve({ok: code === 200, status: code, json: async () => ({ok: code === 200, data: value,access_revision:'b'.repeat(32)})});
    const click = index => {
        const button = {dataset: {uc035Command: String(index)}};
        element('uc035-workspace-result').listeners.click({target: {closest() {return button;}}});
    };
    const close = () => element('uc035-workspace-cancel').listeners.click();
    return {element, requests, timers, downloads, submit, respond, click, close};
}
const html = h => h.element('uc035-workspace-result').innerHTML;
const rejected = h => h.element('uc035-workspace-result').hidden && !h.element('uc035-workspace-error').hidden;
async function select(h, operation = 'search') {
    if (operation === 'history') h.element('uc035-history-uuid').value = uuid;
    if (operation === 'record') h.element('uc035-record-id').value = big;
    h.submit(operation); h.respond(0, data(operation)); await flush();
}

async function main() {
    {
        const h = harness(); check(h.requests.length === 0, 'No query without user selection or valid deep link');
        h.submit('search'); const request = h.requests[0];
        check(request.url === '/ajax/sif/sifFiscalAudit.php' && request.options.method === 'POST'
            && request.options.credentials === 'same-origin' && request.options.headers['X-CSRF-Token'] === 'synthetic-token', 'Fixed bridge and purpose CSRF');
        check(request.options.body === JSON.stringify({action: 'search', filters: {}, limit: 25}), 'Empty filters are a JSON object and no browser actor');
        h.respond(0, data('search')); await flush();
        check(!h.element('uc035-workspace-result').hidden && html(h).includes(big), 'Search result and BIGINT render exactly');
        check(html(h).includes('pàgina') && html(h).includes('vigents en cada consulta'), 'Page scope and live AEAT are explicit');
        check(!h.element('uc035-export-panel').hidden && h.element('uc035-workspace-result').focused, 'Authorized read exposes scoped export and focuses result');
    }
    for (const [id, value] of [['uc035-filter-uuid', 'wrong'], ['uc035-filter-record', '1e4'], ['uc035-filter-from', '2023-02-29']]) {
        const h = harness(); h.element(id).value = value; h.submit('search'); await flush();
        check(h.requests.length === 0 && h.element(id).attributes['aria-invalid'] === 'true' && h.element(id).focused, 'Invalid input is associated and focused: ' + id);
    }
    {
        const h = harness(); h.element('uc035-filter-from').value = '2026-10-02'; h.element('uc035-filter-to').value = '2026-10-01'; h.submit('search');
        check(h.requests.length === 0, 'Reversed date interval rejected');
    }
    {
        const h = harness(); h.element('uc035-filter-number').value = ' A-001 '; h.element('uc035-filter-state').value = 'REJECTED'; h.submit('search');
        check(JSON.parse(h.requests[0].options.body).filters.number === 'A-001' && JSON.parse(h.requests[0].options.body).filters.aeat_state === 'REJECTED', 'Number and individual AEAT filter forwarded');
    }
    {
        const h = harness(); h.element('uc035-history-uuid').value = uuid; h.submit('history'); const result = data('history'); result.page = page('signed.next');
        h.respond(0, result); await flush();
        check(html(h).includes('no és el conjunt complet') && html(h).includes('Obre un registre'), 'Partial history and separate transport are explicit');
        h.click(0); check(JSON.parse(h.requests[1].options.body).cursor === 'signed.next', 'Next page uses opaque server cursor');
        check(h.requests[0].options.signal.aborted === false && h.element('uc035-workspace-result').hidden, 'Previous result cleared for next page');
        const next = data('history'); h.respond(1, next); await flush();
        check(html(h).includes('Tornar a l’inici'), 'Page navigation offers restart');
        h.element('uc035-export-reason').value = 'Auditoria interna'; h.submit('export');
        check(JSON.parse(h.requests[2].options.body).query.cursor === 'signed.next', 'Export carries exact selected page');
    }
    {
        const h = harness(); await select(h, 'record');
        check(html(h).includes('OTHER_RECORD') && html(h).includes('INVALID indica vinculació') && html(h).includes('SENT no equival'), 'Transport binding and SENT meaning are explicit');
        check(html(h).includes('<caption>') && html(h).includes('tabindex="0"'), 'Wide tables have captions and keyboard scroll regions');
        check(html(h).includes('Detall tècnic autoritzat') && html(h).includes('payload_available'), 'Redacted technical object is visible');
    }
    {
        const h = harness(); h.element('uc035-record-id').value = big; h.submit('record'); const value = data('record');
        value.queues.next_cursor = 'queue.next'; value.queues.has_more = true;
        value.attempts.next_cursor = 'attempt.next'; value.attempts.has_more = true;
        h.respond(0, value); await flush();
        const index = Number(html(h).match(/data-uc035-command="(\d+)">Pàgina següent de cues/)[1]);
        h.click(index); const request = JSON.parse(h.requests[1].options.body);
        check(request.queue_cursor === 'queue.next' && !request.attempt_cursor && request.record_id === big, 'Queue pagination preserves selected record and independent attempt position');
    }
    {
        const h = harness(); h.submit('chain');
        check(h.element('uc035-workspace-status').textContent.includes('resultat complet') && h.element('uc035-workspace-result').hidden, 'Global verification reports waiting, never fake progress');
        h.respond(0, data('chain')); await flush();
        check(html(h).includes('10001') && html(h).includes('Tota la cadena llegida ha superat'), 'Completed global result renders');
        check(h.element('uc035-export-panel').hidden, 'Global verification is not accidentally exported as selected query');
    }
    {
        const h = harness(); h.submit('chain'); const value = data('chain'); value.chain.status = 'FAIL'; value.chain.full_chain_verified = false;
        value.chain.issue_count = '1000'; value.chain.issues_truncated = true; value.chain.issues = [{code: 'LINK_BROKEN', fiscal_order: big}];
        h.respond(0, value); await flush();
        check(html(h).includes('LINK_BROKEN') && html(h).includes('llista d’incidències mostrada és parcial') && !html(h).includes('ha superat la comprovació'), 'Complete global failure never becomes partial PASS');
    }
    {
        const h = harness(); h.submit('chain'); const value = data('chain');
        value.chain.complete = false; value.chain.status = 'FAIL'; value.chain.full_chain_verified = false;
        value.chain.issue_count = '1'; value.chain.issues = [{code: 'GLOBAL_RECORD_COUNT_MISMATCH', fiscal_order: null}];
        h.respond(0, value); await flush();
        check(!h.element('uc035-workspace-result').hidden && h.element('uc035-workspace-error').hidden
            && html(h).includes('GLOBAL_RECORD_COUNT_MISMATCH'), 'Incomplete corrupt-key scan preserves the backend diagnosis');
        check(html(h).includes('Comprovació global incompleta') && !html(h).includes('Comprovació acabada')
            && h.element('uc035-workspace-status').textContent === 'Comprovació global incompleta: FAIL.', 'Incomplete verification is clearly labelled without a completion or PASS claim');
    }
    for (const variant of ['head_number', 'record_id_number', 'wrong_operation', 'wrong_scope', 'unknown_version', 'bad_cursor', 'partial_global', 'complete_not_boolean']) {
        const h = harness(); const operation = ['partial_global', 'complete_not_boolean'].includes(variant) ? 'chain' : 'history';
        h.element('uc035-history-uuid').value = uuid; h.submit(operation); const value = data(operation);
        if (variant === 'head_number') value.chain.head.LAST_FISCAL_ORDER = Number(big);
        if (variant === 'record_id_number') value.records[0].ID = Number(big);
        if (variant === 'wrong_operation') value.operation = 'record';
        if (variant === 'wrong_scope') value.scope.kind = 'PUBLIC';
        if (variant === 'unknown_version') value.contract_version = 'uc035.v0';
        if (variant === 'bad_cursor') value.page.has_more = true;
        if (variant === 'partial_global') value.chain.complete = false;
        if (variant === 'complete_not_boolean') value.chain.complete = 'true';
        h.respond(0, value); await flush(); check(rejected(h), 'Response contract rejects ' + variant);
    }
    {
        const h = harness(); h.submit('search'); const value = data('search');
        value.page.anchor = {fiscal_order: '-9223372036854775808', hash: null, valid: false};
        h.respond(0, value); await flush();
        check(!h.element('uc035-workspace-result').hidden && html(h).includes('-9223372036854775808')
            && html(h).includes('Ancoratge fiscal invàlid'), 'Signed INT64 minimum anchor remains exact and explicitly invalid');
    }
    for (const [order, valid] of [['-1', true], ['-1', undefined], [-1, false], ['-9223372036854775809', false], ['9223372036854775808', false]]) {
        const h = harness(); h.submit('search'); const value = data('search');
        value.page.anchor = {fiscal_order: order, hash: null}; if (valid !== undefined) value.page.anchor.valid = valid;
        h.respond(0, value); await flush(); check(rejected(h), 'Signed invalid-anchor allowance never accepts a false validity claim, float or overflow');
    }
    {
        const h = harness(); h.submit('search'); const value = data('search'); value.records = [];
        value.page.anchor = {fiscal_order: '0', hash: null, valid: true}; h.respond(0, value); await flush();
        check(!h.element('uc035-workspace-result').hidden, 'Explicit empty valid zero anchor stays supported');
    }
    {
        const h = harness(); h.element('uc035-history-uuid').value = uuid; h.submit('history'); const value = data('history'); value.invoice.UUID_FACTURA = otherUuid;
        h.respond(0, value); await flush(); check(rejected(h), 'Wrong invoice response rejected');
    }
    {
        const h = harness(); h.element('uc035-record-id').value = big; h.submit('record'); const value = data('record'); value.record.ID = '2';
        h.respond(0, value); await flush(); check(rejected(h), 'Wrong individual record response rejected');
    }
    {
        const h = harness(); h.submit('search'); h.element('uc035-record-id').value = big; h.submit('record');
        check(h.requests[0].options.signal.aborted, 'New operation aborts pending operation');
        h.respond(1, data('record')); await flush(); h.respond(0, data('search')); await flush();
        check(html(h).includes('Detall tècnic autoritzat') && !html(h).includes('Registres trobats'), 'Late search cannot replace newer record');
    }
    {
        const h = harness(); h.submit('chain'); h.close(); h.respond(0, data('chain')); await flush();
        check(h.element('uc035-workspace-result').hidden && h.element('uc035-workspace-status').textContent.includes('cap conclusió parcial'), 'Closing discards late global result');
    }
    {
        const h = harness(); h.submit('search'); h.submit('search'); h.respond(1, data('search')); await flush(); h.requests[0].reject(new Error('PRIVATE_FAILURE')); await flush();
        check(!h.element('uc035-workspace-result').hidden && h.element('uc035-workspace-error').hidden, 'Late failure cannot erase newer result');
    }
    {
        const h = harness(); await select(h); h.submit('search'); h.respond(1, null, 409); await flush();
        check(rejected(h) && h.element('uc035-workspace-error').textContent.includes('cursor'), 'Expired cursor clears stale snapshot and offers restart');
    }
    {
        const h = harness(); h.submit('chain'); [...h.timers.values()].find(item => item.delay === 45000).callback();
        check(h.requests[0].options.signal.aborted, 'Global wait is bounded'); h.requests[0].reject(new Error('PRIVATE_TIMEOUT')); await flush();
        check(rejected(h) && !h.element('uc035-workspace-error').textContent.includes('PRIVATE_'), 'Timeout produces no partial result or private error');
    }
    {
        const h = harness(); h.element('uc035-record-id').value = big; h.submit('record'); const value = data('record');
        value.technical = {redacted: '<img onerror=alert(1)>'}; value.record.response.csv = '<script>alert(1)</script>';
        value.invoice.NUM_VISIBLE = '<svg onload=alert(1)>'; h.respond(0, value); await flush();
        check(!html(h).includes('<img') && !html(h).includes('<script') && !html(h).includes('<svg') && html(h).includes('&lt;img'), 'Technical, record and invoice fields are escaped');
    }
    {
        const h = harness(); await select(h); h.element('uc035-export-reason').value = 'Auditoria interna'; h.submit('export');
        const query = JSON.parse(h.requests[1].options.body); h.respond(1, exported(query.query)); await flush();
        await exportResult(h);
        check(h.downloads.length === 1 && h.downloads[0].filename === 'uc035-export.json', 'Audited export downloads after digest/metadata verification');
        const content = await h.downloads[0].blob.text();
        check(content === exported(query.query).export.content, 'Download bytes are exactly server-produced content');
        check(h.element('uc035-workspace-status').textContent.includes('server-reader'), 'Export authorization attribution is visible');
    }
    for (const variant of ['tamper', 'bytes', 'actor', 'basis', 'criteria', 'reason', 'filename', 'scope', 'selection']) {
        const h = harness(); await select(h); h.element('uc035-export-reason').value = 'Auditoria interna'; h.submit('export');
        const query = JSON.parse(h.requests[1].options.body); const value = exported(query.query);
        if (variant === 'tamper') value.export.content += ' ';
        if (variant === 'bytes') value.export.bytes = 1;
        if (variant === 'actor') value.export.authorized_by = 'different-actor';
        if (variant === 'basis') value.export.authorization_basis = 'BROWSER';
        if (variant === 'criteria') value.export.criteria.filters.number = 'other-invoice';
        if (variant === 'reason') value.export.reason = 'different-reason';
        if (variant === 'filename') value.export.filename = '../private.json';
        if (variant === 'scope') value.export.scope = 'ALL_RECORDS';
        if (variant === 'selection') value.export.selection.record_ids = ['999'];
        h.respond(1, value); await flush(); await exportResult(h);
        check(h.downloads.length === 0 && !h.element('uc035-workspace-error').hidden, 'Export fails closed for ' + variant);
    }
    for (const diagnosed of [false, true]) {
        const h = harness(); await select(h); h.element('uc035-export-reason').value = 'Auditoria interna'; h.submit('export');
        const query = JSON.parse(h.requests[1].options.body); const value = exported(query.query);
        const file = JSON.parse(value.export.content); file.data.records[0].ID = null;
        if (diagnosed) { file.data.records[0].integrity.status = 'FAIL'; file.data.records[0].integrity.issues = ['RECORD_ID_INVALID']; }
        file.metadata.selection.record_ids[0] = null;
        value.export.selection = copy(file.metadata.selection); value.export.content = JSON.stringify(file);
        value.export.bytes = Buffer.byteLength(value.export.content);
        value.export.sha256 = createHash('sha256').update(value.export.content).digest('hex');
        h.respond(1, value); await flush();
        await exportResult(h);
        check(diagnosed ? h.downloads.length === 1 : h.downloads.length === 0 && !h.element('uc035-workspace-error').hidden,
            'Export null record ID requires explicit integrity failure: ' + diagnosed);
    }
    {
        const h = harness(); await select(h); h.element('uc035-export-reason').value = 'Auditoria interna'; h.submit('export');
        const query = JSON.parse(h.requests[1].options.body); h.submit('chain'); h.respond(2, data('chain')); await flush();
        h.respond(1, exported(query.query)); await flush(); check(h.downloads.length === 0 && html(h).includes('Resultat de la comprovació global'), 'Late export never downloads after a new selection');
    }
    {
        const h = harness('?record_id=' + big); check(h.requests.length === 1 && JSON.parse(h.requests[0].options.body).record_id === big, 'Record deep link preserves exact ID');
        const u = harness('?uuid_factura=' + uuid); check(u.requests.length === 1 && JSON.parse(u.requests[0].options.body).uuid_factura === uuid, 'Invoice deep link uses authorized POST');
        const bad = harness('?record_id=1e3'); check(!bad.requests.length, 'Invalid deep link never requests');
        const ambiguous = harness('?record_id=1&uuid_factura=' + uuid); check(!ambiguous.requests.length, 'Ambiguous deep link rejected');
    }
    {
        const h = harness('',{canInternal:'0',bound:'1'}); h.submit('chain');
        check(h.requests.length === 0 && h.element('uc035-chain').hidden && h.element('uc035-chain-link').hidden,'Auditor-only page cannot request global verification');
        h.submit('search'); h.respond(0,granted('search',false)); await flush();
        check(html(h).includes('Accés temporal a factures seleccionades') && html(h).includes('9007199254740993'),'Grant scope, grantor and exact version render');
        check(h.element('uc035-export-panel').hidden,'READ-only temporary grant hides export controls');
        h.element('uc035-export-reason').value='Auditoria'; h.submit('export');
        check(h.requests.length===1,'A synthetic submit cannot export a READ-only grant');
    }
    {
        const h=harness('',{canInternal:'0',bound:'1'});h.element('uc035-history-uuid').value=uuid;h.submit('history');h.respond(0,granted('history'));await flush();
        check(!h.element('uc035-workspace-result').hidden&&html(h).includes('cap global no es revela'),'Scoped null head has an honest partial-chain explanation');
    }
    for(const variant of ['global_fallback','foreign_invoice','global_head','global_chain_scope','float_version','all_invoices','unknown_secret']){
        const h=harness('',{canInternal:'0',bound:'1'});h.element('uc035-history-uuid').value=uuid;h.submit('history');const value=granted('history');
        if(variant==='global_fallback')value.scope={kind:'INTERNAL'};
        if(variant==='foreign_invoice')value.scope.invoice_uuids=[otherUuid];
        if(variant==='global_head')value.chain.head=chain().head;
        if(variant==='global_chain_scope')value.chain.scope='PAGE_AND_GLOBAL_NEIGHBOURS';
        if(variant==='float_version')value.scope.grant_version=Number(big);
        if(variant==='all_invoices')value.scope.all_invoices=true;
        if(variant==='unknown_secret')value.scope.token='forbidden';
        h.respond(0,value);await flush();check(rejected(h),'Temporary scope cannot broaden or disclose: '+variant);
    }
    {
        const h=harness();h.element('uc035-access-grant').value=eventUuid;h.element('uc035-access-token').value='A'.repeat(43);h.submit('access');
        check(h.element('uc035-access-token').value===''&&h.element('uc035-workspace-result').hidden&&h.element('uc035-export-panel').hidden,'Bind immediately erases credential input and the old selection');
        const query=JSON.parse(h.requests[0].options.body);
        check(query.action==='access_bind'&&query.grant_id===eventUuid&&query.token==='A'.repeat(43)&&query.access_revision==='a'.repeat(32),'Credential and current selection nonce use the purpose-CSRF POST bridge, never a URL');
        h.respond(0,{contract_version:'uc035.access.v1',operation:'access_bind',scope:grantScope(),audit_event_uuid:eventUuid});await flush();
        check(h.element('uc035-chain').hidden&&h.element('uc035-access-status').textContent.includes('Es revalidarà'),'Bind response changes controls to live temporary scope');
        h.submit('search');check(!h.requests[1].options.body.includes('token')&&!h.requests[1].options.body.includes(eventUuid),'Subsequent reads carry neither raw credential nor grant identifier');
        h.element('uc035-access-clear').listeners.click();
        check(JSON.parse(h.requests[2].options.body).access_revision==='b'.repeat(32),'Clear uses the rotated revision from the admitted bind');
        h.respond(2,{contract_version:'uc035.access.v1',operation:'access_clear',bound:false});await flush();
        h.respond(1,granted('search'));await flush();
        check(h.element('uc035-workspace-result').hidden&&h.element('uc035-export-panel').hidden&&!h.element('uc035-chain').hidden,'Clear invalidates an older read and restores only the internal role already held');
        check(h.element('uc035-access-status').textContent.includes('no s’ha revocat'),'Clear is explained as session unlink, not revocation');
    }
    {
        const h=harness();h.element('uc035-access-grant').value=eventUuid;h.element('uc035-access-token').value='A'.repeat(42)+'B';h.submit('access');
        check(!h.requests.length&&h.element('uc035-access-token').value==='','Noncanonical base64url credential is rejected and erased before fetch');
    }
    {
        const h=harness();h.element('uc035-access-grant').value=eventUuid;h.element('uc035-access-token').value='A'.repeat(43);h.submit('access');
        h.respond(0,null,403);await flush();h.submit('chain');
        check(h.requests.length===1&&h.element('uc035-access-status').textContent.includes('no s’utilitza un abast més ampli'),'Failed bind cannot silently restore broader internal controls');
    }
    {
        const h=harness();h.element('uc035-access-grant').value=eventUuid;h.element('uc035-access-token').value='A'.repeat(43);h.submit('access');
        h.element('uc035-access-clear').listeners.click();h.respond(1,{contract_version:'uc035.access.v1',operation:'access_clear',bound:false});await flush();
        h.respond(0,{contract_version:'uc035.access.v1',operation:'access_bind',scope:grantScope(),audit_event_uuid:eventUuid});await flush();
        check(h.element('uc035-access-status').textContent.includes('desvinculada')&&!h.element('uc035-chain').hidden,'Late bind response never reopens an access cleared in this page');
    }
    if (process.argv[2]) {
        const fixtures = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
        for (const [name, fixture] of Object.entries(fixtures)) {
            const h = harness('', fixture.scope.kind === 'AUDITOR_GRANT' ? {canInternal:'0',bound:'1'} : {}); const operation = fixture.operation;
            h.element('uc035-page-size').value = String(fixture.page?.limit || fixture.queues?.limit || 25);
            if (name === 'search_next') {
                h.element('uc035-page-size').value = String(fixtures.search.page.limit);
                h.submit('search'); h.respond(0, fixtures.search); await flush(); h.click(0);
                h.respond(1, fixture); await flush();
            } else if (operation === 'export') {
                const query = fixture.export.criteria;
                h.element('uc035-page-size').value = String(query.limit);
                const selected = fixture.scope.kind === 'AUDITOR_GRANT' ? fixtures['grant_' + query.action] : fixtures[query.action];
                if (query.action === 'history') h.element('uc035-history-uuid').value = query.uuid_factura;
                if (query.action === 'record') h.element('uc035-record-id').value = query.record_id;
                h.submit(query.action); h.respond(0, selected); await flush();
                h.element('uc035-export-reason').value = fixture.export.reason;
                h.submit('export'); h.respond(1, fixture); await flush();
                await exportResult(h);
                check(h.downloads.length === 1 && await h.downloads[0].blob.text() === fixture.export.content,
                    'Actual audited SIF export downloads exactly, including Unicode bytes and metadata: ' + name);
                continue;
            } else {
                if (operation === 'history') h.element('uc035-history-uuid').value = fixture.invoice.UUID_FACTURA;
                if (operation === 'record') h.element('uc035-record-id').value = fixture.record.ID;
                if (operation === 'search' && fixture.criteria.number) h.element('uc035-filter-number').value = fixture.criteria.number;
                h.submit(operation); h.respond(0, fixture); await flush();
            }
            check(!h.element('uc035-workspace-result').hidden, 'Actual SIF workspace DTO renders: ' + name);
        }
    }
    console.log(`UC-035 workspace contract: ${passed} PASS / 0 FAIL; real UI/WebCrypto, DOM/fetch doubled, no browser/network`);
}
main().catch(error => {console.error('[FAIL] ' + error.message); process.exitCode = 1;});
