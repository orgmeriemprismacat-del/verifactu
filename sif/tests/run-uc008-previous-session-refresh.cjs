'use strict';

// Execute the exact refreshAll and pending-operation helpers from app.js.
// Browser/Storage/HTTP are synthetic. No DB, network or mutation calls.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/sif/incidencies/app.js'), 'utf8');
function extract(start, end) {
    const a = source.indexOf(start), b = source.indexOf(end, a);
    assert.ok(a >= 0 && b > a, 'Canonical SIF panel functions missing');
    return source.slice(a, b);
}
const helpers = extract('    const pendingScope = ', '    const esc = ');
const refresh = extract('    async function refreshAll(', '    rows.addEventListener(');
const correlation = '12345678-1234-4234-9234-123456789abc';
const scopeA = 'a'.repeat(32), scopeB = 'b'.repeat(32), scopeC = 'c'.repeat(32);
const command = {version: 1, incident_id: 7, action: 'assign',
    correlation_id: correlation, idempotency_key: 'PANEL|ASSIGN|7|' + correlation};
const previousKey = scope => 'sif:incident:pending:v1:' + scope;

function storage(data) {
    return {
        data,
        get length() { return data.size; },
        key(index) { return [...data.keys()][index] ?? null; },
        getItem(key) { return data.get(key) ?? null; },
        setItem(key, value) { data.set(key, value); },
        removeItem(key) { data.delete(key); }
    };
}
const recorded = (id=7, action='assign') => ({
    ok: true, recovery_status: 'RECORDED', retry_authorized: false,
    incident_id: id, command_action: action,
    uuid_action: '87654321-9876-4876-9876-123456789abc'
});
const unconfirmed = () => ({
    ok: true, recovery_status: 'REVIEW_REQUIRED', retry_authorized: false, incident_id: 7
});
function fixture(entries, response = async () => recorded(), scope = scopeB) {
    const data = new Map(entries), requests = [], alerts = [];
    const call = async request => {
        requests.push(request);
        assert.equal(request.action, 'recover', 'readback must never write');
        return response(request);
    };
    const compiled = new Function(
        'app', 'canManage', 'sessionStorage', 'call', 'showAlert', 'hideAlert',
        'loadSummary', 'loadList', 'loadDetail',
        'let mutationNeedsReview=false;let reviewIncidentId=null;'
        + 'let mutationInFlight=false;let currentIncidentId=null;'
        + 'const durablePrepare=false;let durableServerBlocked=false;'
        + helpers + refresh
        + '\nreturn {refreshAll, state:()=>({mutationNeedsReview,reviewIncidentId,pendingStorageError,pendingOperation})};'
    );
    const panel = compiled({dataset:{pendingScope:scope}}, true, storage(data),
        call, (message, type) => alerts.push({message, type}), () => {}, async () => {},
        async () => {}, async () => true);
    return {data, requests, alerts, ...panel};
}
const testCases = [];
const test = (name, fn) => testCases.push([name, fn]);
const marker = (scope, value=command) => [previousKey(scope), JSON.stringify(value)];

test('refresh confirms previous login without sending a new mutation', async () => {
    const f=fixture([marker(scopeA)]);
    assert.equal(f.state().mutationNeedsReview,true);
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.state().mutationNeedsReview,false);
    assert.equal(f.data.size,0);
    assert.deepEqual(f.requests,[{action:'recover', incident_id:7,
        command_action:'assign', correlation_id:correlation,
        idempotency_key:command.idempotency_key}]);
    assert.equal(f.alerts.at(-1).type,'success');
});
test('unconfirmed previous login stays blocked after refresh', async () => {
    const f=fixture([marker(scopeA)],async()=>unconfirmed());
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.data.size,1);
    assert.equal(f.state().mutationNeedsReview,true);
    assert.match(f.alerts.at(-1).message,/No s’ha pogut confirmar/);
});
test('server actor denial keeps foreign marker and blocks all new actions', async () => {
    const f=fixture([marker(scopeA)],async()=>{throw Object.assign(new Error('denied'),{status:403});});
    assert.equal(await f.refreshAll(),false);
    assert.equal(f.data.size,1);
    assert.equal(f.state().mutationNeedsReview,true);
});
test('corrupt prior-session marker prevents any recovery request', async () => {
    const f=fixture([[previousKey(scopeA),'not-json']],async()=>recorded());
    assert.equal(await f.refreshAll(),false);
    assert.equal(f.requests.length,0);
    assert.equal(f.data.size,1);
    assert.equal(f.state().mutationNeedsReview,true);
});
test('wrong command type cannot confirm an older operation', async () => {
    const f=fixture([marker(scopeA)],async()=>recorded(7,'reopen'));
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.data.size,1);
    assert.equal(f.state().mutationNeedsReview,true);
});
test('RECORDED without ok true cannot unlock during auto refresh', async () => {
    const f=fixture([marker(scopeA)],async()=> {
        const x=recorded(); delete x.ok; return x;
    });
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.data.size,1);
    assert.equal(f.state().mutationNeedsReview,true);
});
test('two recorded old sessions require two exact readbacks', async () => {
    const another={...command,incident_id:8,idempotency_key:'PANEL|ASSIGN|8|'+correlation};
    const f=fixture([marker(scopeA),marker(scopeC,another)],
        async req=>recorded(req.incident_id));
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.requests.length,2);
    assert.equal(f.data.size,0);
    assert.equal(f.state().mutationNeedsReview,false);
});
test('only the first confirmed old marker may be removed', async () => {
    const another={...command,incident_id:8,idempotency_key:'PANEL|ASSIGN|8|'+correlation};
    const f=fixture([marker(scopeA),marker(scopeC,another)],
        async req=>req.incident_id===7?recorded():unconfirmed());
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.requests.length,2);
    assert.equal(f.data.size,1);
    assert.ok(f.data.has(previousKey(scopeC)));
    assert.equal(f.state().mutationNeedsReview,true);
});
test('current-session command still blocks after older one is confirmed', async () => {
    const f=fixture([marker(scopeA),marker(scopeB)]);
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.data.size,1);
    assert.ok(f.data.has(previousKey(scopeB)));
    assert.equal(f.state().mutationNeedsReview,true);
    assert.notEqual(f.alerts.at(-1).type,'success');
    assert.match(f.alerts.at(-1).message,/sessió actual/);
});
test('unrelated browser storage keys do not need any SIF recovery', async () => {
    const f=fixture([['unrelated:setting','synthetic']]);
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.requests.length,0);
    assert.equal(f.state().mutationNeedsReview,false);
});
test('a successful lookup cannot cause a second mutation POST', async () => {
    const f=fixture([marker(scopeA)]);
    await f.refreshAll();
    assert.ok(f.requests.every(req=>req.action==='recover'));
});

(async () => {
    let fail=0;
    for(const [name,fn] of testCases) {
        try { await fn(); console.log('PASS '+name); }
        catch(error) { fail++; console.error('FAIL '+name+': '+error.message); }
    }
    console.log((testCases.length-fail)+' PASS / '+fail+' FAIL / '+testCases.length);
    process.exitCode=fail?1:0;
})().catch(error=>{console.error(error);process.exitCode=1;});
