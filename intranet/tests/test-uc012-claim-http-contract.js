'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const contract = require('../public/js/uc012-claim-http-contract.js');
const batches = require('../public/js/uc012-claim-batch-result.js');
const U = {
    case: '00000001-0000-4000-8000-000000000001',
    event: '00000002-0000-4000-8000-000000000002',
    notification: '00000003-0000-4000-8000-000000000003',
    attempt: '00000004-0000-4000-8000-000000000004',
    request: '00000005-0000-4000-8000-000000000005'
};
const expected = () => ({stage: 'FIRST', inscriptionId: '42', requestId: U.request});
const confirmed = () => ({
    schema: 'uc012.claim-result.v1', stage: 'FIRST', inscription_id: '42',
    request_id: U.request, result: 'CONFIRMED',
    evidence: {uuid_case: U.case, uuid_event: U.event, uuid_notification: U.notification,
        uuid_delivery_attempt: U.attempt, event_result: 'APPLIED', delivery_status: 'SENT'}
});
const noAction = () => ({schema: 'uc012.claim-result.v1', stage: 'FIRST', inscription_id: '42',
    request_id: U.request, result: 'NO_ACTION', no_side_effects: true,
    reason: 'BLOCKED_BEFORE_MUTATION'});
const response = body => ({status: 200, contentType: 'application/json; charset=utf-8', body});
function verdict(body, e = expected()) { return contract.classify(response(body), e); }

test('confirmed requires all durable evidence fields', () => assert.equal(verdict(confirmed()), 'confirmed'));
test('no-action explicitly before any mutation is rejected', () => assert.equal(verdict(noAction()), 'rejected'));
test('case insensitive MIME, not JSON body', () => assert.equal(contract.classify({...response(confirmed()), contentType: 'Application/JSON'}, expected()), 'confirmed'));
test('numeric expected id canonical matches response', () => assert.equal(verdict(confirmed(), {...expected(), inscriptionId: 42}), 'confirmed'));
test('HTTP 204 cannot be confirmed', () => assert.equal(contract.classify({...response(confirmed()), status: 204}, expected()), 'ambiguous'));
test('HTTP 409 with valid confirmation cannot be confirmed', () => assert.equal(contract.classify({...response(confirmed()), status: 409}, expected()), 'ambiguous'));
test('HTTP 500 and valid body are ambiguous', () => assert.equal(contract.classify({...response(confirmed()), status: 500}, expected()), 'ambiguous'));
test('wrong HTML MIME is ambiguous', () => assert.equal(contract.classify({...response(confirmed()), contentType: 'text/html'}, expected()), 'ambiguous'));
test('vendor +json MIME is not promised by v1', () => assert.equal(contract.classify({...response(confirmed()), contentType: 'application/problem+json'}, expected()), 'ambiguous'));
test('body is string success HTML: ambiguous', () => assert.equal(verdict('OK'), 'ambiguous'));
test('empty/null body ambiguous', () => assert.equal(verdict(null), 'ambiguous'));
test('JSON array ambiguous', () => assert.equal(verdict([]), 'ambiguous'));
test('mismatched schema ambiguous', () => assert.equal(verdict({...confirmed(), schema: 'uc012.claim-result.v2'}), 'ambiguous'));
test('mismatched inscription ambiguous', () => assert.equal(verdict({...confirmed(), inscription_id: '43'}), 'ambiguous'));
test('leading-zero inscription ambiguous', () => assert.equal(verdict({...confirmed(), inscription_id: '042'}), 'ambiguous'));
test('mismatched stage ambiguous', () => assert.equal(verdict({...confirmed(), stage: 'FINAL'}), 'ambiguous'));
test('mismatched request UUID ambiguous', () => assert.equal(verdict({...confirmed(), request_id: U.case}), 'ambiguous'));
test('malformed trusted request id fails closed', () => assert.equal(verdict(confirmed(), {...expected(), requestId: 'bad'}), 'ambiguous'));
test('invalid trusted stage fails closed', () => assert.equal(verdict(confirmed(), {...expected(), stage: 'FAKE'}), 'ambiguous'));
test('malformed expectation keys fail closed', () => assert.equal(verdict(confirmed(), {...expected(), attacker: true}), 'ambiguous'));
test('missing evidence is ambiguous', () => {const b=confirmed(); delete b.evidence; assert.equal(verdict(b), 'ambiguous');});
test('missing event UUID ambiguous', () => {const b=confirmed(); delete b.evidence.uuid_event; assert.equal(verdict(b), 'ambiguous');});
test('invalid event UUID ambiguous', () => {const b=confirmed(); b.evidence.uuid_event = 'x'; assert.equal(verdict(b), 'ambiguous');});
test('delivery SENDING ambiguous', () => {const b=confirmed(); b.evidence.delivery_status='SENDING'; assert.equal(verdict(b), 'ambiguous');});
test('delivery FAILED ambiguous', () => {const b=confirmed(); b.evidence.delivery_status='FAILED'; assert.equal(verdict(b), 'ambiguous');});
test('event REQUESTED ambiguous', () => {const b=confirmed(); b.evidence.event_result='REQUESTED'; assert.equal(verdict(b), 'ambiguous');});
test('extra confirmed evidence field ambiguous', () => {const b=confirmed(); b.evidence.attacker = true; assert.equal(verdict(b), 'ambiguous');});
test('extra confirmed root field ambiguous', () => assert.equal(verdict({...confirmed(), debug: true}), 'ambiguous'));
test('rejected without no_side_effects: ambiguous', () => {const b=noAction(); delete b.no_side_effects; assert.equal(verdict(b), 'ambiguous');});
test('rejected false no_side_effects: ambiguous', () => assert.equal(verdict({...noAction(), no_side_effects: false}), 'ambiguous'));
test('rejected ambiguous reason: ambiguous', () => assert.equal(verdict({...noAction(), reason:'ALREADY_SENT'}), 'ambiguous'));
test('no-action with evidence field fails closed', () => assert.equal(verdict({...noAction(), evidence: confirmed().evidence}), 'ambiguous'));
test('declared AMBIGUOUS stays ambiguous', () => assert.equal(verdict({...confirmed(), result:'AMBIGUOUS'}), 'ambiguous'));
test('declared FAILED stays ambiguous', () => assert.equal(verdict({...confirmed(), result:'FAILED'}), 'ambiguous'));
test('unknown result stays ambiguous', () => assert.equal(verdict({...confirmed(), result:'OK'}), 'ambiguous'));
test('HTTP response lacks contentType: ambiguous', () => assert.equal(contract.classify({status:200,body:confirmed()},expected()),'ambiguous'));
test('response has unexpected metadata: ambiguous', () => assert.equal(contract.classify({...response(confirmed()), origin:'evil'},expected()),'ambiguous'));
test('prototype polluted body not accepted', () => assert.equal(verdict(Object.assign(Object.create({result:'CONFIRMED'}), confirmed())), 'ambiguous'));
test('response with non-plain prototype is rejected', () => assert.equal(contract.classify(Object.assign(Object.create({x:true}),response(confirmed())),expected()),'ambiguous'));
test('settleFromHttp uses batch result and waits all IDs', () => {
    const batch = batches.create([41,42]);
    const result = contract.settleFromHttp(batch, '42', response(confirmed()), expected());
    assert.deepEqual(result.pending, ['41']); assert.deepEqual(result.confirmed,['42']);
    assert.equal(result.allConfirmed,false);
});
test('settleFromHttp defaults HTML to ambiguous and never success', () => {
    const batch = batches.create([42]);
    const result = contract.settleFromHttp(batch,42,{status:200, contentType:'text/html',body:'OK'},expected());
    assert.deepEqual(result.ambiguous,['42']); assert.equal(result.allConfirmed,false);
});
test('settleFromHttp refuses mismatched expected ID before mutating', () => {
    const batch = batches.create([42]);
    assert.throws(() => contract.settleFromHttp(batch,42,response(confirmed()),{...expected(),inscriptionId:'43'}),/Untrusted/);
    assert.deepEqual(batch.snapshot().pending,['42']);
});
test('settleFromHttp rejects unknown batch tracker', () => assert.throws(()=>contract.settleFromHttp({},42,response(confirmed()),expected()),/tracker/));
