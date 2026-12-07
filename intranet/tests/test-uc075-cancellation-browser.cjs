'use strict';

// Executes the complete browser source with a small DOM/HTTP double. No browser,
// cookies, SIF endpoint or fiscal mutation is used by this contract test.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../public/js/uc075-registre-anullacio.js'), 'utf8');
class Element {
    constructor() { this.hidden = false; this.disabled = false; this.checked = false; this.value = ''; this.textContent = ''; this.listeners = {}; this.children = []; this.values = {}; }
    addEventListener(name, fn) { this.listeners[name] = fn; }
    append(...nodes) { this.children.push(...nodes); }
    replaceChildren(...nodes) { this.children = nodes; }
    set innerHTML(value) { throw new Error('Unsafe innerHTML rendering'); }
}
const flush = async () => { await new Promise(resolve => setImmediate(resolve)); await new Promise(resolve => setImmediate(resolve)); };
function harness(workspace, approve = true, execute = true) {
    const ids = ['uc075', 'uc075-prepare', 'uc075-import', 'uc075-review', 'uc075-status', 'uc075-summary',
        'uc075-approve', 'uc075-execute', 'uc075-reset', 'uc075-confirmed', 'uc075-refresh', 'uc075-handoff', 'uc075-handoff-value'];
    const nodes = Object.fromEntries(ids.map(id => [id, new Element()]));
    nodes.uc075.dataset = {csrf: 'a'.repeat(64), canApprove: approve ? '1' : '0', canExecute: execute ? '1' : '0'};
    nodes.uc075.querySelectorAll = () => ['uc075-approve', 'uc075-execute', 'uc075-reset', 'uc075-refresh'].map(id => nodes[id]);
    const calls = [];
    const responses = [{ok: true, workspace}];
    const fetch = async (url, options) => {
        calls.push({url, options, body: JSON.parse(options.body)});
        const value = responses.shift();
        if (value instanceof Error) throw value;
        if (typeof value === 'function') return value();
        return {json: async () => value};
    };
    class FormDataDouble {
        constructor(form) { this.entries = Object.entries(form.values); }
        [Symbol.iterator]() { return this.entries[Symbol.iterator](); }
        get(key) { return this.entries.find(([name]) => name === key)?.[1] ?? null; }
    }
    vm.runInNewContext(source, {document: {getElementById: id => nodes[id], createElement: () => new Element()}, fetch,
        FormData: FormDataDouble, JSON, Object, String, Boolean});
    return {nodes, calls, responses, click: id => nodes[id].listeners.click(),
        submit: id => nodes[id].listeners.submit({preventDefault() {}})};
}
const prepared = {state: 'PREPARED', operation_id: 'b'.repeat(32), actor_id: 'approver',
    uuid_factura: '00000000-0000-4000-8000-000000000075', input: {reason: 'TEST', reference: 'UC075:' + 'b'.repeat(32), cancellation_mode: 'NORMAL'},
    approval_request_id: 'uc075.' + 'b'.repeat(32), approval_evidence: {legal_basis: 'Legal basis synthetic', business_facts: '<img src=x onerror=alert(1)>'}};
(async () => {
    let passed = 0;
    const pass = name => { ++passed; process.stdout.write('[PASS] ' + name + '\n'); };
    let h = harness(null); await flush();
    assert.equal(h.calls[0].body.action, 'status');
    assert.equal(h.calls[0].options.method, 'POST');
    assert.equal(h.calls[0].options.headers['X-CSRF-Token'], 'a'.repeat(64));
    assert.equal(h.calls[0].options.redirect, 'error'); pass('initial status uses same-origin POST/CSRF without redirects');
    h = harness(prepared); await flush();
    assert.equal(h.nodes['uc075-prepare'].hidden, true);
    assert.equal(h.nodes['uc075-approve'].hidden, false);
    const approvalPacket = JSON.parse(h.nodes['uc075-handoff-value'].value);
    assert.equal(approvalPacket.stage, 'approval');
    assert.equal(approvalPacket.approval_request_id, prepared.approval_request_id);
    assert.deepEqual(approvalPacket.approval_evidence, prepared.approval_evidence);
    pass('prepared approval exports original business ID and evidence');
    assert(h.nodes['uc075-summary'].children.some(node => node.textContent === prepared.approval_evidence.business_facts));
    pass('untrusted evidence is rendered as text, never HTML');
    h = harness({...prepared, state: 'APPROVAL_UNKNOWN'}); await flush();
    assert.equal(h.nodes['uc075-reset'].hidden, true);
    h.nodes['uc075-confirmed'].checked = true;
    h.responses.push({ok: false, workspace: {...prepared, state: 'APPROVAL_UNKNOWN'}});
    h.click('uc075-approve'); await flush();
    assert.equal(h.calls[1].body.operation_id, prepared.operation_id);
    assert.equal(h.calls[1].body.action, 'approve');
    assert.equal(Object.hasOwn(h.calls[1].body, 'input'), false);
    pass('uncertain approval replays the stored operation and cannot reset');
    h = harness(null, false, true); await flush();
    assert.equal(h.nodes['uc075-prepare'].hidden, true);
    assert.equal(h.nodes['uc075-import'].hidden, false);
    const packet = {stage: 'execution', uuid_factura: prepared.uuid_factura,
        classification_event_uuid: '00000000-0000-4000-8000-000000000074'};
    h.nodes['uc075-import'].values = {handoff: JSON.stringify(packet)};
    const authoritative = {...prepared, state: 'READY_FOR_EXECUTION', classification_event_uuid: packet.classification_event_uuid,
        approved_review_verified: true, approved_by: 'canonical-approver'};
    h.responses.push({ok: true, workspace: authoritative});
    h.submit('uc075-import'); await flush();
    assert.deepEqual(h.calls[1].body.handoff, packet);
    assert.equal(h.nodes['uc075-approve'].hidden, true);
    assert.equal(h.nodes['uc075-execute'].hidden, false);
    assert(h.nodes['uc075-summary'].children.some(node => node.textContent === 'canonical-approver'));
    assert.equal(Object.hasOwn(JSON.parse(h.nodes['uc075-handoff-value'].value), 'input'), false);
    pass('execution-only actor imports identity and reviews server-approved facts before execution');
    h.responses.push({ok: true, workspace: authoritative});
    h.click('uc075-refresh'); await flush();
    assert.equal(h.calls[2].body.action, 'refresh');
    assert.equal(h.calls[2].body.operation_id, prepared.operation_id);
    pass('refresh queries the known approval separately from fiscal execution');
    h = harness({...authoritative, approved_review_verified: false}, false, true); await flush();
    assert.equal(h.nodes['uc075-execute'].hidden, true);
    assert.equal(h.nodes['uc075-reset'].hidden, true);
    pass('missing authoritative review hides execution and cannot discard an approved operation');
    h = harness({...prepared, state: 'QUEUED', result: {fiscal_order: 75}, classification_event_uuid: packet.classification_event_uuid}); await flush();
    assert.equal(h.nodes['uc075-execute'].hidden, true);
    assert(h.nodes['uc075-status'].textContent.includes('no acredita'));
    pass('queued result is not presented as AEAT acceptance');
    h = harness({...authoritative, state: 'REQUIRES_REVIEW', result: {fiscal_order: 75, delivery_status: 'SENT', aeat_status: 'REJECTED'}}); await flush();
    assert.equal(h.nodes['uc075-execute'].hidden, true);
    assert(h.nodes['uc075-summary'].children.some(node => node.textContent === 'SENT'));
    assert(h.nodes['uc075-summary'].children.some(node => node.textContent === 'REJECTED'));
    assert(!h.nodes['uc075-status'].textContent.includes('acceptada'));
    pass('delivery and AEAT rejection are shown as separate states');
    h = harness(prepared); await flush();
    let finish;
    h.responses.push(() => new Promise(resolve => { finish = () => resolve({json: async () => ({ok: false, workspace: {...prepared, state: 'APPROVAL_UNKNOWN'}})}); }));
    h.nodes['uc075-confirmed'].checked = true;
    h.click('uc075-approve'); h.click('uc075-approve');
    assert.equal(h.calls.length, 2);
    finish(); await flush();
    pass('concurrent browser clicks send one command');
    h = harness(prepared); await flush();
    h.responses.push(new Error('synthetic network timeout'));
    h.nodes['uc075-confirmed'].checked = true; h.click('uc075-approve'); await flush();
    assert(h.nodes['uc075-status'].textContent.includes('Consulta'));
    assert.equal(h.calls[1].body.operation_id, prepared.operation_id);
    pass('network failure preserves the known operation instead of generating a reference');
    process.stdout.write(`UC-075 browser contract: ${passed} PASS / 0 FAIL (Node VM, DOM/HTTP doubles)\n`);
})().catch(error => { process.stderr.write(error.stack + '\n'); process.exitCode = 1; });
