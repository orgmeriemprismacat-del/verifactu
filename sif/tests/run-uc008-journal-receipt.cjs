'use strict';

// Tests the exact functions extracted from production app.js using synthetic
// readbacks. No DOM, HTTP, DB, secret, fiscal operation or auto retry.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/sif/incidencies/app.js'), 'utf8');
const begin = source.indexOf('    async function verifyMutationReceipt(');
const end = source.indexOf('    function validSummary(', begin);
assert.ok(begin >= 0 && end > begin, 'Canonical receipt functions missing');
const functions = source.slice(begin, end);

function create(response, options = {}) {
    const readbacks = [];
    const alerts = [];
    let refreshed = 0;
    const read = async payload => {
        readbacks.push(payload);
        return response(payload);
    };
    const compiled = new Function('call', 'showAlert', 'hideAlert', 'refreshAll', 'options',
        'let currentIncidentId = 7; let mutationInFlight = false;'
        + 'let mutationNeedsReview = false; let reviewIncidentId = null; let durableServerBlocked = false;'
        + 'const commandTypes = {assign: "ASSIGN"};'
        + 'let pendingOperation = options.pending ? {incident_id:7,action:"assign",correlation_id:"synthetic-correlation"} : null;'
        + 'let pendingStorageError = null;'
        + 'function clearPendingOperation(){'
        + 'if(options.clearFails) return false;pendingOperation=null;'
        + 'mutationNeedsReview=false;reviewIncidentId=null;return true;}'
        + functions + '\nreturn {runMutation, setSelected: id => {currentIncidentId=id;},'
        + 'state: () => ({mutationNeedsReview, reviewIncidentId, mutationInFlight})};'
    );
    const panel = compiled(read, (message, type) => alerts.push({message, type}), () => {},
        async () => {++refreshed; return true;}, options);
    return {
        ...panel,
        readbacks,
        alerts,
        refreshes: () => refreshed,
        success: () => alerts.some(a => a.type === 'success')
    };
}
async function confirmed(panel, actionId = 'saved-action') {
    await panel.runMutation(async () => ({ok: true, incident_id: 7, uuid_action: actionId}),
        'Assignació registrada.');
}
function errorWithStatus(code) {
    const error = new Error('Synthetic status ' + code);
    error.status = code;
    return error;
}

const tests = [];
function test(name, fn) { tests.push([name, fn]); }

test('exact incident journal receipt confirms the mutation', async () => {
    const panel = create(() => ({incident: {ID: 7}, actions: [{UUID_ACTION: 'saved-action'}]}));
    await confirmed(panel);
    assert.equal(panel.success(), true);
    assert.equal(panel.refreshes(), 1);
    assert.equal(panel.state().mutationNeedsReview, false);
    assert.deepEqual(panel.readbacks, [{action: 'view', incident_id: 7}]);
});
test('missing journal row is not success', async () => {
    const panel = create(() => ({incident: {ID: 7}, actions: []}));
    await confirmed(panel);
    assert.equal(panel.success(), false);
    assert.equal(panel.state().mutationNeedsReview, true);
    assert.equal(panel.state().reviewIncidentId, 7);
});
test('wrong journal UUID is not success', async () => {
    const panel = create(() => ({incident: {ID: 7}, actions: [{UUID_ACTION: 'other'}]}));
    await confirmed(panel);
    assert.equal(panel.state().mutationNeedsReview, true);
});
test('journal of a different incident is not success', async () => {
    const panel = create(() => ({incident: {ID: 8}, actions: [{UUID_ACTION: 'saved-action'}]}));
    await confirmed(panel);
    assert.equal(panel.state().mutationNeedsReview, true);
});
test('HTTP 403 after acknowledged write remains uncertain', async () => {
    const panel = create(() => {throw errorWithStatus(403);});
    await confirmed(panel);
    assert.equal(panel.state().mutationNeedsReview, true);
    assert.equal(panel.state().reviewIncidentId, 7);
});
test('HTTP 401 after acknowledged write remains uncertain', async () => {
    const panel = create(() => {throw errorWithStatus(401);});
    await confirmed(panel);
    assert.equal(panel.state().mutationNeedsReview, true);
});
test('HTTP 500 after acknowledged write remains uncertain', async () => {
    const panel = create(() => {throw errorWithStatus(500);});
    await confirmed(panel);
    assert.equal(panel.state().mutationNeedsReview, true);
});
test('definitive 422 during write does not impersonate commit', async () => {
    const panel = create(() => {throw new Error('Readback must not be called');});
    await panel.runMutation(async () => {throw errorWithStatus(422);}, 'Success');
    assert.equal(panel.state().mutationNeedsReview, false);
    assert.equal(panel.readbacks.length, 0);
});
test('local pre-dispatch crypto failure is not an uncertain SIF write', async () => {
    const panel = create(() => { throw Error('readback must not happen'); });
    await panel.runMutation(() => { throw Error('Synthetic secure random generator unavailable'); },
        'Success');
    assert.equal(panel.state().mutationNeedsReview, false);
    assert.equal(panel.state().mutationInFlight, false);
    assert.equal(panel.readbacks.length, 0);
    assert.match(panel.alerts.at(-1).message, /secure random generator unavailable/);
});
test('failed pending-marker cleanup preserves the evidence form', async () => {
    const panel = create(() => ({incident:{ID:7},actions:[{
        UUID_ACTION:'saved-action',
        ACTION_TYPE:'ASSIGN',
        CORRELATION_ID:'synthetic-correlation'
    }]}), {pending:true,clearFails:true});
    let resets=0;
    await panel.runMutation(async () => ({incident_id:7,uuid_action:'saved-action'}),
        'Success', {reset(){resets++;}});
    assert.equal(resets,0);
    assert.equal(panel.state().mutationNeedsReview,true);
    assert.equal(panel.success(),false);
});
test('successful cleanup permits evidence form reset after journal confirmation', async () => {
    const panel = create(() => ({incident:{ID:7},actions:[{
        UUID_ACTION:'saved-action',
        ACTION_TYPE:'ASSIGN',
        CORRELATION_ID:'synthetic-correlation'
    }]}), {pending:true});
    let resets=0;
    await panel.runMutation(async () => ({incident_id:7,uuid_action:'saved-action'}),
        'Success', {reset(){resets++;}});
    assert.equal(resets,1);
    assert.equal(panel.state().mutationNeedsReview,false);
    assert.equal(panel.success(),true);
});
test('server acknowledgement without UUID remains uncertain', async () => {
    const panel = create(() => ({incident: {ID: 7}, actions: []}));
    await panel.runMutation(async () => ({ok: true, incident_id: 7}), 'Success');
    assert.equal(panel.state().mutationNeedsReview, true);
    assert.equal(panel.readbacks.length, 0);
});
test('switching to another incident still validates original receipt', async () => {
    let release;
    const panel = create(() => ({incident: {ID: 7}, actions: [{UUID_ACTION: 'saved-action'}]}));
    const running = panel.runMutation(() => new Promise(resolve => {release = resolve;}),
        'Assignació registrada.');
    panel.setSelected(8);
    release({incident_id: 7, uuid_action: 'saved-action'});
    await running;
    assert.equal(panel.success(), true);
    assert.equal(panel.readbacks[0].incident_id, 7);
    assert.match(panel.alerts.at(-1).message, /incidència #7.*una altra incidència/);
});

(async () => {
    let failures = 0;
    for (const [name, fn] of tests) {
        try {
            await fn();
            console.log('PASS ' + name);
        } catch (err) {
            ++failures;
            console.error('FAIL ' + name + ': ' + err.message);
        }
    }
    console.log((tests.length - failures) + ' PASS / ' + failures + ' FAIL / ' + tests.length);
    process.exitCode = failures ? 1 : 0;
})().catch(err => {console.error(err); process.exitCode = 1;});
