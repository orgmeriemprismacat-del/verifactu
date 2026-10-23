'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

// Executes the exact production logout handler extracted from the candidate.
// No real session, browser navigation, network, database or credentials.
const source = fs.readFileSync(path.join(__dirname, '../public/sif/incidencies/app.js'), 'utf8');
const first = source.indexOf("    document.getElementById('logout').addEventListener('click', async () => {");
const last = source.indexOf("\n\n    refreshAll();", first);
assert.ok(first >= 0 && last > first, 'SIF logout handler missing');
const handlerSource = source.slice(first, last);

async function scenario(options = {}) {
    let handler = null;
    const alerts = [];
    const calls = [];
    let warningCount = 0;
    const window = {
        location: {href: 'still-in-SIF'},
        ...(!options.noConfirm && {
            confirm(message) { ++warningCount; assert.match(message, /no la cancel·la/); return options.confirm ?? true; }
        })
    };
    const document = {
        getElementById(id) {
            assert.equal(id, 'logout');
            return {addEventListener(type, callback) {
                assert.equal(type, 'click');
                handler = callback;
            }};
        }
    };
    const call = async data => {
        calls.push(data);
        if (options.rejectLogout) throw new Error('synthetic network error');
        return {ok: true};
    };
    const showAlert = message => alerts.push(message);
    const intranetUrl = route => 'https://intranet-dev.prisma.cat' + route;
    const factory = new Function('document', 'window', 'call', 'showAlert', 'intranetUrl',
        'mutationInFlight', 'mutationNeedsReview', 'pendingOperation',
        handlerSource + '\nreturn true;');
    factory(document, window, call, showAlert, intranetUrl, options.inFlight ?? false,
        options.needsReview ?? false, options.pending ?? null);
    assert.equal(typeof handler, 'function');
    await handler();
    return {href:window.location.href, calls, alerts, warningCount, pending:options.pending};
}

const tests = [];
const test = (name, fn) => tests.push([name, fn]);

test('confirmed logout without pending operation navigates to Intranet', async () => {
    const result = await scenario();
    assert.equal(result.href, 'https://intranet-dev.prisma.cat/sif-verifactu.php');
    assert.deepEqual(result.calls, [{action: 'logout'}]);
    assert.equal(result.warningCount, 0);
});
test('logout transport failure does not look like successful logout', async () => {
    const result = await scenario({rejectLogout:true});
    assert.equal(result.href, 'still-in-SIF');
    assert.equal(result.calls.length, 1);
    assert.match(result.alerts[0], /No s’ha confirmat/);
});
test('pending operation with declined warning cannot logout', async () => {
    const pending = {idempotency_key:'opaque-synthetic'};
    const result = await scenario({pending,confirm:false});
    assert.equal(result.href, 'still-in-SIF');
    assert.equal(result.calls.length, 0);
    assert.equal(result.warningCount, 1);
    assert.strictEqual(result.pending, pending);
});
test('pending operation with confirmed warning can logout but is not cancelled', async () => {
    const pending = {idempotency_key:'opaque-synthetic'};
    const result = await scenario({pending,confirm:true});
    assert.equal(result.href, 'https://intranet-dev.prisma.cat/sif-verifactu.php');
    assert.equal(result.warningCount, 1);
    assert.deepEqual(result.calls, [{action:'logout'}]);
    assert.strictEqual(result.pending, pending);
});
test('pending operation plus failed server logout remains on SIF', async () => {
    const result = await scenario({pending:{incident_id:7},confirm:true,rejectLogout:true});
    assert.equal(result.href, 'still-in-SIF');
    assert.equal(result.warningCount, 1);
    assert.match(result.alerts[0], /No s’ha confirmat/);
});
test('missing confirm capability cannot silently discard pending warning', async () => {
    const result = await scenario({pending:{incident_id:7},noConfirm:true});
    assert.equal(result.href, 'still-in-SIF');
    assert.equal(result.calls.length, 0);
    assert.match(result.alerts[0], /No es pot confirmar/);
});
test('pending mutation in flight asks for confirmation', async () => {
    const result = await scenario({inFlight:true,confirm:false});
    assert.equal(result.href, 'still-in-SIF');
    assert.equal(result.calls.length, 0);
    assert.equal(result.warningCount, 1);
});
test('review required still permits explicitly confirmed signout', async () => {
    const result = await scenario({needsReview:true,confirm:true});
    assert.equal(result.href, 'https://intranet-dev.prisma.cat/sif-verifactu.php');
    assert.equal(result.warningCount, 1);
});
test('review required plus failed signout preserves page', async () => {
    const result = await scenario({needsReview:true,confirm:true,rejectLogout:true});
    assert.equal(result.href, 'still-in-SIF');
    assert.match(result.alerts[0], /No s’ha confirmat/);
});

(async () => {
    let failed = 0;
    for (const [name, fn] of tests) {
        try { await fn(); console.log('PASS ' + name); }
        catch (e) { failed++; console.error('FAIL ' + name + ': ' + e.message); }
    }
    console.log((tests.length-failed) + ' PASS / ' + failed + ' FAIL / ' + tests.length);
    process.exitCode = failed ? 1 : 0;
})().catch(e => {console.error(e); process.exitCode = 1;});
