#!/usr/bin/env node
'use strict';

// Execute the full dedicated UI with a fake DOM and deferred in-memory fetch.
// No browser, live server, DB, fiscal action or external network is used.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(path.join(__dirname, '..', 'js', 'sif-registre-fiscal.js'), 'utf8');
const uuidA = 'a1111111-b222-4333-8444-e55555555555';
const uuidB = 'b1111111-b222-4333-8444-e55555555555';
let passed = 0;
const check = (value, message) => { assert.ok(value, message); ++passed; };
const tick = () => new Promise(resolve => setImmediate(resolve));
const flush = async () => { for (let i = 0; i < 4; ++i) await tick(); };

function report(uuid = uuidA) {
    const record = (order, type, aeat) => ({
        ID: String(order), FISCAL_ORDER: String(order), TIPUS_REGISTRE: type,
        HASH_FACT: 'a'.repeat(64), HASH_FACT_ANT: order === 1 ? null : 'b'.repeat(64),
        ESTAT_AEAT: aeat, DATE_CREATED: '2026-10-28 00:00:00', DATE_SENT: null,
        integrity: {status: 'PASS', payload_hash: 'PASS', previous_link: 'PASS',
            aeat_hash: 'PASS', aeat_previous_link: 'PASS', issues: []},
        response: {status: 'RECORDED', csv: null, error_code: null},
        queues: [{ID: String(9007199254740993n + BigInt(order)), STATUS: 'SENT', ATTEMPTS: '1',
            NEXT_RETRY_AT: null, SENT_AT: '2026-10-28 00:00:01', AEAT_ERROR_CODE: null}],
        attempts: [{UUID_ATTEMPT: 'c1111111-b222-4333-8444-e55555555555', ATTEMPT_NO: '1',
            ENVIRONMENT: 'test', ENDPOINT_CODE: 'AEAT_TEST', STATUS: aeat,
            RESPONSE_CODE: null, RESPONSE_CSV: null, ERROR_CODE: null,
            STARTED_AT: '2026-10-28 00:00:00', FINISHED_AT: '2026-10-28 00:00:01'}]
    });
    return {contract_version: 'uc035.v1', queried_at: '2026-10-28T00:00:02Z',
        audit_event_uuid: 'd1111111-b222-4333-8444-e55555555555',
        invoice: {UUID_FACTURA: uuid, NUM_VISIBLE: 'A-TEST', ESTAT_FACTURA: 'ISSUED', ESTAT_COBRAMENT: 'PENDING', ESTAT_AEAT: 'PENDING'},
        records: [record(1, 'ALTA', 'ACCEPTED'), record(2, 'ANULACIO', 'REJECTED'), record(3, 'SUBSANACIO', 'ACCEPTED_WITH_ERRORS')],
        chain: {status: 'PASS', scope: 'INVOICE_AND_GLOBAL_NEIGHBOURS', full_chain_verified: false,
            head: {LAST_FISCAL_ORDER: '3', LAST_HASH: 'a'.repeat(64)}, issues: []}, warnings: []};
}

function harness() {
    const elements = new Map();
    const requests = [];
    const timers = new Map();
    let timerId = 0;
    const element = id => {
        if (!elements.has(id)) elements.set(id, {
            id, dataset: {csrf: 'synthetic-csrf'}, listeners: {}, attributes: {},
            value: '', innerHTML: '', textContent: '', hidden: true,
            addEventListener(type, callback) {this.listeners[type] = callback;},
            setAttribute(name, value) {this.attributes[name] = value;}, focus() {}
        });
        return elements.get(id);
    };
    const fetch = (url, options) => new Promise((resolve, reject) => requests.push({url, options, resolve, reject}));
    vm.runInNewContext(source, {
        document: {getElementById: element}, fetch, AbortController,
        setTimeout(callback) {timers.set(++timerId, callback); return timerId;},
        clearTimeout(id) {timers.delete(id);}
    }, {filename: 'sif-registre-fiscal.js', timeout: 500});
    const submit = uuid => {
        element('uc035-invoice-uuid').value = uuid;
        element('uc035-query-form').listeners.submit({preventDefault() {}});
    };
    const respond = (index, data, httpStatus = 200) => requests[index].resolve({
        ok: httpStatus === 200, status: httpStatus, json: async () => ({ok: httpStatus === 200, data})
    });
    const close = () => element('uc035-clear').listeners.click();
    return {element, requests, timers, submit, respond, close};
}

async function main() {
    {
        const h = harness();
        h.submit('not-a-uuid'); await flush();
        check(h.requests.length === 0 && !h.element('uc035-error').hidden, 'Invalid UUID must not query');
        h.submit('a1111111-b222-c333-d444-e55555555555'); await flush();
        check(h.requests.length === 0, 'UUID version and variant match the SIF validator');
    }
    {
        const h = harness(); h.submit(uuidA.toUpperCase());
        check(h.requests.length === 1 && h.requests[0].url === '/ajax/sif/sifFiscalAudit.php', 'Only the fixed bridge is used');
        const options = h.requests[0].options;
        check(options.method === 'POST' && options.credentials === 'same-origin'
            && options.headers['X-CSRF-Token'] === 'synthetic-csrf', 'Same-origin POST carries the scoped token');
        check(options.body === JSON.stringify({uuid_factura: uuidA}), 'No action, actor or URL in browser payload');
        h.respond(0, report()); await flush();
        const html = h.element('uc035-result').innerHTML;
        check(!h.element('uc035-result').hidden && h.element('uc035-error').hidden, 'Complete report renders');
        check(['ALTA', 'ANULACIO', 'SUBSANACIO'].every(value => html.includes(value)), 'All fiscal records remain visible');
        check(html.includes('badge ">SENT') && html.includes('badge fail">REJECTED'), 'SENT is neutral; individual rejection stays visible');
        check(html.includes('9007199254740994'), 'BIGINT queue ID displayed without rounding');
        check(html.includes('payload local') && html.includes('huella AEAT'), 'Local hashes and AEAT checks are separate');
        check(html.includes('No és una verificació de tota la cadena'), 'Limited chain scope is explicit');
        check(!html.includes('<button') && !html.includes('action='), 'Read response renders no mutating action');
        check(h.element('uc035-status').textContent.includes('3 registres'), 'History count matches complete response');
    }
    {
        const h = harness(); h.submit(uuidA);
        const data = report(); data.records = []; data.chain.status = 'NOT_APPLICABLE'; data.chain.head = null;
        data.invoice.ESTAT_FACTURA = 'HISTORICAL'; data.invoice.ESTAT_AEAT = 'NO_VERIFACTU';
        h.respond(0, data); await flush();
        check(!h.element('uc035-result').hidden && h.element('uc035-result').innerHTML.includes('No hi ha registres fiscals'), 'Explicit historical no-record result is represented');
    }
    {
        const h = harness(); h.submit(uuidA);
        const data = report(); data.chain.status = 'FAIL'; data.chain.issues = ['HEAD_MISMATCH'];
        data.records[0].integrity.status = 'FAIL'; data.records[0].integrity.payload_hash = 'FAIL';
        data.records[0].integrity.issues = ['PAYLOAD_HASH_MISMATCH'];
        h.respond(0, data); await flush();
        check(h.element('uc035-result').innerHTML.includes('HEAD_MISMATCH')
            && h.element('uc035-result').innerHTML.includes('PAYLOAD_HASH_MISMATCH'), 'Integrity failures remain visible without repair actions');
    }
    {
        const h = harness(); h.submit(uuidA); h.submit(uuidB);
        check(h.requests[0].options.signal.aborted, 'New selection aborts the previous fetch');
        h.respond(1, report(uuidB)); await flush();
        h.respond(0, report(uuidA)); await flush();
        const html = h.element('uc035-result').innerHTML;
        check(html.includes(uuidB) && !html.includes(uuidA), 'Late previous response cannot replace the latest selection');
    }
    {
        const h = harness(); h.submit(uuidA); const data = report();
        data.chain.status = 'FAIL'; data.chain.issues = ['INVOICE_RECORD_INTEGRITY_FAILED'];
        data.records[0].ID = null; data.records[0].FISCAL_ORDER = null;
        data.records[0].integrity.status = 'FAIL'; data.records[0].integrity.issues = ['RECORD_ID_INVALID'];
        h.respond(0, data); await flush();
        check(!h.element('uc035-result').hidden && h.element('uc035-result').innerHTML.includes('RECORD_ID_INVALID'),
            'Sanitized invalid identifiers remain visible as integrity evidence');
    }
    {
        const h = harness(); h.submit(uuidA); const data = report();
        data.chain.status = 'FAIL'; data.chain.issues = ['INVOICE_RECORD_INTEGRITY_FAILED'];
        data.records[1].ID = data.records[0].ID;
        for (const record of data.records.slice(0, 2)) {
            record.integrity.status = 'FAIL'; record.integrity.issues = ['DUPLICATE_RECORD_ID'];
        }
        h.respond(0, data); await flush();
        check(!h.element('uc035-result').hidden && h.element('uc035-result').innerHTML.includes('DUPLICATE_RECORD_ID'),
            'Backend-diagnosed duplicate identifiers preserve both history rows');
    }
    {
        const h = harness(); h.submit(uuidA); h.close();
        h.respond(0, report()); await flush();
        check(h.element('uc035-result').hidden && h.element('uc035-result').innerHTML === '', 'Closing invalidates an in-flight read');
        check(h.element('uc035-status').textContent === '' && h.element('uc035-app').attributes['aria-busy'] === 'false', 'Closed state is not reopened by late work');
    }
    {
        const h = harness(); h.submit(uuidA); h.respond(0, report()); await flush();
        h.submit(uuidA);
        check(h.element('uc035-result').hidden && h.element('uc035-result').innerHTML === '', 'Requery immediately clears an old snapshot');
        h.respond(1, null, 503); await flush();
        check(h.element('uc035-result').hidden && !h.element('uc035-error').hidden, 'Failure cannot leave a stale fiscal result visible');
    }
    {
        const h = harness(); h.submit(uuidA); h.submit(uuidB);
        h.respond(1, report(uuidB)); await flush();
        h.requests[0].reject(new Error('PRIVATE_NETWORK_DETAILS')); await flush();
        check(!h.element('uc035-result').hidden && h.element('uc035-error').hidden, 'Stale failure cannot erase a newer success');
    }
    {
        const h = harness(); h.submit(uuidA); h.respond(0, report(uuidB)); await flush();
        check(h.element('uc035-result').hidden && !h.element('uc035-error').hidden, 'Wrong invoice response is rejected');
    }
    for (const invalid of ['schema', 'missing_records', 'unsafe_id', 'unsafe_head_order', 'whole_chain_claim']) {
        const h = harness(); h.submit(uuidA); const data = report();
        if (invalid === 'schema') data.contract_version = 'unknown';
        if (invalid === 'missing_records') delete data.records;
        if (invalid === 'unsafe_id') data.records[0].queues[0].ID = Number(9007199254740993n);
        if (invalid === 'unsafe_head_order') data.chain.head.LAST_FISCAL_ORDER = Number(9007199254740993n);
        if (invalid === 'whole_chain_claim') data.chain.full_chain_verified = true;
        h.respond(0, data); await flush();
        check(h.element('uc035-result').hidden && !h.element('uc035-error').hidden, 'Malformed or excessive response claim rejected: ' + invalid);
    }
    {
        const h = harness(); h.submit(uuidA); const data = report();
        data.invoice.NUM_VISIBLE = '<img src=x onerror=alert(1)>';
        data.records[0].response.csv = '<script>alert(1)</script>';
        data.records[0].attempts[0].RESPONSE_CSV = '<svg onload=alert(1)>';
        data.chain.issues = ['<iframe src=evil>'];
        h.respond(0, data); await flush(); const html = h.element('uc035-result').innerHTML;
        check(!html.includes('<img') && !html.includes('<script') && !html.includes('<svg') && !html.includes('<iframe'), 'Every returned value is HTML escaped');
        check(html.includes('&lt;img') && html.includes('&lt;script') && html.includes('&lt;svg'), 'Untrusted text remains visible only as text');
    }
    {
        const h = harness(); h.submit(uuidA);
        const timeout = [...h.timers.values()][0]; timeout();
        check(h.requests[0].options.signal.aborted, 'Bounded wait aborts a pending query');
        h.requests[0].reject(new Error('PRIVATE_ABORT_DETAIL')); await flush();
        check(h.element('uc035-result').hidden && !h.element('uc035-error').hidden
            && !h.element('uc035-error').textContent.includes('PRIVATE_'), 'Timed-out query fails without leaking details');
    }
    if (process.argv[2]) {
        const cases = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
        for (const data of cases) {
            const h = harness(); h.submit(data.invoice.UUID_FACTURA); h.respond(0, data); await flush();
            check(!h.element('uc035-result').hidden && h.element('uc035-error').hidden,
                'Actual PHP projector DTO renders: ' + data.chain.status);
        }
    }
    console.log(`UC-035 browser contract: ${passed} PASS / 0 FAIL; real UI source, DOM/fetch doubled, no browser/network`);
}
main().catch(error => { console.error('[FAIL] ' + error.message); process.exitCode = 1; });
