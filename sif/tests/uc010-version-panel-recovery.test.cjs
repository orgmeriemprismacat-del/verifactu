'use strict';

// Runs the canonical browser script in an isolated DOM/fetch double.
// No HTTP, SIF runtime, credentials, database, flags or migrations are used.
// The optional source override is only for reproducing the pinned pre-fix blob.
const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const sourcePath = process.env.UC010_PANEL_APP_SOURCE
    || path.join(__dirname, '../public/sif/versions/app.js');
const source = fs.readFileSync(sourcePath, 'utf8');

const tick = () => new Promise(resolve => setImmediate(resolve));
const response = (body, status = 200) => ({ok: status >= 200 && status < 300, status,
    json: async () => body});
const deferred = () => {
    let resolve;
    const promise = new Promise(done => { resolve = done; });
    return {promise, resolve};
};
const confirmed = (payload, reused = false) => {
    if (payload.action === 'register_current') {
        return {ok: true, reused, version: {UUID_VERSION: 'synthetic-version-id', VERSION_CODE: payload.version_code}};
    }
    if (payload.action === 'attach_declaration') {
        return {ok: true, reused, declaration: {UUID_DECLARATION: 'synthetic-declaration-id',
            UUID_VERSION: payload.uuid_version, DECLARATION_VERSION: payload.declaration_version}};
    }
    if (payload.action === 'activate') {
        return {ok: true, reused, activation: {UUID_ACTIVATION: 'synthetic-activation-id',
            UUID_VERSION: payload.uuid_version}};
    }
    return {ok: true, reused};
};

async function harness(options = {}) {
    const nodes = new Map();
    const requests = [];
    const handlers = new Map();
    let sequence = 0;
    function node(id) {
        if (!nodes.has(id)) nodes.set(id, {
            id, dataset: {}, fields: {}, textContent: '', innerHTML: '', className: '',
            listeners: {}, classList: {add() {}, remove() {}}, scrollIntoView() {},
            addEventListener(type, listener) { this.listeners[type] = listener; }
        });
        return nodes.get(id);
    }
    node('version-app').dataset = {csrf: 'synthetic-csrf', canManage: options.readOnly ? '0' : '1',
        intranetBase: options.intranetBase === undefined ? 'https://intranet-pre.prisma.cat/intranet-dev' : options.intranetBase};
    node('register-form').fields = {version_code: 'synthetic-version', reason_code: 'TEST'};
    node('declaration-form').fields = {declaration_version: 'synthetic-v1', storage_key: 'test.pdf', reason_code: 'TEST'};
    node('preflight-form').fields = {backup_evidence_uuid: ''};
    node('activate-form').fields = {backup_evidence_uuid: '', reason_code: 'TEST'};
    const window = {crypto: options.crypto === undefined ? {randomUUID: () => `synthetic-operation-${++sequence}`} : options.crypto,
        confirm: () => true, location: {href: 'unchanged'}};
    const context = {
        document: {getElementById: node}, window,
        FormData: class { constructor(form) { this.fields = {...form.fields}; }
            get(name) { return this.fields[name] ?? null; } },
        fetch: async (url, init) => {
            const payload = JSON.parse(init.body);
            requests.push({url, init, payload});
            if (handlers.has(payload.action)) return handlers.get(payload.action)(payload);
            switch (payload.action) {
            case 'runtime': return response({ok: true, runtime: {manifest: {}}});
            case 'list': return response({ok: true, versions: []});
            case 'view': return response({ok: true, version: {UUID_VERSION: payload.uuid_version, VERSION_CODE: payload.uuid_version}, activations: []});
            case 'preflight': return response({ok: true, preflight: {
                ok: true, failed: [], checks: {synthetic: true},
                version: {UUID_VERSION: payload.uuid_version, STATUS: 'DRAFT'},
                declaration: {UUID_VERSION: payload.uuid_version, STATUS: 'APPROVED'},
                runtime: {complete: true, schema_verified: true},
                backup_required: false, backup: null
            }});
            default: return response(confirmed(payload));
            }
        }
    };
    vm.runInNewContext(source, context, {filename: sourcePath});
    await tick();
    async function dispatch(id, type, extra = {}) {
        const target = node(id);
        const listener = target.listeners[type];
        assert.equal(typeof listener, 'function', `${id}:${type} must be wired`);
        await listener({preventDefault() {}, currentTarget: target, ...extra});
        await tick();
    }
    async function select(uuid = 'synthetic-version-A') {
        await dispatch('version-rows', 'click', {
            target: {closest: () => ({dataset: {uuid}})}
        });
    }
    return {node, requests, handlers, window, dispatch, select};
}

test('initial requests keep POST, same-origin and CSRF', async () => {
    const h = await harness();
    assert.deepEqual(h.requests.map(r => r.payload.action).sort(), ['list', 'runtime']);
    for (const r of h.requests) {
        assert.equal(r.url, './actions.php');
        assert.equal(r.init.method, 'POST');
        assert.equal(r.init.credentials, 'same-origin');
        assert.equal(r.init.headers['X-CSRF-Token'], 'synthetic-csrf');
    }
});

test('read-only actor has no mutation listeners', async () => {
    const h = await harness({readOnly: true});
    for (const id of ['register-form', 'declaration-form', 'activate-form']) {
        assert.equal(h.node(id).listeners.submit, undefined);
    }
});

for (const [name, body] of [['missing ok', {}], ['array', []], ['string', 'success'],
    ['boolean', true], ['numeric ok', {ok: 1}], ['string ok', {ok: 'true'}], ['null', null]]) {
    test(`ambiguous ${name} response retains operation id and permits exact retry`, async () => {
        const h = await harness();
        h.handlers.set('register_current', () => response(body));
        await h.dispatch('register-form', 'submit');
        const first = h.requests.find(r => r.payload.action === 'register_current').payload;
        assert.equal(h.node('register-form').dataset.operationId, first.request_id);
        assert.equal(h.node('alert').className, 'alert error');
        assert.equal(h.requests.filter(r => r.payload.action === 'runtime').length, 1,
            'unconfirmed mutation must not proceed to success refresh');
        h.handlers.set('register_current', payload => response(confirmed(payload, true)));
        await h.dispatch('register-form', 'submit');
        const attempts = h.requests.filter(r => r.payload.action === 'register_current');
        assert.deepEqual(attempts[1].payload, first);
        assert.equal(h.node('register-form').dataset.operationId, undefined);
    });
}

for (const kind of ['network', 'invalid JSON', '503', 'unconfirmed 422']) {
    test(`${kind} mutation outcome retains the same id`, async () => {
        const h = await harness();
        h.handlers.set('register_current', () => {
            if (kind === 'network') throw new Error('synthetic network failure');
            if (kind === 'invalid JSON') return {ok: true, status: 200, json: async () => {throw new Error('bad json');}};
            return response(kind === '503' ? {ok: false, error: 'Unavailable'} : {}, kind === '503' ? 503 : 422);
        });
        await h.dispatch('register-form', 'submit');
        const first = h.requests.find(r => r.payload.action === 'register_current').payload;
        assert.equal(h.node('register-form').dataset.operationId, first.request_id);
        assert.equal(h.node('alert').className, 'alert error');
    });
}

test('explicit 422 rejection permits corrected input with a new id', async () => {
    const h = await harness();
    h.handlers.set('register_current', () => response({ok: false, error: 'Rejected'}, 422));
    await h.dispatch('register-form', 'submit');
    assert.equal(h.node('register-form').dataset.operationId, undefined);
});

for (const action of ['attach_declaration', 'activate']) {
    test(`${action} does not discard its id on unconfirmed success`, async () => {
        const h = await harness();
        await h.select();
        h.handlers.set(action, () => response({}));
        const form = action === 'activate' ? 'activate-form' : 'declaration-form';
        await h.dispatch(form, 'submit');
        const attempt = h.requests.find(r => r.payload.action === action).payload;
        assert.equal(h.node(form).dataset.operationId, attempt.request_id);
        assert.equal(h.node('alert').className, 'alert error');
    });
}

test('failed preflight clears previous GO and reports the failure without rejecting the handler', async () => {
    const h = await harness();
    await h.select();
    await h.dispatch('preflight-form', 'submit');
    assert.match(h.node('preflight-result').textContent, /^GO tècnic/);
    const pending = deferred();
    h.handlers.set('preflight', () => pending.promise);
    const run = h.dispatch('preflight-form', 'submit');
    assert.doesNotMatch(h.node('preflight-result').textContent, /^GO tècnic/);
    pending.resolve(response({ok: false, error: 'synthetic unavailable'}, 503));
    await assert.doesNotReject(run);
    assert.match(h.node('preflight-result').textContent, /^NO-GO/);
    assert.equal(h.node('alert').className, 'alert error');
});

test('string false is not a successful preflight', async () => {
    const h = await harness();
    await h.select();
    h.handlers.set('preflight', () => response({ok: true, preflight: {ok: 'false', failed: []}}));
    await assert.doesNotReject(h.dispatch('preflight-form', 'submit'));
    assert.match(h.node('preflight-result').textContent, /^NO-GO/);
    assert.equal(h.node('alert').className, 'alert error');
});

test('contradictory successful preflight with failures is not GO', async () => {
    const h = await harness();
    await h.select();
    h.handlers.set('preflight', () => response({ok: true, preflight: {ok: true, failed: ['backup_evidence_acceptable']}}));
    await h.dispatch('preflight-form', 'submit');
    assert.match(h.node('preflight-result').textContent, /^NO-GO/);
});

test('preflight returned for a previous version cannot certify the newly selected version', async () => {
    const h = await harness();
    await h.select('version-A');
    const pending = deferred();
    h.handlers.set('preflight', () => pending.promise);
    const run = h.dispatch('preflight-form', 'submit');
    await h.select('version-B');
    pending.resolve(response({ok: true, preflight: {ok: true, failed: []}}));
    await run;
    assert.equal(h.node('detail-uuid').textContent, 'version-B');
    assert.doesNotMatch(h.node('preflight-result').textContent, /^GO tècnic/);
});

test('newest preflight wins when replies arrive out of order', async () => {
    const h = await harness();
    await h.select();
    const pending = deferred();
    h.handlers.set('preflight', () => pending.promise);
    const old = h.dispatch('preflight-form', 'submit');
    h.handlers.set('preflight', () => response({ok: true, preflight: {ok: false, failed: ['runtime_complete']}}));
    await h.dispatch('preflight-form', 'submit');
    pending.resolve(response({ok: true, preflight: {ok: true, failed: []}}));
    await old;
    assert.match(h.node('preflight-result').textContent, /^NO-GO: runtime_complete/);
});

test('editing backup evidence invalidates a successful preflight', async () => {
    const h = await harness();
    await h.select();
    await h.dispatch('preflight-form', 'submit');
    assert.equal(h.node('alert').className, 'alert success');
    h.node('preflight-form').fields.backup_evidence_uuid = 'changed';
    await h.dispatch('preflight-form', 'input');
    assert.doesNotMatch(h.node('preflight-result').textContent, /^GO tècnic/);
    assert.notEqual(h.node('alert').className, 'alert success');
});

test('failed logout keeps the page and reports an unconfirmed session revocation', async () => {
    const h = await harness();
    h.handlers.set('logout', () => response({ok: false, error: 'unavailable'}, 503));
    await h.dispatch('logout', 'click');
    assert.equal(h.window.location.href, 'unchanged');
    assert.equal(h.node('alert').className, 'alert error');
});

test('confirmed logout still returns to the configured existing intranet destination', async () => {
    const h = await harness();
    await h.dispatch('logout', 'click');
    assert.equal(h.window.location.href, 'https://intranet-pre.prisma.cat/intranet-dev/sif-verifactu.php');
});

test('confirmed declaration keeps its success message after detail refresh', async () => {
    const h = await harness();
    await h.select();
    await h.dispatch('declaration-form', 'submit');
    assert.equal(h.node('alert').className, 'alert success');
    assert.match(h.node('alert').textContent, /Declaració verificada i vinculada/);
});

test('insecure ID fallback cannot submit a mutation', async () => {
    const h = await harness({crypto: null});
    await h.dispatch('register-form', 'submit');
    assert.equal(h.requests.filter(r => r.payload.action === 'register_current').length, 0);
    assert.equal(h.node('alert').className, 'alert error');
    assert.doesNotMatch(source, /Math\.random/);
});

test('secure getRandomValues fallback creates UUID v4', async () => {
    const h = await harness({crypto: {getRandomValues(bytes) { bytes.fill(0xab); }}});
    await h.dispatch('register-form', 'submit');
    const id = h.requests.find(r => r.payload.action === 'register_current').payload.request_id;
    assert.match(id, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
});

test('late version A response cannot overwrite selected version B', async () => {
    const h = await harness();
    const first = deferred();
    h.handlers.set('view', p => p.uuid_version === 'A' ? first.promise
        : response({ok: true, version: {UUID_VERSION: p.uuid_version}, activations: []}));
    await h.select('A');
    await h.select('B');
    first.resolve(response({ok: true, version: {UUID_VERSION: 'A'}, activations: []}));
    await tick();
    assert.equal(h.node('detail-uuid').textContent, 'B');
});

test('closed version details stay closed after delayed view response', async () => {
    const h = await harness();
    const pending = deferred();
    h.handlers.set('view', () => pending.promise);
    await h.select('A');
    await h.dispatch('close-detail', 'click');
    pending.resolve(response({ok: true, version: {UUID_VERSION: 'A'}, activations: []}));
    await tick();
    assert.equal(h.node('detail-uuid').textContent, '');
});

test('logout returns to configured preproduction intranet', async () => {
    const h = await harness({intranetBase: 'https://intranet-pre.prisma.cat/intranet-pre'});
    await h.dispatch('logout', 'click');
    assert.equal(h.window.location.href, 'https://intranet-pre.prisma.cat/intranet-pre/sif-verifactu.php');
});

test('ambiguous register cannot replay different values with the same id', async () => {
    const h = await harness();
    h.handlers.set('register_current', () => response({ok: false, error: 'Unavailable'}, 503));
    await h.dispatch('register-form', 'submit');
    const original = h.requests.find(r => r.payload.action === 'register_current').payload;
    h.node('register-form').fields.version_code = 'other-release';
    await h.dispatch('register-form', 'submit');
    assert.equal(h.requests.filter(r => r.payload.action === 'register_current').length, 1);
    assert.equal(h.node('register-form').dataset.operationId, original.request_id);
    assert.match(h.node('alert').textContent, /restaura/);
    h.node('register-form').fields.version_code = original.version_code;
    h.handlers.set('register_current', payload => response(confirmed(payload, true)));
    await h.dispatch('register-form', 'submit');
    const attempts = h.requests.filter(r => r.payload.action === 'register_current');
    assert.deepEqual(attempts[1].payload, original);
    assert.equal(h.node('register-form').dataset.operationId, undefined);
});

test('ambiguous declaration cannot reuse an id after changing the document key', async () => {
    const h = await harness();
    await h.select('version-A');
    h.handlers.set('attach_declaration', () => response({ok: false, error: 'Unavailable'}, 503));
    await h.dispatch('declaration-form', 'submit');
    const first = h.requests.find(r => r.payload.action === 'attach_declaration').payload;
    h.node('declaration-form').fields.storage_key = 'another.pdf';
    await h.dispatch('declaration-form', 'submit');
    assert.equal(h.requests.filter(r => r.payload.action === 'attach_declaration').length, 1);
    assert.equal(h.node('declaration-form').dataset.operationId, first.request_id);
});

test('ambiguous activation cannot reuse id with a changed backup', async () => {
    const h = await harness();
    await h.select('version-A');
    h.handlers.set('activate', () => response({ok: false, error: 'Unavailable'}, 503));
    await h.dispatch('activate-form', 'submit');
    const first = h.requests.find(r => r.payload.action === 'activate').payload;
    h.node('activate-form').fields.backup_evidence_uuid = 'other-evidence';
    await h.dispatch('activate-form', 'submit');
    assert.equal(h.requests.filter(r => r.payload.action === 'activate').length, 1);
    assert.equal(h.node('activate-form').dataset.operationId, first.request_id);
});

test('a double submit cannot send two concurrent registration mutations', async () => {
    const h = await harness();
    const pending = deferred();
    h.handlers.set('register_current', () => pending.promise);
    const one = h.dispatch('register-form', 'submit');
    const two = h.dispatch('register-form', 'submit');
    const count = h.requests.filter(r => r.payload.action === 'register_current').length;
    pending.resolve(response(confirmed(h.requests.find(r => r.payload.action === 'register_current').payload)));
    await Promise.all([one, two]);
    assert.equal(count, 1);
});

test('a double submit cannot send two concurrent activations', async () => {
    const h = await harness();
    await h.select('version-A');
    const pending = deferred();
    h.handlers.set('activate', () => pending.promise);
    const one = h.dispatch('activate-form', 'submit');
    const two = h.dispatch('activate-form', 'submit');
    const count = h.requests.filter(r => r.payload.action === 'activate').length;
    pending.resolve(response(confirmed(h.requests.find(r => r.payload.action === 'activate').payload)));
    await Promise.all([one, two]);
    assert.equal(count, 1);
});

test('confirmed registration is not reclassified as failure if runtime refresh fails', async () => {
    const h = await harness();
    h.handlers.set('runtime', () => response({ok: false, error: 'Read unavailable'}, 503));
    await h.dispatch('register-form', 'submit');
    assert.equal(h.node('register-form').dataset.operationId, undefined);
    assert.equal(h.node('alert').className, 'alert success');
    assert.match(h.node('alert').textContent, /registrada/);
    assert.match(h.node('alert').textContent, /consulta posterior/);
});

test('confirmed declaration is not reclassified as failure if detail refresh fails', async () => {
    const h = await harness();
    await h.select('version-A');
    h.handlers.set('view', () => response({ok: false, error: 'Read unavailable'}, 503));
    await h.dispatch('declaration-form', 'submit');
    assert.equal(h.node('declaration-form').dataset.operationId, undefined);
    assert.equal(h.node('alert').className, 'alert success');
    assert.match(h.node('alert').textContent, /Declaració verificada/);
    assert.match(h.node('alert').textContent, /consulta posterior/);
});

test('confirmed activation is not reclassified as failure if list refresh fails', async () => {
    const h = await harness();
    await h.select('version-A');
    h.handlers.set('list', () => response({ok: false, error: 'Read unavailable'}, 503));
    await h.dispatch('activate-form', 'submit');
    assert.equal(h.node('activate-form').dataset.operationId, undefined);
    assert.equal(h.node('alert').className, 'alert success');
    assert.match(h.node('alert').textContent, /Activació registrada/);
    assert.match(h.node('alert').textContent, /consulta posterior/);
});

test('preflight fails closed when checks contradict a claimed GO', async () => {
    const h = await harness();
    await h.select('version-A');
    h.handlers.set('preflight', () => response({
        ok: true, preflight: {ok: true, failed: [], checks: {runtime_complete: true, schema_verified: false}}
    }));
    await h.dispatch('preflight-form', 'submit');
    assert.match(h.node('preflight-result').textContent, /^NO-GO/);
});

test('view rejects a response for a different version', async () => {
    const h = await harness();
    h.handlers.set('view', () => response({ok: true, version: {UUID_VERSION: 'other-version'}, activations: []}));
    await h.select('version-A');
    assert.equal(h.node('detail-uuid').textContent, '');
    assert.equal(h.node('alert').className, 'alert error');
});

test('a late failed view cannot overwrite the newer version alert', async () => {
    const h = await harness();
    const old = deferred();
    h.handlers.set('view', payload => payload.uuid_version === 'version-A' ? old.promise
        : response({ok: true, version: {UUID_VERSION: payload.uuid_version}, activations: []}));
    await h.select('version-A');
    await h.select('version-B');
    const alertBefore = h.node('alert').className;
    old.resolve(response({ok: false, error: 'Obsolete view failed'}, 503));
    await tick();
    assert.equal(h.node('detail-uuid').textContent, 'version-B');
    assert.equal(h.node('alert').className, alertBefore);
});

for (const action of ['register_current', 'attach_declaration', 'activate']) {
    test(action + ' does not accept a bare ok:true without the resource ACK', async () => {
        const h = await harness();
        if (action !== 'register_current') await h.select('version-A');
        h.handlers.set(action, () => response({ok: true, reused: false}));
        const form = action === 'register_current' ? 'register-form'
            : action === 'activate' ? 'activate-form' : 'declaration-form';
        await h.dispatch(form, 'submit');
        const requests = h.requests.filter(r => r.payload.action === action);
        assert.equal(requests.length, 1);
        assert.equal(h.node(form).dataset.operationId, requests[0].payload.request_id);
        assert.equal(h.node('alert').className, 'alert error');
        h.handlers.set(action, payload => response(confirmed(payload, true)));
        await h.dispatch(form, 'submit');
        const attempts = h.requests.filter(r => r.payload.action === action);
        assert.deepEqual(attempts[1].payload, attempts[0].payload);
        assert.equal(h.node(form).dataset.operationId, undefined);
    });
}

test('an ACK with a mismatched declaration target keeps the original id', async () => {
    const h = await harness();
    await h.select('version-A');
    h.handlers.set('attach_declaration', payload => response({
        ok: true, declaration: {...confirmed(payload).declaration, UUID_VERSION: 'other-version'}
    }));
    await h.dispatch('declaration-form', 'submit');
    assert.equal(h.node('alert').className, 'alert error');
    assert.notEqual(h.node('declaration-form').dataset.operationId, undefined);
});

test('an ACK with a mismatched version code keeps the original id', async () => {
    const h = await harness();
    h.handlers.set('register_current', payload => response({
        ok: true, version: {...confirmed(payload).version, VERSION_CODE: 'other-version'}
    }));
    await h.dispatch('register-form', 'submit');
    assert.equal(h.node('alert').className, 'alert error');
    assert.notEqual(h.node('register-form').dataset.operationId, undefined);
});

test('a confirmed registration without refreshed evidence blocks a second mutation until refresh', async () => {
    const h = await harness();
    h.handlers.set('runtime', () => response({ok: false, error: 'Read unavailable'}, 503));
    await h.dispatch('register-form', 'submit');
    const count = h.requests.filter(r => r.payload.action === 'register_current').length;
    await h.dispatch('register-form', 'submit');
    assert.equal(h.requests.filter(r => r.payload.action === 'register_current').length, count);
    assert.match(h.node('alert').textContent, /ja està confirmada/);
    h.handlers.delete('runtime');
    await h.dispatch('refresh', 'click');
    await h.dispatch('register-form', 'submit');
    assert.equal(h.requests.filter(r => r.payload.action === 'register_current').length, count + 1);
});

test('runtime panel identifies failed migration checks without claiming migration authorization', async () => {
    const h = await harness();
    h.handlers.set('runtime', () => response({ok: true, runtime: {
        environment: 'development', complete: false, schema_verified: false,
        database_version: 'expected-final.sql',
        schema_checks: {
            'migration:2026_10_08_000006_harden_uc010_authoritative_inserts.sql': false,
            'uc010_trigger_version_validate_insert': false,
            'migration:already-applied.sql': true
        }, manifest: {}
    }}));
    await h.dispatch('refresh', 'click');
    const text = h.node('runtime').innerHTML;
    assert.match(text, /Migracions no verificades/);
    assert.match(text, /2026_10_08_000006_harden_uc010_authoritative_inserts\.sql/);
    assert.match(text, /Versió BD requerida pel codi/);
    assert.match(text, /Controls UC-010 no verificats/);
    assert.doesNotMatch(text, /GO tècnic/);
});

test('schema inspection error shows unavailable details instead of zero blockers', async () => {
    const h = await harness();
    h.handlers.set('runtime', () => response({ok: true, runtime: {
        complete: false, schema_verified: false, schema_checks: [], manifest: {}
    }}));
    await h.dispatch('refresh', 'click');
    assert.match(h.node('runtime').innerHTML, /No disponible/);
});

test('migration keys are HTML-escaped even when an inspector returns unexpected text', async () => {
    const h = await harness();
    h.handlers.set('runtime', () => response({ok: true, runtime: {
        complete: false, schema_verified: false,
        schema_checks: {'migration:<img src=x>': false}, manifest: {}
    }}));
    await h.dispatch('refresh', 'click');
    assert.doesNotMatch(h.node('runtime').innerHTML, /<img src=x>/);
    assert.match(h.node('runtime').innerHTML, /&lt;img src=x&gt;/);
});


test('stale earlier refresh cannot unlock an ACK when a later refresh failed', async () => {
    const h = await harness();
    const slowRuntime = deferred();
    const slowList = deferred();
    h.handlers.set('runtime', () => slowRuntime.promise);
    h.handlers.set('list', () => slowList.promise);
    const submit = h.dispatch('register-form', 'submit');
    await tick();
    h.handlers.set('runtime', () => response({ok:false,error:'Latest fetch failed'},503));
    h.handlers.set('list', () => response({ok:true,versions:[]}));
    await h.dispatch('refresh','click');
    slowRuntime.resolve(response({ok:true,runtime:{manifest:{}}}));
    slowList.resolve(response({ok:true,versions:[]}));
    await submit;
    const before = h.requests.filter(x=>x.payload.action==='register_current').length;
    await h.dispatch('register-form', 'submit');
    assert.equal(h.requests.filter(x=>x.payload.action==='register_current').length, before);
    assert.match(h.node('alert').textContent,/confirmada/);
});

test('malformed version list cannot clear a confirmed operation lock',async()=>{
    const h=await harness();
    h.handlers.set('list',()=>response({ok:true}));
    await h.dispatch('register-form','submit');
    assert.match(h.node('alert').textContent,/consulta posterior/);
    await h.dispatch('register-form','submit');
    assert.equal(h.requests.filter(r=>r.payload.action==='register_current').length,1);
});

test('missing runtime cannot clear a confirmed operation lock',async()=>{
    const h=await harness();
    h.handlers.set('runtime',()=>response({ok:true}));
    await h.dispatch('register-form','submit');
    assert.match(h.node('alert').textContent,/consulta posterior/);
    await h.dispatch('register-form','submit');
    assert.equal(h.requests.filter(r=>r.payload.action==='register_current').length,1);
});

test('malformed activation history cannot be accepted as a successful view',async()=>{
    const h=await harness();
    h.handlers.set('view',p=>response({ok:true,version:{UUID_VERSION:p.uuid_version},activations:'malformed'}));
    await h.select('version-A');
    assert.equal(h.node('alert').className,'alert error');
    assert.equal(h.node('detail-uuid').textContent,'');
});

test('malformed declaration cannot be accepted as a successful view',async()=>{
    const h=await harness();
    h.handlers.set('view',p=>response({ok:true,version:{UUID_VERSION:p.uuid_version},declaration:['bad'],activations:[]}));
    await h.select('version-A');
    assert.equal(h.node('alert').className,'alert error');
    assert.equal(h.node('detail-uuid').textContent,'');
});

test('a superseded declaration refresh cannot unlock an ACK',async()=>{
    const h=await harness();
    await h.select('version-A');
    const stale=deferred();
    h.handlers.set('view',p=>p.uuid_version==='version-A'?stale.promise
        :response({ok:true,version:{UUID_VERSION:p.uuid_version},activations:[]}));
    const submit=h.dispatch('declaration-form','submit');
    await tick();
    await h.select('version-B');
    stale.resolve(response({ok:true,version:{UUID_VERSION:'version-A'},activations:[]}));
    await submit;
    const before=h.requests.filter(r=>r.payload.action==='attach_declaration').length;
    await h.dispatch('declaration-form','submit');
    assert.equal(h.requests.filter(r=>r.payload.action==='attach_declaration').length,before);
});


test('preflight for another version cannot produce GO', async () => {
    const h = await harness();
    await h.select('version-A');
    h.handlers.set('preflight', () => response({ok: true, preflight: {
        ok: true, checks: {synthetic: true}, failed: [],
        version: {UUID_VERSION: 'version-B', STATUS: 'DRAFT'},
        declaration: {UUID_VERSION: 'version-B', STATUS: 'APPROVED'},
        runtime: {complete: true, schema_verified: true}, backup_required: false, backup: null
    }}));
    await h.dispatch('preflight-form', 'submit');
    assert.match(h.node('preflight-result').textContent, /^NO-GO/);
});

test('preflight for another backup cannot produce GO', async () => {
    const h = await harness();
    await h.select('version-A');
    h.node('preflight-form').fields.backup_evidence_uuid = '11111111-1111-4111-8111-111111111111';
    h.handlers.set('preflight', () => response({ok: true, preflight: {
        ok: true, checks: {synthetic: true}, failed: [],
        version: {UUID_VERSION: 'version-A', STATUS: 'DRAFT'},
        declaration: {UUID_VERSION: 'version-A', STATUS: 'APPROVED'},
        runtime: {complete: true, schema_verified: true}, backup_required: true,
        backup: {UUID_EVIDENCE: '22222222-2222-4222-8222-222222222222'}
    }}));
    await h.dispatch('preflight-form', 'submit');
    assert.match(h.node('preflight-result').textContent, /^NO-GO/);
});

test('preflight with matching backup and correct version can still produce technical GO', async () => {
    const h = await harness();
    await h.select('version-A');
    h.node('preflight-form').fields.backup_evidence_uuid = '11111111-1111-4111-8111-111111111111';
    h.handlers.set('preflight', () => response({ok: true, preflight: {
        ok: true, checks: {synthetic: true}, failed: [],
        version: {UUID_VERSION: 'version-A', STATUS: 'DRAFT'},
        declaration: {UUID_VERSION: 'version-A', STATUS: 'APPROVED'},
        runtime: {complete: true, schema_verified: true}, backup_required: true,
        backup: {UUID_EVIDENCE: '11111111-1111-4111-8111-111111111111'}
    }}));
    await h.dispatch('preflight-form', 'submit');
    assert.match(h.node('preflight-result').textContent, /^GO tècnic/);
});

test('preflight cannot claim GO if approved declaration is missing', async () => {
    const h = await harness();
    await h.select('version-A');
    h.handlers.set('preflight', () => response({ok: true, preflight: {
        ok: true, checks: {synthetic: true}, failed: [],
        version: {UUID_VERSION: 'version-A', STATUS: 'DRAFT'}, declaration: null,
        runtime: {complete: true, schema_verified: true}, backup_required: false, backup: null
    }}));
    await h.dispatch('preflight-form', 'submit');
    assert.match(h.node('preflight-result').textContent, /^NO-GO/);
});

test('preflight cannot claim GO if candidate was not DRAFT', async () => {
    const h = await harness();
    await h.select('version-A');
    h.handlers.set('preflight', () => response({ok: true, preflight: {
        ok: true, checks: {synthetic: true}, failed: [],
        version: {UUID_VERSION: 'version-A', STATUS: 'ACTIVE'},
        declaration: {UUID_VERSION: 'version-A', STATUS: 'APPROVED'},
        runtime: {complete: true, schema_verified: true}, backup_required: false, backup: null
    }}));
    await h.dispatch('preflight-form', 'submit');
    assert.match(h.node('preflight-result').textContent, /^NO-GO/);
});

test('preflight cannot claim GO with missing runtime verification', async () => {
    const h = await harness();
    await h.select('version-A');
    h.handlers.set('preflight', () => response({ok: true, preflight: {
        ok: true, checks: {synthetic: true}, failed: [],
        version: {UUID_VERSION: 'version-A', STATUS: 'DRAFT'},
        declaration: {UUID_VERSION: 'version-A', STATUS: 'APPROVED'},
        runtime: {complete: false, schema_verified: false}, backup_required: false, backup: null
    }}));
    await h.dispatch('preflight-form', 'submit');
    assert.match(h.node('preflight-result').textContent, /^NO-GO/);
});


test('viewing another version cannot unlock a confirmed declaration needing reconciliation',async()=>{
    const h=await harness();
    await h.select('version-A');
    h.handlers.set('view',()=>response({ok:false,error:'temporary detail failure'},503));
    await h.dispatch('declaration-form','submit');
    assert.equal(h.requests.filter(r=>r.payload.action==='attach_declaration').length,1);
    h.handlers.set('view',p=>response({ok:true,version:{UUID_VERSION:p.uuid_version},activations:[]}));
    await h.select('version-B');
    await h.dispatch('declaration-form','submit');
    assert.equal(h.requests.filter(r=>r.payload.action==='attach_declaration').length,1);
});

test('confirmed declaration readback missing ACK remains locked despite successful HTTP view',async()=>{
    const h=await harness();
    await h.select('version-A');
    // Default synthetic view returns no approved declaration even after ACK.
    await h.dispatch('declaration-form','submit');
    assert.match(h.node('alert').textContent,/consulta posterior/);
    const first=h.requests.filter(r=>r.payload.action==='attach_declaration').length;
    await h.dispatch('declaration-form','submit');
    assert.equal(h.requests.filter(r=>r.payload.action==='attach_declaration').length,first);
});

test('only the same declared record from the same version unlocks confirmed declaration',async()=>{
    const h=await harness();
    await h.select('version-A');
    h.handlers.set('view',()=>response({ok:false,error:'temporarily unavailable'},503));
    await h.dispatch('declaration-form','submit');
    h.handlers.set('view',p=>response({ok:true,
        version:{UUID_VERSION:p.uuid_version,VERSION_CODE:p.uuid_version},
        declaration:{UUID_DECLARATION:'synthetic-declaration-id',UUID_VERSION:p.uuid_version},
        activations:[]}));
    await h.select('version-A');
    await h.dispatch('declaration-form','submit');
    assert.equal(h.requests.filter(r=>r.payload.action==='attach_declaration').length,2);
});


test('a successful refresh without the exact activation journal keeps activation locked',async()=>{
    const h=await harness();
    await h.select('version-A');
    h.handlers.set('list',()=>response({ok:false,error:'Read unavailable'},503));
    await h.dispatch('activate-form','submit');
    h.handlers.delete('list');
    await h.dispatch('refresh','click');
    const before=h.requests.filter(r=>r.payload.action==='activate').length;
    await h.dispatch('activate-form','submit');
    assert.equal(h.requests.filter(r=>r.payload.action==='activate').length,before);
    assert.match(h.node('alert').textContent,/confirmada/);
});

test('viewing another version with the same activation ID cannot reconcile an activation',async()=>{
    const h=await harness();
    await h.select('version-A');
    h.handlers.set('list',()=>response({ok:false,error:'Read unavailable'},503));
    await h.dispatch('activate-form','submit');
    h.handlers.delete('list');
    h.handlers.set('view',p=>response({ok:true,version:{UUID_VERSION:p.uuid_version},
        activations:[{UUID_ACTIVATION:'synthetic-activation-id'}]}));
    await h.select('version-B');
    await h.dispatch('refresh','click');
    const before=h.requests.filter(r=>r.payload.action==='activate').length;
    await h.dispatch('activate-form','submit');
    assert.equal(h.requests.filter(r=>r.payload.action==='activate').length,before);
});

test('matching activation journal on the same version permits a subsequent operation',async()=>{
    const h=await harness();
    await h.select('version-A');
    h.handlers.set('list',()=>response({ok:false,error:'Read unavailable'},503));
    await h.dispatch('activate-form','submit');
    h.handlers.delete('list');
    h.handlers.set('view',p=>response({ok:true,
        version:{UUID_VERSION:p.uuid_version},
        activations:[{UUID_ACTIVATION:'synthetic-activation-id'}]}));
    await h.select('version-A');
    const before=h.requests.filter(r=>r.payload.action==='activate').length;
    await h.dispatch('activate-form','submit');
    assert.equal(h.requests.filter(r=>r.payload.action==='activate').length,before+1);
});
