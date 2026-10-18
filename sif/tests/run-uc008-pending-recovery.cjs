'use strict';

// Pure functions extracted verbatim from the production panel.
// No real browser, SQL, network, fiscal data or external storage.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/sif/incidencies/app.js'), 'utf8');
const panelPage = fs.readFileSync(path.join(__dirname, '../public/sif/incidencies/index.php'), 'utf8');
const begin = source.indexOf('    const pendingScope = ');
const end = source.indexOf('    const esc = ', begin);
assert.ok(begin >= 0 && end > begin, 'Pending command helpers not found');
const pendingSource = source.slice(begin, end);
const operationId = '12345678-1234-4234-9234-123456789abc';
const command = {
    action: 'assign', incident_id: 7, correlation_id: operationId,
    idempotency_key: 'PANEL|ASSIGN|7|' + operationId
};
const scopeA = 'a'.repeat(32);
const scopeB = 'b'.repeat(32);

function storage(map = new Map(), denied = false) {
    return {
        map,
        get length() { if (denied) throw Error('denied'); return map.size; },
        key(index) { if (denied) throw Error('denied'); return [...map.keys()][index] ?? null; },
        getItem(k) { if (denied) throw Error('denied'); return map.get(k) ?? null; },
        setItem(k, v) { if (denied) throw Error('denied'); map.set(k, v); },
        removeItem(k) { if (denied) throw Error('denied'); map.delete(k); }
    };
}
function create(store, scope = scopeA, call = async () => ({}), canManage = true) {
    return new Function('app', 'canManage', 'sessionStorage', 'call',
        'let mutationNeedsReview=false; let reviewIncidentId=null;'
        + pendingSource
        + '\nreturn {persistPendingOperation, readPendingOperation,'
        + 'clearPendingOperation, reconcilePendingOperation,'
        + 'state:()=>({pendingOperation,mutationNeedsReview,reviewIncidentId,pendingStorageError})};'
    )({dataset: {pendingScope: scope}}, canManage, store, call);
}
function receipt(id = 7, command = 'assign', status = 'RECORDED') {
    return {
        ok: true, recovery_status: status, incident_id: id,
        command_action: command,
        uuid_action: '87654321-9876-4876-9876-123456789abc',
        retry_authorized: false
    };
}
const tests = [];
function test(label, run) { tests.push([label, run]); }
test('empty authenticated session has no pending command', () => {
    assert.equal(create(storage()).state().mutationNeedsReview, false);
});
test('identity written before transport contains no entered payload', () => {
    const store = storage();
    const ui = create(store);
    ui.persistPendingOperation({...command, details: 'private note', evidence: {reference:'private'}});
    assert.equal(ui.state().mutationNeedsReview, true);
    const text = [...store.map.values()][0];
    assert.ok(text.includes(operationId));
    assert.ok(!text.includes('private'));
    assert.deepEqual(Object.keys(JSON.parse(text)).sort(),
        ['version','incident_id','action','correlation_id','idempotency_key'].sort());
});
test('reload in same session restores review gate and original incident', () => {
    const store = storage();
    create(store).persistPendingOperation(command);
    const reloaded = create(store);
    assert.equal(reloaded.state().mutationNeedsReview, true);
    assert.equal(reloaded.state().reviewIncidentId, 7);
});
test('new authenticated scope detects earlier session pending marker and blocks', () => {
    const store = storage();
    create(store).persistPendingOperation(command);
    const nextLogin = create(store, scopeB);
    assert.equal(nextLogin.state().pendingOperation, null);
    assert.equal(nextLogin.state().mutationNeedsReview, true);
    assert.ok(nextLogin.state().pendingStorageError instanceof Error);
    assert.equal(store.map.size, 1);
});
test('new session cannot overwrite pending identity from old session', () => {
    const store = storage();
    create(store).persistPendingOperation(command);
    const nextLogin = create(store, scopeB);
    assert.throws(() => nextLogin.persistPendingOperation(
        {...command, incident_id: 8,
            idempotency_key: 'PANEL|ASSIGN|8|' + operationId}
    ));
    assert.equal(store.map.size, 1);
});
test('corrupt previous-session marker still blocks new operations', () => {
    const store = storage(new Map([
        ['sif:incident:pending:v1:' + scopeA, 'not json']
    ]));
    const nextLogin = create(store, scopeB);
    assert.equal(nextLogin.state().mutationNeedsReview, true);
    assert.ok(nextLogin.state().pendingStorageError instanceof Error);
});
test('multiple session markers cannot be silently bypassed', () => {
    const store = storage(new Map([
        ['sif:incident:pending:v1:' + scopeA, JSON.stringify(command)],
        ['sif:incident:pending:v1:' + scopeB, JSON.stringify(command)]
    ]));
    const ui = create(store, scopeB);
    assert.equal(ui.state().mutationNeedsReview, true);
    assert.ok(ui.state().pendingStorageError instanceof Error);
});
test('unrelated storage values do not block normal operations', () => {
    const store = storage(new Map([['unrelated:session:item', 'opaque']]));
    const ui = create(store);
    assert.equal(ui.state().mutationNeedsReview, false);
    ui.persistPendingOperation(command);
    assert.equal(ui.state().reviewIncidentId, 7);
});
test('server REVIEW_REQUIRED keeps recovery locked', async () => {
    const store = storage();
    create(store).persistPendingOperation(command);
    const ui = create(store, scopeA, async () => ({ok:true, recovery_status:'REVIEW_REQUIRED', retry_authorized:false, incident_id:7}));
    assert.equal(await ui.reconcilePendingOperation(), false);
    assert.equal(ui.state().mutationNeedsReview, true);
});
test('actor-bound exact idempotency recovery clears the same-session gate', async () => {
    const store = storage();
    create(store).persistPendingOperation(command);
    const queries = [];
    const ui = create(store, scopeA, async req => {queries.push(req); return receipt();});
    assert.equal(await ui.reconcilePendingOperation(), true);
    assert.equal(ui.state().mutationNeedsReview, false);
    assert.equal(store.map.size, 0);
    assert.deepEqual(queries, [{action:'recover',incident_id:7,command_action:'assign',correlation_id:operationId,idempotency_key:command.idempotency_key}]);
});
test('matching correlation but wrong incident does not clear', async () => {
    const store = storage(); create(store).persistPendingOperation(command);
    assert.equal(await create(store, scopeA, async () => receipt(8)).reconcilePendingOperation(), false);
    assert.equal(store.map.size, 1);
});
test('matching correlation but wrong action does not clear', async () => {
    const store = storage(); create(store).persistPendingOperation(command);
    assert.equal(await create(store, scopeA, async () => receipt(7,'reopen')).reconcilePendingOperation(), false);
    assert.equal(store.map.size, 1);
});
test('RECORDED without journal UUID does not clear', async () => {
    const store = storage(); create(store).persistPendingOperation(command);
    const ui = create(store, scopeA, async () => ({
        recovery_status:'RECORDED', incident_id:7,
        command_action:'assign', retry_authorized:false
    }));
    assert.equal(await ui.reconcilePendingOperation(), false);
    assert.equal(store.map.size, 1);
});
test('server response claiming retry authorization cannot clear gate', async () => {
    const store = storage(); create(store).persistPendingOperation(command);
    const ui = create(store, scopeA, async () => ({
        ...receipt(), retry_authorized:true
    }));
    assert.equal(await ui.reconcilePendingOperation(), false);
    assert.equal(ui.state().mutationNeedsReview, true);
});
test('not-recorded response does not clear', async () => {
    const store = storage(); create(store).persistPendingOperation(command);
    assert.equal(await create(store, scopeA, async () => receipt(7,'assign','REVIEW_REQUIRED')).reconcilePendingOperation(), false);
});
test('readback failure preserves pending marker', async () => {
    const store = storage(); create(store).persistPendingOperation(command);
    const ui = create(store, scopeA, async () => {throw Error('read unavailable');});
    await assert.rejects(ui.reconcilePendingOperation());
    assert.equal(store.map.size, 1);
    assert.equal(ui.state().mutationNeedsReview, true);
});
test('duplicate pending command cannot overwrite the original key', () => {
    const store = storage(); const ui = create(store);
    ui.persistPendingOperation(command);
    assert.throws(() => ui.persistPendingOperation({...command,incident_id:8}));
    assert.equal(JSON.parse([...store.map.values()][0]).incident_id, 7);
});
test('storage unavailable on page load fails closed', () => {
    const ui = create(storage(new Map(), true));
    assert.equal(ui.state().mutationNeedsReview, true);
    assert.ok(ui.state().pendingStorageError instanceof Error);
});
test('storage unavailable on first write prevents issuing an operation', () => {
    const ui = create(storage(new Map(), true));
    assert.throws(() => ui.persistPendingOperation(command), /No s’ha desat|no es pot revisar l’emmagatzematge/);
});
test('corrupt pending command fails closed', () => {
    const store = storage(new Map([['sif:incident:pending:v1:' + scopeA, '{broken']]));
    assert.equal(create(store).state().mutationNeedsReview, true);
});
test('missing session scope fails closed for managers', () => {
    assert.equal(create(storage(), '').state().mutationNeedsReview, true);
});
test('read-only actor does not require command persistence', () => {
    assert.equal(create(storage(), '', async()=>({}), false).state().mutationNeedsReview, false);
});

test('panel session generates a dedicated opaque recovery namespace', () => {
    assert.ok(panelPage.includes("hash_hmac('sha256'"));
    assert.ok(panelPage.includes('session_id()'));
    assert.ok(panelPage.includes('data-pending-scope='));
    assert.ok(panelPage.includes("authenticated_at"));
});
test('operationBase persists only opaque command metadata before returning', () => {
    const from = source.indexOf('    function operationBase(action) {');
    const end = source.indexOf('    async function refreshAll()', from);
    const section = source.slice(from, end);
    assert.ok(from >= 0 && end > from);
    assert.ok(section.indexOf('persistPendingOperation(command)') <
        section.indexOf('return command;'));
    assert.ok(section.includes('idempotency_key:'));
});
test('manual readback cannot unlock merely because summary/list succeeded', () => {
    const section = source.slice(source.indexOf('    async function refreshAll('),
        source.indexOf('    rows.addEventListener('));
    assert.ok(section.includes('await reconcilePendingOperation()'));
    assert.ok(!section.includes('mutationNeedsReview = false'));
});
test('sign-out warns about pending operation and remains available', () => {
    assert.ok(source.includes('window.confirm(warning)'));
    assert.ok(source.includes("action: 'logout'"));
});

(async () => {
    let failed = 0;
    for (const [label, fn] of tests) {
        try { await fn(); console.log('PASS ' + label); }
        catch (error) { ++failed; console.error('FAIL ' + label + ': ' + error.message); }
    }
    console.log((tests.length-failed) + ' PASS / ' + failed + ' FAIL / ' + tests.length);
    process.exitCode = failed ? 1 : 0;
})().catch(error => { console.error(error); process.exitCode = 1; });
