'use strict';

// Complete browser source in a DOM/HTTP/storage double. No real browser/session,
// SIF database or AEAT transport is involved.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../js/uc030-revisio-capcal.js'), 'utf8');
const actorContext = 'b'.repeat(64), storageKey = 'uc030_head_review:' + actorContext;
const attempt = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const commandId = 'd0000000-0000-4000-8000-000000000001';
class Element {
    constructor() { this.value = ''; this.textContent = ''; this.disabled = false; this.hidden = false;
        this.checked = false; this.listeners = {}; this.children = []; }
    addEventListener(name, callback) { this.listeners[name] = callback; }
    append(...elements) { this.children.push(...elements); }
    replaceChildren(...elements) { this.children = elements; }
    set innerHTML(value) { throw new Error('Unsafe HTML insertion'); }
}
const response = value => ({ok: true, text: async () => JSON.stringify(value)});
const flush = async () => { for (let i = 0; i < 4; i++) await new Promise(resolve => setImmediate(resolve)); };
const review = {invoice_uuid: '00000000-0000-4000-8000-000000000001',
    predecessor: {record_id: 10, fiscal_order: 1, record_type: 'ALTA', record_hash: 'a'.repeat(64)},
    successor: {record_id: 11, fiscal_order: 2, record_type: 'ANULACIO', record_hash: 'b'.repeat(64)},
    approval_event_uuid: '00000000-0000-4000-8000-000000000074',
    execution_event_uuid: '00000000-0000-4000-8000-000000000075',
    evidence_id: '20261028T120000Z-' + 'c'.repeat(24), response_sha256: 'd'.repeat(64),
    source_environment: 'test', submission_environment: 'preproduction', historical_release_id: null};
const observation = {physical_head_id: 10, effective_head_id: 10, effective_head_status: 'DEAD_LETTER',
    flow_control_hold: false, observation_only: true, legacy_preflight_uses_physical_head: false,
    preflight_uses_effective_head: true, scheduling_contract: 'UC030_UC031_TERMINAL_V1'};
const preview = {ok: true, state: 'READY_FOR_REVIEW', head_queue_id: 10, successor_queue_id: 20,
    attempt_uuid: attempt, proof_fingerprint: 'f'.repeat(64), review, queue_observation: observation};
const command = {action: 'confirm', head_queue_id: 10, successor_queue_id: 20, attempt_uuid: attempt,
    command_id: commandId, expected_fingerprint: preview.proof_fingerprint, reason: 'Synthetic human reviewed continuation', confirmed: true};
const receipt = {ok: true, state: 'REVIEWED_FOR_CONTINUATION', head_queue_id: 10, successor_queue_id: 20,
    attempt_uuid: attempt, command_id: commandId, receipt_event_uuid: '00000000-0000-4000-8000-000000000030',
    idempotency_reused: false, review, queue_observation: {...observation, effective_head_id: 20, effective_head_status: 'PENDING'}};
const absent = {ok: true, state: 'NOT_REVIEWED', head_queue_id: 10, receipt_event_uuid: null};
function harness({stored, unavailable = false, responses = [], actor = actorContext} = {}) {
    const ids = ['discover', 'identities', 'head', 'successor', 'attempt', 'preview', 'status-head', 'review', 'summary',
        'reason', 'confirmed', 'confirm', 'refresh', 'reset', 'recovery', 'status'];
    const nodes = Object.fromEntries(ids.map(id => [id, new Element()]));
    const root = new Element(); root.dataset = {csrf: 'a'.repeat(64), actorContext: actor};
    const storage = stored || new Map();
    const calls = [], queued = [...responses];
    let randomCalls = 0;
    const fetch = async (url, options) => {
        const call = {url, options, body: JSON.parse(options.body)}; calls.push(call);
        const result = queued.shift();
        if (result instanceof Error) throw result;
        if (typeof result === 'function') return result(call, storage);
        if (result === undefined) throw new Error('Unexpected unprepared HTTP call');
        return response(result);
    };
    const sessionStorage = {getItem(key) { if (unavailable) throw new Error('Storage disabled'); return storage.has(key) ? storage.get(key) : null; },
        setItem(key, value) { if (unavailable) throw new Error('Storage disabled'); storage.set(key, value); },
        removeItem(key) { if (unavailable) throw new Error('Storage disabled'); storage.delete(key); }};
    vm.runInNewContext(source, {document: {getElementById: id => id === 'uc030-head-review' ? root : nodes[id.replace('uc030-', '')],
        createElement: () => new Element()}, fetch, sessionStorage, TextEncoder, AbortController, setTimeout, clearTimeout,
        crypto: {randomUUID() { ++randomCalls; return 'd0000000-0000-4000-8000-' + String(randomCalls).padStart(12, '0'); }}});
    return {nodes, calls, responses: queued, storage, randomCalls: () => randomCalls,
        click(id) { return nodes[id].listeners.click(); },
        submit() { return nodes.identities.listeners.submit({preventDefault() {}}); },
        input(id, value) { nodes[id].value = value; nodes[id].listeners.input?.(); },
        check(value = true) { nodes.confirmed.checked = value; nodes.confirmed.listeners.change(); },
        fill() { nodes.head.value = '10'; nodes.successor.value = '20'; nodes.attempt.value = attempt; nodes.reason.value = command.reason; }};
}
async function prepared(options) {
    const h = harness(options); h.fill(); h.responses.push(preview); h.submit(); await flush(); return h;
}
(async () => {
    let passed = 0;
    const pass = label => { ++passed; process.stdout.write('[PASS] ' + label + '\n'); };
    let h = harness(); await flush();
    assert.equal(h.calls.length, 0); assert.equal(h.nodes.confirm.hidden, true);
    pass('opening an empty page sends no command');

    h = harness(); h.responses.push(preview); h.click('discover'); await flush();
    assert.deepEqual(h.calls[0].body, {action: 'discover'});
    assert.equal(h.nodes.head.value, '10'); assert.equal(h.nodes.successor.value, '20');
    assert.equal(h.nodes.attempt.value, attempt); assert.equal(h.nodes.confirm.hidden, false);
    assert.equal(h.nodes.confirm.disabled, true); assert.equal(h.randomCalls(), 0);
    assert.equal(h.storage.has(storageKey), false);
    pass('discovery needs no identifiers and fills the server-proven review without creating a command');
    h.nodes.reason.value = command.reason; h.check(); h.responses.push(receipt); h.click('confirm'); await flush();
    assert.deepEqual(h.calls[1].body, command);
    pass('discovered evidence still requires explicit human confirmation and the same fingerprint');

    h = harness(); h.responses.push({...preview, review: {...review,
        predecessor: {...review.predecessor, record_type: 'SUBSANACIO'}}});
    h.click('discover'); await flush();
    assert.equal(h.nodes.confirm.hidden, false); assert.equal(h.nodes.confirm.disabled, true);
    assert(h.nodes.summary.children.some(node => node.textContent === 'SUBSANACIO · 10 · ordre 1'));
    assert.equal(h.storage.has(storageKey), false);
    pass('approved cancellation after a rejected SUBSANACIO is reviewable without authorizing another subsanation');

    for (const [reason, head, status] of [['EMPTY', null, null], ['HEAD_NOT_TERMINAL', 10, 'PENDING'],
        ['NO_APPROVED_SUCCESSOR', 10, 'DEAD_LETTER']]) {
        h = harness(); h.responses.push({ok: true, state: 'NO_REVIEWABLE_HEAD', reason_code: reason,
            head_queue_id: head, head_status: status, queue_observation: {...observation,
                physical_head_id: head, effective_head_id: head, effective_head_status: status}});
        h.click('discover'); await flush();
        assert.equal(h.nodes.confirm.hidden, true); assert.equal(h.nodes.successor.value, '');
        assert.equal(h.storage.has(storageKey), false); assert.equal(h.randomCalls(), 0);
        assert(!h.nodes.status.textContent.includes('Revisió registrada'));
        pass('discovery reports ' + reason + ' without preparing a mutation');
    }
    for (const invalid of [
        {...preview, head_queue_id: '10'},
        {...preview, queue_observation: {...observation, effective_head_id: 11}},
        {...preview, queue_observation: {...observation, legacy_preflight_uses_physical_head: true}},
        {...preview, queue_observation: {...observation, preflight_uses_effective_head: false}},
        {...preview, queue_observation: {...observation, scheduling_contract: 'UNKNOWN'}},
        {...preview, review: {...review, invoice_uuid: [review.invoice_uuid]}},
        {ok: true, state: 'NO_REVIEWABLE_HEAD', reason_code: 'UNKNOWN', head_queue_id: null,
            head_status: null, queue_observation: {...observation, effective_head_id: null, effective_head_status: null}},
        {ok: true, state: 'NO_REVIEWABLE_HEAD', reason_code: 'EMPTY', head_queue_id: 10,
            head_status: 'DEAD_LETTER', queue_observation: observation},
        {ok: true, state: 'NO_REVIEWABLE_HEAD', reason_code: 'HEAD_NOT_TERMINAL', head_queue_id: 10,
            head_status: ['PENDING'], queue_observation: {...observation, effective_head_status: 'PENDING'}},
        receipt
    ]) {
        h = harness(); h.responses.push(invalid); h.click('discover'); await flush();
        assert.equal(h.nodes.confirm.hidden, true); assert.equal(h.storage.has(storageKey), false);
    }
    pass('discovery rejects coercions, mismatched head observations, unknown reasons and unsolicited receipts');

    h = harness(); let finishDiscovery;
    h.responses.push(() => new Promise(resolve => { finishDiscovery = () => resolve(response(preview)); }));
    h.click('discover'); h.click('discover'); h.submit();
    assert.equal(h.calls.length, 1); assert.equal(h.nodes.discover.disabled, true);
    finishDiscovery(); await flush();
    pass('busy discovery cannot race another discovery or manual preview');

    h = await prepared();
    h.responses.push(() => ({ok: false, text: async () => JSON.stringify({ok: false, error: 'Conflicte de candidats'})}));
    h.click('discover'); await flush();
    assert.equal(h.nodes.confirm.hidden, true); assert.equal(h.storage.has(storageKey), false);
    assert(h.nodes.status.textContent.includes('Conflicte'));
    pass('ambiguous discovery error invalidates the old preview without creating a command');
    h = await prepared();
    assert.deepEqual(h.calls[0].body, {action: 'preview', head_queue_id: 10, successor_queue_id: 20, attempt_uuid: attempt});
    assert.equal(h.calls[0].url, '/ajax/alumnes/uc030-revisio-capcal.php');
    assert.equal(h.calls[0].options.method, 'POST'); assert.equal(h.calls[0].options.credentials, 'same-origin');
    assert.equal(h.calls[0].options.redirect, 'error'); assert.equal(h.calls[0].options.headers['X-CSRF-Token'], 'a'.repeat(64));
    assert.equal(Object.hasOwn(h.calls[0].body, 'roles'), false);
    pass('preview uses fixed same-origin POST, CSRF and server-owned identity');
    const texts = h.nodes.summary.children.map(x => x.textContent);
    assert(texts.includes(review.invoice_uuid)); assert(texts.includes(review.approval_event_uuid));
    assert(texts.includes(review.execution_event_uuid)); assert(texts.includes(review.response_sha256));
    assert(texts.includes('RECHAZO_PREVIO'));
    pass('human reviews invoice, predecessor, successor, approval and response evidence');
    h.click('confirm'); await flush(); assert.equal(h.calls.length, 1);
    h.nodes.reason.value = 'short'; h.check(); h.click('confirm'); await flush();
    assert.equal(h.calls.length, 1); assert.equal(h.storage.has(storageKey), false);
    pass('explicit checkbox and meaningful reason required before any confirm HTTP');

    h = await prepared(); h.check();
    h.responses.push((call, storage) => {
        assert.deepEqual(JSON.parse(storage.get(storageKey)), call.body);
        return response(receipt);
    });
    h.click('confirm'); await flush();
    assert.deepEqual(h.calls[1].body, command); assert.equal(h.nodes.confirm.hidden, true);
    assert(h.nodes.status.textContent.includes('no acredita enviament'));
    assert(h.nodes.recovery.value.includes(receipt.receipt_event_uuid));
    pass('command persisted before HTTP; receipt is not described as AEAT acceptance');

    h = await prepared(); h.check(); let complete;
    h.responses.push(() => new Promise(resolve => { complete = () => resolve(response(receipt)); }));
    h.click('confirm'); h.click('confirm');
    assert.equal(h.calls.length, 2); complete(); await flush(); assert.equal(h.randomCalls(), 1);
    pass('concurrent clicks send one immutable command');

    h = await prepared(); h.check(); h.responses.push(new Error('Synthetic timeout'));
    h.click('confirm'); await flush();
    assert.equal(h.nodes.reset.hidden, true); assert.equal(h.nodes.head.disabled, true);
    assert.equal(h.nodes.confirm.disabled, true); assert(h.storage.has(storageKey));
    const pendingBytes = h.storage.get(storageKey);
    h.click('discover'); await flush(); assert.equal(h.calls.length, 2);
    assert.equal(h.storage.get(storageKey), pendingBytes); assert.equal(h.nodes.discover.disabled, true);
    h.check(); h.click('confirm'); await flush(); assert.equal(h.calls.length, 2);
    pass('unknown result preserves command and forbids discovery or another confirm before readback');
    h.responses.push(absent, preview); h.click('refresh'); await flush();
    assert.deepEqual(h.calls[2].body, {action: 'status', head_queue_id: 10, command_id: commandId});
    assert.equal(h.calls[3].body.action, 'preview');
    h.nodes.reason.value = 'Attempted changed browser reason'; h.check();
    h.responses.push({...receipt, idempotency_reused: true}); h.click('confirm'); await flush();
    assert.deepEqual(h.calls[4].body, h.calls[1].body); assert.equal(h.randomCalls(), 1);
    pass('absent receipt requires fresh same-proof preview then exact replay without a new identity');
    h.click('reset'); assert.equal(h.storage.has(storageKey), false); assert.equal(h.nodes.head.disabled, false);
    pass('another operation can start only after known recorded outcome');

    const saved = new Map([[storageKey, JSON.stringify(command)]]);
    h = harness({stored: saved, responses: [{...receipt, idempotency_reused: true}]}); await flush();
    assert.equal(h.calls.length, 1); assert.equal(h.calls[0].body.action, 'status');
    assert.equal(h.calls[0].body.command_id, commandId); assert.equal(h.randomCalls(), 0);
    assert.equal(h.nodes.confirm.hidden, true);
    pass('reload recovers the original command by status, without confirmation or new UUID');

    h = harness({stored: new Map([[storageKey, JSON.stringify(command)]]),
        responses: [absent, {...preview, proof_fingerprint: 'e'.repeat(64)}]}); await flush();
    assert(h.nodes.status.textContent.includes('proves han canviat')); assert.equal(h.nodes.confirm.disabled, true);
    assert.equal(h.nodes.reset.hidden, true); assert.equal(h.randomCalls(), 0);
    pass('proof drift on recovery cannot replace or replay the old command');

    h = harness(); h.nodes.head.value = '10'; h.responses.push(receipt); h.click('status-head'); await flush();
    assert.deepEqual(h.calls[0].body, {action: 'status', head_queue_id: 10});
    assert(h.nodes.recovery.value.includes(commandId)); assert.equal(h.nodes.confirm.hidden, true);
    pass('another browser recovers receipt using only head identity');
    h = harness(); h.nodes.head.value = '10'; h.responses.push(absent); h.click('status-head'); await flush();
    assert(h.nodes.status.textContent.includes('No consta')); assert.equal(h.nodes.confirm.hidden, true);
    pass('absent readback is not presented as reviewed or ready to send');

    h = await prepared(); h.input('successor', '21');
    assert.equal(h.nodes.confirm.hidden, true); assert.equal(h.nodes.confirmed.checked, false);
    pass('editing identities invalidates the previous preview');
    for (const value of [{...preview, head_queue_id: 11}, {...preview, proof_fingerprint: 'wrong'},
        {ok: true, data: preview}, {...preview, review: undefined},
        {...preview, review: {...review, invoice_uuid: [review.invoice_uuid]}},
        {...preview, review: {...review, successor: {...review.successor, record_id: review.predecessor.record_id}}},
        {...preview, review: {...review, successor: {...review.successor, fiscal_order: review.predecessor.fiscal_order}}}]) {
        h = harness(); h.fill(); h.responses.push(value); h.submit(); await flush();
        assert.equal(h.nodes.confirm.hidden, true); assert.equal(h.storage.has(storageKey), false);
    }
    pass('wrong identity, invalid fingerprint, unknown envelope and missing review fail closed');

    h = harness(); h.fill(); h.responses.push({...preview, review: {...review, evidence_id: '<img src=x onerror=alert(1)>'}});
    h.submit(); await flush();
    assert(h.nodes.summary.children.some(x => x.textContent === '<img src=x onerror=alert(1)>'));
    pass('untrusted evidence is rendered only as text');
    h = harness(); h.fill();
    h.responses.push(() => ({ok: false, text: async () => JSON.stringify({ok: false, error: '<script>alert(1)</script>'})}));
    h.submit(); await flush(); assert.equal(h.nodes.status.textContent, '<script>alert(1)</script>');
    pass('remote errors cannot inject HTML');

    h = harness(); h.fill(); h.nodes.head.value = '9007199254740993'; h.submit(); await flush();
    assert.equal(h.calls.length, 0);
    pass('unsafe JavaScript integer cannot silently target a rounded queue ID');

    h = harness(); h.nodes.head.value = '10';
    h.responses.push({...receipt, queue_observation: {...receipt.queue_observation, flow_control_hold: true}});
    h.click('status-head'); await flush();
    assert(h.nodes.summary.children.some(x => x.textContent.includes('Actiu: la revisió no l’allibera')));
    assert(!h.nodes.status.textContent.includes('ready_to_send'));
    pass('HOLD remains visible after a receipt and no global readiness is claimed');

    h = await prepared({unavailable: true}); h.check(); h.click('confirm'); await flush();
    assert.equal(h.calls.length, 1); assert.equal(h.nodes.confirm.disabled, true);
    h.responses.push(absent); h.click('status-head'); await flush(); assert.equal(h.calls[1].body.action, 'status');
    pass('unavailable durable tab storage blocks confirmation but permits status reads');
    h = harness({stored: new Map([[storageKey, '{malformed']])}); await flush();
    assert.equal(h.calls.length, 0); assert.equal(h.nodes.confirm.disabled, true);
    pass('corrupt recovery data is not discarded to create another command');
    h = harness({stored: new Map([[storageKey, JSON.stringify(command)]]), actor: 'c'.repeat(64)}); await flush();
    assert.equal(h.calls.length, 0); assert.equal(h.nodes.head.disabled, false);
    pass('another authenticated actor does not inherit the previous actor command');

    h = harness({stored: new Map([[storageKey, JSON.stringify(command)]]), responses: [{...receipt,
        command_id: 'd0000000-0000-4000-8000-000000000002'}]}); await flush();
    assert.equal(h.nodes.confirm.disabled, true); assert.equal(h.nodes.reset.hidden, true);
    assert(h.nodes.status.textContent.includes('mateixa petició'));
    pass('readback for another command cannot acknowledge the pending operation');

    process.stdout.write(`UC030 browser contract: ${passed} PASS / 0 FAIL (Node VM; DOM/HTTP/storage doubles)\n`);
})().catch(error => { process.stderr.write(error.stack + '\n'); process.exitCode = 1; });
