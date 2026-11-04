'use strict';
// Actual browser module, small DOM and fetch doubles. No browser/HTTP/cookies.
const assert = require('node:assert/strict');
const api = require('../public/js/uc076-registre-subsanacio.js');
class Element {
    constructor() { this.hidden = false; this.disabled = false; this.checked = false; this.value = ''; this.textContent = ''; this.children = []; this.listeners = {}; this.attributes = {}; this.fields = {}; }
    addEventListener(name, fn) { this.listeners[name] = fn; }
    append(...nodes) { this.children.push(...nodes); }
    replaceChildren(...nodes) { this.children = nodes; }
    setAttribute(key, value) { this.attributes[key] = value; }
    removeAttribute(key) { delete this.attributes[key]; }
    set innerHTML(value) { throw new Error('Unsafe HTML rendering'); }
    get elements() { return {namedItem: key => this.fields[key]}; }
}
const flush = async () => { await new Promise(resolve => setImmediate(resolve)); await new Promise(resolve => setImmediate(resolve)); };
function harness(workspace, approve = true, execute = true) {
    const ids = ['uc076', ...['prepare', 'recover', 'review', 'status', 'status-reload', 'summary', 'confirmed', 'confirm-label', 'approve', 'execute', 'refresh', 'reset', 'continuation'].map(id => 'uc076-' + id)];
    const nodes = Object.fromEntries(ids.map(id => [id, new Element()]));
    nodes.uc076.dataset = {csrf: 'a'.repeat(64), canApprove: approve ? '1' : '0', canExecute: execute ? '1' : '0'};
    nodes.uc076.querySelectorAll = () => Object.values(nodes);
    const calls = [], responses = [{ok: true, workspace, continuation: {contract: 'UC076_CONTINUATION_V1'}}], listeners = {};
    const wrap = value => ({ok: value.ok, headers: {get: () => 'application/json; charset=utf-8'}, json: async () => value});
    const fetch = async (url, options) => {
        calls.push({url, options, payload: JSON.parse(options.body)});
        const value = responses.shift();
        if (value instanceof Error) throw value;
        return typeof value === 'function' ? value() : wrap(value);
    };
    const doc = {getElementById: id => nodes[id], createElement: () => new Element(), defaultView: {fetch, addEventListener: (name, fn) => { listeners[name] = fn; }}};
    const mounted = api.mount(doc);
    return {nodes, calls, responses, listeners, mounted, doc, wrap,
        click: id => nodes['uc076-' + id].listeners.click(),
        submit: id => nodes['uc076-' + id].listeners.submit({preventDefault() {}})};
}
const proposed = {operation_id: '1'.repeat(32), state: 'PROPOSED', uuid_factura: '00000000-0000-4000-8000-000000000076',
    input: {reason: 'TEST', subsanation_kind: 'SUBSANACION', detail: '<script>unsafe()</script>'},
    invoice_summary: {num_visible: 'TEST/76', total: '1.00'}, proposal_fingerprint: 'b'.repeat(64),
    approval_evidence: {legal_basis: 'Synthetic legal basis', business_facts: '<img src=x onerror=unsafe()>'}, classification_event_uuid: null, result: null};
(async () => {
    let count = 0;
    const pass = label => { count++; console.log('[PASS] ' + label); };
    let h = harness(null); await h.mounted.ready;
    assert.equal(h.calls[0].payload.action, 'status'); assert.equal(h.calls[0].options.headers['X-CSRF-Token'], 'a'.repeat(64));
    assert.equal(h.calls[0].options.credentials, 'same-origin'); assert.equal(h.calls[0].options.redirect, 'error');
    assert.equal(h.calls[0].url, '/intranet-dev/ajax/alumnes/uc076-registre-subsanacio.php');
    pass('initial load only reads session via fixed same-origin POST and CSRF');
    assert.equal(api.mount(h.doc), h.mounted); assert.equal(h.calls.length, 1); pass('mount is idempotent');
    h = harness(proposed); await h.mounted.ready;
    assert(h.nodes['uc076-summary'].children.some(n => n.textContent === proposed.approval_evidence.business_facts));
    assert(h.nodes['uc076-summary'].children.some(n => n.textContent === proposed.input.detail));
    assert.equal(h.nodes['uc076-approve'].hidden, false); assert.equal(h.nodes['uc076-approve'].disabled, true);
    pass('proposal/evidence use textContent and require explicit confirmation');
    h.click('approve'); assert.equal(h.calls.length, 1); pass('unconfirmed click cannot write');
    let finish;
    h.responses.push(() => new Promise(resolve => { finish = () => resolve(h.wrap({ok: false, workspace: {...proposed, state: 'APPROVAL_UNKNOWN'}})); }));
    h.nodes['uc076-confirmed'].checked = true; h.click('approve'); h.click('approve');
    assert.equal(h.calls.length, 2); assert.equal(h.calls[1].payload.operation_id, proposed.operation_id);
    assert.deepEqual(Object.keys(h.calls[1].payload), ['action', 'operation_id', 'confirmed']);
    finish(); await flush();
    assert.equal(h.nodes['uc076-reset'].hidden, true); assert.equal(h.nodes['uc076-confirmed'].checked, false);
    pass('double click emits one command with server workspace identity and no fiscal input');
    h = harness({...proposed, state: 'APPROVED_PENDING_EXECUTION', classification_event_uuid: 'approved-event'}); await h.mounted.ready;
    assert.equal(h.nodes['uc076-approve'].hidden, true); assert.equal(h.nodes['uc076-execute'].hidden, false);
    assert.equal(h.nodes['uc076-reset'].hidden, true); pass('approved pending operation cannot be replaced');
    h = harness(null, false, true); await h.mounted.ready;
    assert.equal(h.nodes['uc076-prepare'].hidden, true); assert.equal(h.nodes['uc076-recover'].hidden, false);
    const bundle = {contract: 'UC076_CONTINUATION_V1', stage: 'execution', uuid_factura: proposed.uuid_factura, classification_event_uuid: 'approved-event'};
    h.nodes['uc076-recover'].fields.continuation = {value: JSON.stringify(bundle)};
    h.responses.push({ok: true, workspace: {...proposed, input: undefined, business_summary: {reason: 'AUTHORITATIVE_REASON', subsanation_kind: 'SUBSANACION'},
        approved_by: 'original-approver', state: 'APPROVED_PENDING_EXECUTION', classification_event_uuid: 'approved-event'}, continuation: bundle});
    h.submit('recover'); await flush(); assert.deepEqual(h.calls[1].payload.continuation, bundle);
    assert.equal(h.nodes['uc076-execute'].hidden, false); assert.equal(h.nodes['uc076-approve'].hidden, true);
    assert(h.nodes['uc076-summary'].children.some(n => n.textContent === 'AUTHORITATIVE_REASON'));
    assert(h.nodes['uc076-summary'].children.some(n => n.textContent === 'original-approver'));
    pass('execution-only actor recovers approval without another proposal or approval');
    h = harness({...proposed, state: 'DELIVERED', classification_event_uuid: 'approved-event',
        result: {fiscal_order: 76, delivery_status: 'SENT', aeat_status: 'REJECTED', execution_event_uuid: 'executed-event'}}); await h.mounted.ready;
    const labels = h.nodes['uc076-summary'].children.map(n => n.textContent);
    assert(labels.includes('SENT')); assert(labels.includes('REJECTED')); assert(labels.includes('executed-event'));
    assert.equal(h.nodes['uc076-execute'].hidden, true); pass('delivery rejection and durable execution trace are distinct and do not offer another execution');
    h = harness(proposed); await h.mounted.ready;
    h.responses.push(new Error('lost response')); h.nodes['uc076-confirmed'].checked = true; h.click('approve'); await flush();
    assert.equal(h.calls.length, 2); assert.equal(h.nodes['uc076-approve'].disabled, true);
    assert.equal(h.nodes['uc076-status-reload'].disabled, false); assert.equal(h.nodes['uc076-continuation'].disabled, false);
    h.click('approve'); assert.equal(h.calls.length, 2); pass('lost response freezes writes and leaves continuation readable without automatic retry');
    h.responses.push({ok: true, workspace: {...proposed, state: 'APPROVAL_UNKNOWN'}, continuation: {stage: 'approval'}});
    h.click('status-reload'); await flush();
    assert.equal(h.calls[2].payload.action, 'status'); assert.equal(h.nodes['uc076-reset'].hidden, true);
    assert.equal(h.nodes['uc076-approve'].hidden, false); pass('explicit session recovery restores same uncertain operation');
    let warned = false; h.listeners.beforeunload({preventDefault() { warned = true; }});
    assert(warned); pass('uncertain operation warns before navigation');
    h = harness(null); h.nodes.uc076.dataset.selectionId = 'b'.repeat(32); h.nodes.uc076.dataset.selectedUuid = proposed.uuid_factura;
    ['uuid_factura','reason','subsanation_kind','detail','legal_basis','business_facts'].forEach(key => {
        h.nodes['uc076-prepare'].fields[key] = {value: key === 'uuid_factura' ? proposed.uuid_factura : 'Synthetic business field'};
    });
    await h.mounted.ready; h.responses.push({ok: true, workspace: proposed, continuation: {stage: 'approval'}});
    h.submit('prepare'); await flush();
    assert.equal(h.calls[1].payload.selection_id, 'b'.repeat(32)); assert.equal(h.calls[1].payload.uuid_factura, proposed.uuid_factura);
    pass('selected context accompanies prepare without changing the existing fiscal command contract');
    h = harness({...proposed, state: 'EXECUTION_UNKNOWN'}); h.nodes.uc076.dataset.selectedUuid = 'foreign'; await h.mounted.ready;
    assert(h.nodes['uc076-status'].textContent.includes('operació anterior')); assert.equal(h.nodes['uc076-reset'].hidden,true);
    pass('selected context cannot silently replace an uncertain operation of another invoice');
    console.log(`UC076 browser contract: ${count} PASS / 0 FAIL; DOM/fetch doubles, no browser or HTTP`);
})().catch(error => { console.error(error); process.exitCode = 1; });
