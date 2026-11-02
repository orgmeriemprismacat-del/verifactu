'use strict';

// Executes the unmodified production script in a small DOM/HTTP test double.
// No browser, database, network, fiscal write or external dependency is used.
// Source: PR #864, blob 9f7007fb7b5643b88cb7182b65dff4a6b196ff32.
// DOM double adapted for the current template (classList and submit buttons).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {webcrypto} = require('node:crypto');
const sourcePath = process.argv[2] || path.join(__dirname, '../public/sif/incidencies/app.js');
const source = fs.readFileSync(sourcePath, 'utf8');
const mutations = new Set(['assign', 'evidence', 'resolve', 'dismiss', 'reopen']);
const tick = () => new Promise(resolve => setImmediate(resolve));

async function fixture(options = {}) {
    class Element {
        constructor(id) {
            this.id = id;
            this.dataset = {};
            this.value = '';
            this.textContent = '';
            this.innerHTML = '';
            this.className = '';
            this.handlers = {};
            this.fields = {};
            this.resets = 0;
            this.buttons = [{disabled: false}];
            this.classList = {
                contains: name => this.className.split(' ').includes(name),
                add: name => { if (!this.classList.contains(name)) this.className += ' ' + name; },
                remove: name => { this.className = this.className.split(' ').filter(value => value !== name).join(' '); },
                toggle: (name, force) => { if (force) this.classList.add(name); else this.classList.remove(name); }
            };
        }
        addEventListener(type, fn) { this.handlers[type] = fn; }
        scrollIntoView() {}
        querySelectorAll() { return this.buttons; }
        reset() { this.resets++; this.fields = {}; }
        dispatch(type, extra = {}) {
            const event = {currentTarget: this, preventDefault() {}, ...extra};
            const result = this.handlers[type]?.(event);
            // Real DOM currentTarget is only available during synchronous dispatch.
            event.currentTarget = null;
            return result;
        }
    }
    const elements = new Map();
    const el = id => {
        if (!elements.has(id)) elements.set(id, new Element(id));
        return elements.get(id);
    };
    el('incident-app').dataset = {csrf: 'synthetic-csrf', canManage: options.readOnly ? '0' : '1',
        intranetBase: 'https://intranet-pre.prisma.cat/intranet-dev'};
    const calls = [];
    let mutationCompleted = false;
    let releaseHeldMutation = null;
    const document = {
        getElementById: el,
        createElement: () => {
            const div = new Element('escape');
            Object.defineProperty(div, 'innerHTML', {get: () => String(div.textContent)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#39;')});
            return div;
        },
        querySelector: selector => el(selector)
    };
    const crypto = options.noCrypto ? undefined : webcrypto;
    const context = {
        document, window: {crypto, location: {href: ''}}, crypto,
        Uint8Array, Error, console,
        FormData: class {
            constructor(form) { assert.ok(form, 'FormData needs a live form'); this.data = {...form.fields}; }
            get(key) { return this.data[key] ?? null; }
        },
        fetch: async (url, init) => {
            const body = JSON.parse(init.body);
            calls.push({url, ...init, payload: body});
            assert.equal(url, './actions.php');
            assert.equal(init.method, 'POST');
            assert.equal(init.credentials, 'same-origin');
            assert.equal(init.headers['X-CSRF-Token'], 'synthetic-csrf');
            const response = (json, status = 200) => ({ok: status >= 200 && status < 300, status, json: async () => json});
            if (mutations.has(body.action)) {
                if (options.holdMutation && calls.filter(call => mutations.has(call.payload.action)).length === 1) {
                    await new Promise(resolve => { releaseHeldMutation = resolve; });
                }
                if (options.networkError) throw new Error('Network unavailable');
                if (options.invalidJson) return {ok: true, status: 200, json: async () => { throw new Error('JSON'); }};
                if (options.status) return response({ok: false, error: 'Synthetic denial'}, options.status);
                if (Object.hasOwn(options, 'mutationResponse')) return response(options.mutationResponse);
                mutationCompleted = true;
                return response({ok: true, incident_id: body.incident_id, uuid_action: 'synthetic-action'});
            }
            if (mutationCompleted && options.refreshError) return response({ok: false, error: 'Read unavailable'}, 503);
            if (body.action === 'summary') return response({ok: true, summary: {open_total: 1}});
            if (body.action === 'list') return response({ok: true, incidents: []});
            if (body.action === 'view') return response({ok: true, version: Object.hasOwn(options, 'viewVersion') ? options.viewVersion : 'a'.repeat(64), incident: {ID: 7, ESTAT: 'OPEN', SEVERITY: 'MEDIUM',
                UUID_FACTURA: '11111111-1111-4111-8111-111111111111', RESOURCE_TYPE: 'FISCAL_QUEUE', RESOURCE_ID: '9'}, actions: []});
            return response({ok: true});
        }
    };
    vm.runInNewContext(source, context, {filename: sourcePath});
    await tick();
    if (!options.noSelection) {
        el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '7'}})}});
        await tick();
    }
    const submit = async (action, values = {}) => {
        const form = el(({assign: 'assign', evidence: 'evidence', resolve: 'close', dismiss: 'close', reopen: 'reopen'})[action] + '-form');
        form.fields = {assignee_id: 'synthetic-manager', severity: 'HIGH', reason_code: 'SYNTHETIC',
            details: 'Synthetic details', evidence_ref: options.missingEvidence ? '' : 'synthetic-ref',
            close_action: action, closure_criteria: 'Verified', resolution_notes: 'Synthetic notes', ...values};
        await form.dispatch('submit');
        await tick();
        return form;
    };
    return {el, calls, submit, mutationCalls: () => calls.filter(call => mutations.has(call.payload.action)),
        releaseMutation: () => { if (releaseHeldMutation) releaseHeldMutation(); }};
}

const tests = [];
const test = (name, fn) => tests.push([name, fn]);
test('every mutation carries the version displayed to the operator', async () => {
    for (const action of mutations) {
        const f = await fixture();
        await f.submit(action);
        assert.equal(f.mutationCalls()[0].payload.expected_version, 'a'.repeat(64));
    }
});
test('missing or malformed detail version prevents new mutations', async () => {
    for (const viewVersion of [undefined, null, '', 'bad-version']) {
        const f = await fixture({viewVersion});
        await f.submit('assign');
        assert.equal(f.mutationCalls().length, 0);
        assert.match(f.el('alert').textContent, /versió/);
    }
});
for (const action of mutations) {
    for (const status of [403, 409, 422, 500]) {
        test(`${action}: HTTP ${status} is visible, inputs retained, no retry`, async () => {
            const f = await fixture({status});
            const form = await f.submit(action);
            assert.equal(f.el('alert').className, 'alert error');
            assert.match(f.el('alert').textContent, /Synthetic denial/);
            if (status === 500) {
                assert.match(f.el('alert').textContent, /No es pot confirmar/);
            }
            assert.equal(form.resets, 0);
            assert.equal(form.fields.evidence_ref, 'synthetic-ref');
            assert.equal(f.mutationCalls().length, 1);
        });
    }
    test(`${action}: success stays visible after refresh`, async () => {
        const f = await fixture();
        const form = await f.submit(action);
        assert.equal(f.el('alert').className, 'alert success');
        assert.match(f.el('alert').textContent, /registrada|tancat|reoberta/);
        assert.equal(form.resets, action === 'evidence' ? 1 : 0);
        assert.equal(f.mutationCalls().length, 1);
        assert.match(f.mutationCalls()[0].payload.idempotency_key, /^PANEL\|[A-Z]+\|7\|[0-9a-f-]{36}$/);
    });
    test(`${action}: committed mutation and failed refresh are distinguished`, async () => {
        const f = await fixture({refreshError: true});
        await f.submit(action);
        assert.equal(f.el('alert').className, 'alert error');
        assert.match(f.el('alert').textContent, /(?:registrada|tancat|reoberta).*actualitzar/i);
        assert.equal(f.mutationCalls().length, 1);
    });
}
for (const [name, options] of [
    ['network', {networkError: true}], ['invalid JSON', {invalidJson: true}],
    ['missing ok', {mutationResponse: {}}], ['null', {mutationResponse: null}],
    ['array', {mutationResponse: []}], ['string ok', {mutationResponse: {ok: 'true'}}]
]) {
    test(`evidence: ${name} cannot be reported as success or reset inputs`, async () => {
        const f = await fixture(options);
        const form = await f.submit('evidence');
        assert.equal(f.el('alert').className, 'alert error');
        assert.ok(f.el('alert').textContent);
        assert.equal(form.resets, 0);
        assert.equal(f.mutationCalls().length, 1);
    });
}
// UC-081 lifecycle replay: retries must not silently become new commands.
for (const action of mutations) {
    test(`${action}: manual retry of an uncertain network outcome retains identity`, async () => {
        const f = await fixture({networkError: true});
        await f.submit(action);
        await f.submit(action);
        const requests = f.mutationCalls();
        assert.equal(requests.length, 2);
        assert.equal(requests[0].payload.idempotency_key, requests[1].payload.idempotency_key);
        assert.equal(requests[0].payload.correlation_id, requests[1].payload.correlation_id);
        assert.match(f.el('alert').textContent, /No es pot confirmar/);
    });
}
for (const [name, options] of [
    ['invalid JSON', {invalidJson: true}], ['missing ok', {mutationResponse: {}}],
    ['null JSON', {mutationResponse: null}], ['array JSON', {mutationResponse: []}],
    ['ambiguous ok', {mutationResponse: {ok: 'true'}}]
]) {
    test(`HTTP 200 ${name}: uncertain outcome retains exact request on retry`, async () => {
        const f = await fixture(options);
        await f.submit('evidence');
        await f.submit('evidence');
        const requests = f.mutationCalls();
        assert.equal(requests.length, 2);
        assert.deepEqual(requests[0].payload, requests[1].payload);
        assert.match(f.el('alert').textContent, /No es pot confirmar/);
    });
}
test('read-only actor cannot manually open an incident', async () => {
    const f = await fixture({readOnly:true});
    assert.equal(f.el('open-form').handlers.submit, undefined);
});

test('HTTP 500 preserves same idempotency key on manual retry', async () => {
    const f = await fixture({status: 500});
    await f.submit('evidence');
    await f.submit('evidence');
    const requests = f.mutationCalls();
    assert.equal(requests.length, 2);
    assert.equal(requests[0].payload.idempotency_key, requests[1].payload.idempotency_key);
});
test('HTTP 409 definitive conflict uses new identity on a future attempt', async () => {
    const f = await fixture({status: 409});
    await f.submit('evidence');
    await f.submit('evidence');
    const requests = f.mutationCalls();
    assert.equal(requests.length, 2);
    assert.notEqual(requests[0].payload.idempotency_key, requests[1].payload.idempotency_key);
});
test('changed evidence after uncertain error is a new command', async () => {
    const f = await fixture({networkError: true});
    await f.submit('evidence');
    await f.submit('evidence', {evidence_ref: 'different-evidence'});
    const requests = f.mutationCalls();
    assert.equal(requests.length, 2);
    assert.notEqual(requests[0].payload.idempotency_key, requests[1].payload.idempotency_key);
});
test('confirmed first operation and explicit second operation use distinct identities', async () => {
    const f = await fixture();
    await f.submit('evidence');
    await f.submit('evidence');
    const requests = f.mutationCalls();
    assert.equal(requests.length, 2);
    assert.notEqual(requests[0].payload.idempotency_key, requests[1].payload.idempotency_key);
});
test('in-flight double submit sends exactly one mutation', async () => {
    const f = await fixture({holdMutation: true});
    const first = f.submit('assign');
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
    f.releaseMutation();
    await first;
    assert.equal(f.mutationCalls().length, 1);
});
test('no selection means no mutation', async () => {
    const f = await fixture({noSelection: true});
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 0);
});
test('resolve requires evidence before HTTP', async () => {
    const f = await fixture({missingEvidence: true});
    await f.submit('resolve');
    assert.match(f.el('alert').textContent, /exigeix evidència/);
    assert.equal(f.mutationCalls().length, 0);
});
test('read-only actor has no mutation handlers', async () => {
    const f = await fixture({readOnly: true});
    for (const id of ['assign', 'evidence', 'close', 'reopen']) assert.equal(f.el(id + '-form').handlers.submit, undefined);
    assert.equal(f.mutationCalls().length, 0);
});
test('missing secure random generator is visible before sending', async () => {
    const f = await fixture({noCrypto: true});
    await f.submit('assign');
    assert.match(f.el('alert').textContent, /criptogràfic segur/);
    assert.equal(f.mutationCalls().length, 0);
});
test('repair links retain the configured intranet environment', async () => {
    const f = await fixture();
    assert.match(f.el('repair-links').innerHTML, /https:\/\/intranet-pre\.prisma\.cat\/intranet-dev\/alumnes-factura\.php/);
    assert.match(f.el('repair-links').innerHTML, /https:\/\/intranet-pre\.prisma\.cat\/intranet-dev\/sif-registres-aeat\.php/);
    assert.doesNotMatch(f.el('repair-links').innerHTML, /https:\/\/intranet\.prisma\.cat/);
});

(async () => {
    let failed = 0;
    for (const [name, run] of tests) {
        try { await run(); console.log(`PASS ${name}`); }
        catch (error) { failed++; console.error(`FAIL ${name}: ${error.message}`); }
    }
    console.log(`${tests.length - failed} PASS / ${failed} FAIL / ${tests.length} tests; Node ${process.version}; DOM/HTTP doubles only`);
    process.exitCode = failed ? 1 : 0;
})().catch(error => { console.error(error); process.exitCode = 1; });
