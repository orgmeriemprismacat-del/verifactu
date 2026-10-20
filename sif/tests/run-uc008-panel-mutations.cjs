'use strict';

// Executes the unmodified production script in a small DOM/HTTP test double.
// No browser, database, network, fiscal write or external dependency is used.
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
            this.classList = {add() {}, remove() {}};
        }
        addEventListener(type, fn) { this.handlers[type] = fn; }
        scrollIntoView() {}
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
        intranetBase: 'https://intranet-pre.prisma.cat', pendingScope: 'a'.repeat(32)};
    const calls = [];
    let mutationCompleted = false;
    let journalReadComplete = false;
    let lastMutation = null;
    const pendingStorage = options.storage || new Map();
    const sessionStorage = {
        get length() { if (options.storageBlocked) throw Error('blocked'); return pendingStorage.size; },
        key(index) { if (options.storageBlocked) throw Error('blocked'); return [...pendingStorage.keys()][index] ?? null; },
        getItem(key) { if (options.storageBlocked) throw Error('blocked'); return pendingStorage.get(key) ?? null; },
        setItem(key,value) { if (options.storageBlocked) throw Error('blocked'); pendingStorage.set(key,value); },
        removeItem(key) { if (options.storageBlocked) throw Error('blocked'); pendingStorage.delete(key); }
    };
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
        document, window: {crypto, location: {href: ''}}, crypto, sessionStorage,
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
                lastMutation = body;
                if (options.mutationResponder) {
                    mutationCompleted = true;
                    return options.mutationResponder(body, response);
                }
                if (options.networkError) throw new Error('Network unavailable');
                if (options.invalidJson) return {ok: true, status: 200, json: async () => { throw new Error('JSON'); }};
                if (options.status) return response({ok: false, error: 'Synthetic denial'}, options.status);
                if (Object.hasOwn(options, 'mutationResponse')) return response(options.mutationResponse);
                mutationCompleted = true;
                return response({ok: true, incident_id: body.incident_id, uuid_action: 'synthetic-action'});
            }
            if (mutationCompleted && journalReadComplete && options.refreshError)
                return response({ok: false, error: 'Read unavailable'}, 503);
            if (body.action === 'summary') return response(options.summaryResponse ??
                {ok: true, summary: {total: 1, open_total: 1, critical_open: 0, by_status: {OPEN: 1}}});
            if (body.action === 'list') return response(options.listResponse ??
                {ok: true, count: 0, incidents: []});
            if (body.action === 'view') {
                if (mutationCompleted && options.viewAfterMutationStatus) {
                    return response({ok: false, error: 'Synthetic readback denied'}, options.viewAfterMutationStatus);
                }
                if (mutationCompleted) journalReadComplete = true;
                const receipt = mutationCompleted && !options.missingJournal
                    ? [{UUID_ACTION: 'synthetic-action', ACTION_TYPE: ({evidence:'ADD_EVIDENCE'}[lastMutation?.action] || lastMutation?.action?.toUpperCase()), CORRELATION_ID: lastMutation?.correlation_id}] : [];
                // Once a write is acknowledged, a view of the original
                // incident has to include its journal receipt. Before that,
                // custom responders can simulate slow/out-of-order selection.
                if (!mutationCompleted && options.viewResponder)
                    return options.viewResponder(body.incident_id, response);
                return response({ok: true, incident: {ID: Number(body.incident_id), ESTAT: 'OPEN', SEVERITY: 'MEDIUM',
                    UUID_FACTURA: '11111111-1111-4111-8111-111111111111', RESOURCE_TYPE: 'FISCAL_QUEUE', RESOURCE_ID: '9'}, actions: receipt});
            }
            return response({ok: true});
        }
    };
    vm.runInNewContext(source, context, {filename: sourcePath});
    await tick();
    if (!options.noSelection) {
        el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '7'}})}});
        await tick();
    }
    const submit = async action => {
        const form = el(({assign: 'assign', evidence: 'evidence', resolve: 'close', dismiss: 'close', reopen: 'reopen'})[action] + '-form');
        form.fields = {assignee_id: 'synthetic-manager', severity: 'HIGH', reason_code: 'SYNTHETIC',
            details: 'Synthetic details', evidence_ref: options.missingEvidence ? '' : 'synthetic-ref',
            close_action: action, closure_criteria: 'Verified', resolution_notes: 'Synthetic notes'};
        await form.dispatch('submit');
        await tick();
        return form;
    };
    return {el, calls, submit, storage: pendingStorage, mutationCalls: () => calls.filter(call => mutations.has(call.payload.action))};
}

const tests = [];
const test = (name, fn) => tests.push([name, fn]);
for (const action of mutations) {
    for (const status of [403, 409, 422, 500]) {
        test(`${action}: HTTP ${status} is visible, inputs retained, no retry`, async () => {
            const f = await fixture({status});
            const form = await f.submit(action);
            assert.equal(f.el('alert').className, 'alert error');
            if (status === 409 || status >= 500) {
                assert.match(f.el('alert').textContent, /Synthetic denial.*actualitzar/i);
            } else {
                assert.equal(f.el('alert').textContent, 'Synthetic denial');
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
        assert.match(f.el('alert').textContent, /registrada.*actualitzar/i);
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
    assert.match(f.el('repair-links').innerHTML, /https:\/\/intranet-pre\.prisma\.cat\/alumnes-factura\.php/);
    assert.match(f.el('repair-links').innerHTML, /https:\/\/intranet-pre\.prisma\.cat\/sif-registres-aeat\.php/);
    assert.doesNotMatch(f.el('repair-links').innerHTML, /https:\/\/intranet\.prisma\.cat/);
});

test('malformed summary never renders false zero', async () => {
    const f = await fixture({noSelection: true, summaryResponse: {ok: true}});
    assert.match(f.el('alert').textContent, /Resum d.incide.ncies SIF incomplet|Resum d’incidències SIF incomplet/u);
    assert.doesNotMatch(f.el('summary').innerHTML, /Obertes<\/span><strong>0<\/strong>/);
});
test('inconsistent totals are rejected before rendering', async () => {
    const f = await fixture({noSelection: true, summaryResponse:
        {ok: true, summary: {total: 2, open_total: 2, critical_open: 0, by_status: {OPEN: 1}}}});
    assert.equal(f.el('alert').className, 'alert error');
});
test('missing list is an error, not an empty result', async () => {
    const f = await fixture({noSelection: true, listResponse: {ok: true}});
    assert.match(f.el('alert').textContent, /Llistat d’incidències SIF incomplet/);
    assert.doesNotMatch(f.el('incident-rows').innerHTML, /No hi ha incidències/);
});
test('list count mismatch is an error', async () => {
    const f = await fixture({noSelection: true, listResponse: {ok: true, count: 3, incidents: []}});
    assert.equal(f.el('alert').className, 'alert error');
});
test('late view cannot replace newer selected incident before mutation', async () => {
    const pending = new Map();
    const f = await fixture({noSelection: true, viewResponder: (id, response) =>
        new Promise(resolve => pending.set(Number(id), () => resolve(response({
            ok: true, incident: {ID: Number(id), ESTAT: 'OPEN', SEVERITY: 'LOW'}, actions: []
        }))))});
    f.el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '7'}})}});
    f.el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '8'}})}});
    await tick();
    assert.ok(pending.has(7) && pending.has(8));
    pending.get(8)();
    await tick();
    pending.get(7)();
    await tick();
    assert.equal(f.el('detail-id').textContent, '#8');
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
    assert.equal(f.mutationCalls()[0].payload.incident_id, 8);
});
test('HTTP 403 on post-write readback cannot cancel review gate', async () => {
    const f = await fixture({viewAfterMutationStatus: 403});
    await f.submit('assign');
    assert.equal(f.el('alert').className, 'alert error');
    assert.match(f.el('alert').textContent, /revisar l’estat/);
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
});
test('accepted HTTP response without journal receipt never confirms success', async () => {
    const f = await fixture({missingJournal: true});
    await f.submit('assign');
    assert.match(f.el('alert').textContent, /historial de la incidència original/);
    assert.equal(f.el('alert').className, 'alert error');
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
});
test('mutated A needs its journal receipt even after selecting B', async () => {
    let release;
    const f = await fixture({mutationResponder: (body, response) =>
        new Promise(resolve => { release = () => resolve(response({
            ok: true, incident_id: body.incident_id, uuid_action: 'synthetic-action'
        })); })});
    const submitted = f.submit('assign'); // A = 7
    await tick();
    f.el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '8'}})}});
    await tick();
    release();
    await submitted;
    assert.equal(f.mutationCalls().length, 1);
    assert.equal(f.mutationCalls()[0].payload.incident_id, 7);
    assert.equal(f.el('detail-id').textContent, '#8');
    assert.equal(f.el('alert').className, 'alert success');
    assert.match(f.el('alert').textContent, /incidència #7.*una altra incidència/);
    assert.ok(f.calls.some(call => call.payload.action === 'view' && call.payload.incident_id === 7));
});
test('new pending detail disables mutation of prior selected incident', async () => {
    const pending = new Map();
    const f = await fixture({noSelection: true, viewResponder: (id, response) =>
        new Promise(resolve => pending.set(Number(id), () => resolve(response({
            ok: true, incident: {ID: Number(id), ESTAT: 'OPEN', SEVERITY: 'MEDIUM'}, actions: []
        }))))});
    f.el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '7'}})}});
    await tick();
    pending.get(7)();
    await tick();
    f.el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '8'}})}});
    await tick();
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 0);
    pending.get(8)();
    await tick();
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
    assert.equal(f.mutationCalls()[0].payload.incident_id, 8);
});
test('closing detail invalidates outstanding view response', async () => {
    let finish;
    const f = await fixture({noSelection: true, viewResponder: (id, response) =>
        new Promise(resolve => { finish = () => resolve(response({
            ok: true, incident: {ID: Number(id), ESTAT: 'OPEN', SEVERITY: 'LOW'}, actions: []
        })); })});
    f.el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '7'}})}});
    await tick();
    f.el('close-detail').dispatch('click');
    finish();
    await tick();
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 0);
});
test('view must return the requested incident id', async () => {
    const f = await fixture({noSelection: true, viewResponder: (id, response) =>
        response({ok: true, incident: {ID: 999, ESTAT: 'OPEN', SEVERITY: 'LOW'}, actions: []})});
    f.el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '7'}})}});
    await tick();
    assert.equal(f.el('alert').className, 'alert error');
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 0);
});

test('two simultaneous submits create only one SIF command', async () => {
    const pending = [];
    const f = await fixture({mutationResponder: (body, response) =>
        new Promise(resolve => pending.push(() => resolve(response({
            ok: true, incident_id: body.incident_id, uuid_action: 'synthetic-action'
        }))))});
    const first = f.submit('assign');
    await tick();
    const second = f.submit('assign');
    await tick();
    assert.equal(f.mutationCalls().length, 1);
    assert.equal(pending.length, 1);
    pending[0]();
    await Promise.all([first, second]);
    assert.equal(f.mutationCalls().length, 1);
    assert.equal(f.el('alert').className, 'alert success');
});
test('previous-session pending marker prevents a new mutation', async () => {
    const priorScope = 'b'.repeat(32);
    const storage = new Map([['sif:incident:pending:v1:' + priorScope,
        JSON.stringify({version:1,incident_id:7,action:'assign',
            correlation_id:'12345678-1234-4234-9234-123456789abc',
            idempotency_key:'PANEL|ASSIGN|7|12345678-1234-4234-9234-123456789abc'})]]);
    const f = await fixture({storage});
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 0);
    assert.match(f.el('alert').textContent, /emmagatzematge|recuperació|comand[ae]s?/i);
    assert.equal(storage.size, 1);
});
test('ambiguous network result stays blocked when journal has no matching action', async () => {
    const f = await fixture({networkError: true});
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
    assert.match(f.el('alert').textContent, /pendent de comprovar/);
    f.el('refresh').dispatch('click');
    await tick();
    await f.submit('assign');
    // A successful READ without the pending correlation is not proof that
    // the earlier POST failed to commit. No fresh idempotency key allowed.
    assert.equal(f.mutationCalls().length, 1);
});
test('409 stale lifecycle requires readback before new command', async () => {
    const f = await fixture({status: 409});
    await f.submit('reopen');
    await f.submit('reopen');
    assert.equal(f.mutationCalls().length, 1);
    f.el('refresh').dispatch('click');
    await tick();
    await f.submit('reopen');
    assert.equal(f.mutationCalls().length, 1);
});
test('422 definite validation error does not claim an uncertain commit', async () => {
    const f = await fixture({status: 422});
    await f.submit('assign');
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 2);
});
test('ok true without action journal UUID does not unblock mutations', async () => {
    const f = await fixture({mutationResponse: {ok: true, incident_id: 7}});
    await f.submit('assign');
    assert.match(f.el('alert').textContent, /no acredita l’acció registrada/);
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
});
test('readback of another incident never clears an ambiguous mutation', async () => {
    const f = await fixture({networkError: true});
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
    f.el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '8'}})}});
    await tick();
    f.el('refresh').dispatch('click');
    await tick();
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
    assert.match(f.el('alert').textContent, /pendent de comprovar/);
    f.el('incident-rows').dispatch('click', {target: {closest: () => ({dataset: {id: '7'}})}});
    await tick();
    f.el('refresh').dispatch('click');
    await tick();
    await f.submit('assign');
    // Even returning to the same incident does not authorize a NEW key:
    // the original transport result is still unknown to the server.
    assert.equal(f.mutationCalls().length, 1);
});

test('ok true for other incident does not confirm current mutation', async () => {
    const f = await fixture({mutationResponse: {ok: true, incident_id: 8, uuid_action: 'other-action'}});
    await f.submit('assign');
    assert.match(f.el('alert').textContent, /no acredita l’acció registrada/);
    await f.submit('assign');
    assert.equal(f.mutationCalls().length, 1);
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
