#!/usr/bin/env node
'use strict';

// Executes the REAL disabled panel JavaScript in an isolated fake DOM, with
// HTTP responses doubled. No browser, server, DB, network, secrets or SOAP.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');

const source = fs.readFileSync(
    path.join(__dirname, '..', 'js', 'sif-registres-aeat.js'), 'utf8'
);
const escapeHtml = text => String(text).replace(/[&<>"']/g, ch => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;',
    '"': '&quot;', "'": '&#39;'
}[ch]));

const baseAttempt = {
    ATTEMPT_NO: 2, ENVIRONMENT: 'preproduction',
    RELEASE_ID: null, RESPONSE_CSV: null,
    STARTED_AT: '2026-10-18 00:00:00', FINISHED_AT: null
};

const tick = () => new Promise(resolve => setImmediate(resolve));

async function scenario(name, attempts, expected, deepQueueId = '7') {
    const elements = new Map();
    const actions = [];
    const detailIds = [];
    const reconcilePayloads = [];
    let modalShown = false;

    function element(id) {
        if (!elements.has(id)) {
            const listeners = {};
            elements.set(id, {
                id, innerHTML: '', value: '', className: '',
                dataset: {}, listeners,
                classList: {add() {}, remove() {}},
                addEventListener(type, callback) {listeners[type] = callback;},
                scrollIntoView() {}
            });
        }
        return elements.get(id);
    }

    const document = {
        getElementById: element,
        querySelector(query) {
            assert.equal(query, '.mainpanel');
            return {dataset: {csrf: 'fixture-csrf'}};
        },
        createElement(tag) {
            assert.equal(tag, 'div');
            let text = '';
            return {
                set textContent(value) {text = value == null ? '' : String(value);},
                get innerHTML() {return escapeHtml(text);}
            };
        }
    };

    const responses = {
        summary: {data: {queue: {counts: {}}, open_incidents: 0}},
        list: {data: []},
        detail: {
            data: {
                queue: {ID: deepQueueId, UUID_FACTURA: 'fixture-invoice',
                    STATUS: 'REVIEW', FISCAL_ORDER: 1, ATTEMPTS: 2},
                record: {ESTAT_AEAT: 'PENDING', HASH_FACT: 'fixture-hash'},
                attempts, incidents: []
            },
            capabilities: {reconcile: true}
        },
        preflight: {
            data: {
                ready: false,
                checks: {schema_ready: true, queue_operationally_ready: false},
                required_checks: ['schema_ready', 'queue_operationally_ready'],
                queue_alerts: ['AEAT_FLOW_CONTROL_HOLD', '<img src=x onerror=alert(1)>'],
                queue_head: {
                    queue_id: '7<script>alert(1)</script>',
                    status: 'REVIEW', attempts: 2
                }
            }
        }
    };

    async function fetch(url, options) {
        assert.equal(url, '/ajax/sif/sifAeat.php');
        assert.equal(options.method, 'POST');
        assert.equal(options.credentials, 'same-origin');
        const payload = JSON.parse(options.body);
        actions.push(payload.action);
        if (payload.action === 'detail') detailIds.push(payload.queue_id);
        if (payload.action === 'reconcile') {
            reconcilePayloads.push(payload);
            return {ok: true, status: 200,
                json: async () => ({ok: true, aeat_status: 'ACCEPTED'})};
        }
        if (!Object.hasOwn(responses, payload.action)) {
            throw new Error('Unexpected mutation/network action: ' + payload.action);
        }
        return {
            ok: true, status: 200,
            json: async () => ({ok: true, ...responses[payload.action]})
        };
    }

    // Query deep linking exercises loadDetail() without bypassing the 503 PHP
    // entrypoint. No actual request is sent; fetch() above is an in-memory double.
    vm.runInNewContext(source, {
        document,
        window: {
            location: {search: '?queue_id=' + deepQueueId},
            confirm: () => {
                if (expected.simulateReconcile) return true;
                throw new Error('Unexpected reconciliation confirmation');
            }
        },
        bootstrap: {
            Modal: {
                getOrCreateInstance() {
                    return {show() {modalShown = true;}};
                }
            }
        },
        fetch, URLSearchParams, console
    }, {filename: 'sif-registres-aeat.js', timeout: 500});

    for (let i = 0; i < 5; ++i) await tick();

    if (expected.noDetail) {
        assert.equal(detailIds.length, 0, name + ': invalid link unexpectedly reached detail');
        console.log('[PASS] UC-009 prepared UI: ' + name);
        return;
    }
    assert.equal(detailIds.length, 1, name + ': expected one detail read');
    assert.equal(detailIds[0], expected.queueId || deepQueueId,
        name + ': queue ID rounded or changed before JSON POST');

    const table = element('sif-aeat-attempts').innerHTML;
    assert.equal(table.includes('sif-aeat-reconcile"'), expected.terminal,
        name + ': wrong terminal reconciliation availability');
    assert.equal(table.includes('sif-aeat-reconcile-evidence'), expected.evidence,
        name + ': wrong evidence reconciliation availability');
    if (expected.ambiguous) {
        assert.match(element('sif-aeat-alert').textContent || '', /més d’un intent/);
    }
    if (expected.invalid) {
        assert.match(element('sif-aeat-alert').textContent || '', /números d’intent AEAT invàlids/,
            name + ': missing fail-closed warning on malformed attempt number');
    }

    const clickPreflight = element('sif-aeat-preflight').listeners.click;
    assert.equal(typeof clickPreflight, 'function');
    clickPreflight();
    for (let i = 0; i < 5; ++i) await tick();
    assert.equal(modalShown, true);

    const modal = element('sif-aeat-preflight-body').innerHTML;
    assert.ok(modal.includes('AEAT_FLOW_CONTROL_HOLD'));
    assert.ok(modal.includes('Bloquejos de cua AEAT'));
    assert.ok(modal.includes('Capçal de cua'));
    assert.ok(modal.includes('&lt;img'), 'Untrusted queue-alert text must be HTML-escaped');
    assert.ok(modal.includes('&lt;script&gt;'), 'Untrusted queue ID must be HTML-escaped');
    assert.ok(!modal.includes('<img src=x'), 'No untrusted HTML in modal');
    assert.ok(!modal.includes('SIF_INTERNAL_API_SECRET'));
    assert.ok(!actions.includes('reconcile') && !actions.includes('reconcile_evidence'),
        'Preflight must not cause a fiscal reconciliation');
    if (expected.simulateReconcile) {
        const clickAttempts = element('sif-aeat-attempts').listeners.click;
        assert.equal(typeof clickAttempts, 'function');
        clickAttempts({target: {closest(selector) {
            if (selector === '.sif-aeat-reconcile-evidence') return null;
            if (selector === '.sif-aeat-reconcile') {
                return {dataset: {attempt: attempts[0].UUID_ATTEMPT}};
            }
            return null;
        }}});
        for (let i = 0; i < 10; ++i) await tick();
        assert.equal(reconcilePayloads.length, 1,
            name + ': expected exactly one in-memory reconciliation');
        assert.equal(reconcilePayloads[0].queue_id, expected.queueId || deepQueueId,
            name + ': selected BIGINT queue ID rounded during reconciliation');
        assert.equal(typeof reconcilePayloads[0].queue_id, 'string');
        assert.equal(reconcilePayloads[0].csrf_token, 'fixture-csrf');
    }
    console.log('[PASS] UC-009 prepared UI: ' + name);
}

async function main() {
    await scenario('same maximum attempt number: no reconciliation offered', [
        {...baseAttempt, UUID_ATTEMPT: 'attempt-one', STATUS: 'ACCEPTED'},
        {...baseAttempt, UUID_ATTEMPT: 'attempt-two', STATUS: 'UNCERTAIN',
            EVIDENCE_ID: 'fixture-evidence', EVIDENCE_RECONCILABLE: 1}
    ], {terminal: false, evidence: false, ambiguous: true});

    await scenario('unique terminal record can show guarded action', [
        {...baseAttempt, UUID_ATTEMPT: 'attempt-terminal', STATUS: 'ACCEPTED'}
    ], {terminal: true, evidence: false, ambiguous: false});

    await scenario('unique UNCERTAIN record can show evidence action', [
        {...baseAttempt, UUID_ATTEMPT: 'attempt-uncertain', STATUS: 'UNCERTAIN',
            EVIDENCE_ID: 'fixture-evidence', EVIDENCE_RECONCILABLE: 1}
    ], {terminal: false, evidence: true, ambiguous: false});
    // Regression: Number() used to accept exponent/decimal notation as an
    // attempt number and exposed actions that PHP rejects under lock.
    await scenario('scientific notation cannot offer terminal action', [
        {...baseAttempt, ATTEMPT_NO: '2e0', UUID_ATTEMPT: 'bad-sci', STATUS: 'ACCEPTED'}
    ], {terminal: false, evidence: false, invalid: true});
    await scenario('scientific notation in runner-up disables otherwise valid action', [
        {...baseAttempt, ATTEMPT_NO: '1e0', UUID_ATTEMPT: 'bad-runner', STATUS: 'REJECTED'},
        {...baseAttempt, ATTEMPT_NO: 2, UUID_ATTEMPT: 'newest', STATUS: 'ACCEPTED'}
    ], {terminal: false, evidence: false, invalid: true});
    await scenario('decimal notation cannot offer UNCERTAIN evidence action', [
        {...baseAttempt, ATTEMPT_NO: '2.0', UUID_ATTEMPT: 'bad-decimal', STATUS: 'UNCERTAIN',
            EVIDENCE_ID: 'fixture-evidence', EVIDENCE_RECONCILABLE: 1}
    ], {terminal: false, evidence: false, invalid: true});
    await scenario('null runner-up disables terminal action', [
        {...baseAttempt, ATTEMPT_NO: null, UUID_ATTEMPT: 'bad-null', STATUS: 'FAILED'},
        {...baseAttempt, ATTEMPT_NO: 2, UUID_ATTEMPT: 'newest', STATUS: 'ACCEPTED'}
    ], {terminal: false, evidence: false, invalid: true});
    await scenario('zero attempt number cannot offer terminal action', [
        {...baseAttempt, ATTEMPT_NO: 0, UUID_ATTEMPT: 'bad-zero', STATUS: 'ACCEPTED'}
    ], {terminal: false, evidence: false, invalid: true});
    await scenario('unsafe integer must not round into a selectable attempt', [
        {...baseAttempt, ATTEMPT_NO: '9007199254740993', UUID_ATTEMPT: 'unsafe', STATUS: 'ACCEPTED'}
    ], {terminal: false, evidence: false, invalid: true});
    await scenario('canonical leading-zero decimal remains selectable', [
        {...baseAttempt, ATTEMPT_NO: '0002', UUID_ATTEMPT: 'valid-leading-zero', STATUS: 'ACCEPTED'}
    ], {terminal: true, evidence: false, invalid: false});
    await scenario('signed BIGINT ID survives detail and selected state', [
        {...baseAttempt, UUID_ATTEMPT: 'bigint-attempt', STATUS: 'ACCEPTED'}
    ], {terminal: true, evidence: false, simulateReconcile: true}, '9007199254740993');
    await scenario('maximum signed BIGINT ID survives detail', [
        {...baseAttempt, UUID_ATTEMPT: 'maxbigint-attempt', STATUS: 'ACCEPTED'}
    ], {terminal: true, evidence: false}, '9223372036854775807');
    await scenario('leading-zero BIGINT ID is normalized without rounding', [
        {...baseAttempt, UUID_ATTEMPT: 'leadingzero-attempt', STATUS: 'ACCEPTED'}
    ], {terminal: true, evidence: false, queueId: '9007199254740993'}, '0009007199254740993');
    await scenario('scientific notation queue link is not requested', [], {
        noDetail: true
    }, '1e2');
    await scenario('out-of-range queue link is not requested', [], {
        noDetail: true
    }, '9223372036854775808');
    console.log('UC-009 prepared browser contract: 15 PASS / 0 FAIL; in-memory only');
}

main().catch(error => {
    console.error('[FAIL] UC-009 prepared browser contract: ' + error.message);
    process.exitCode = 1;
});
