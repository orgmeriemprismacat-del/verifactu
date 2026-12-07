'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
// Focused policy + wiring test. No DOM/browser, money, HTTP or database.
const src = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'alumnes-pagaments.js'), 'utf8');
const match = src.match(/function sifUc002HasConfirmedPaymentAck\(response, expectedInvoiceUuid\) \{[\s\S]*?\n\}/);
if (!match) throw new Error('Missing strict browser ACK guard');
const valid = vm.runInNewContext('(' + match[0] + ')');
const uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const invoiceUuid = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
const otherInvoiceUuid = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
const acknowledged = {
    ok: true, command_confirmed: true, recovery_required: false,
    uuid_payment: uuid, idempotency_reused: false, mutation_performed: true
};
let passes = 0;
function check(label, condition) {
    if (!condition) throw new Error('FAIL ' + label);
    ++passes; process.stdout.write('PASS ' + label + '\n');
}
check('typed ACK is accepted with expected invoice', valid(acknowledged, invoiceUuid) === true);
check('matching invoice in ACK is accepted', valid({...acknowledged, uuid_factura: invoiceUuid}, invoiceUuid) === true);
check('same invoice UUID with uppercase hex is accepted', valid({...acknowledged, uuid_factura: invoiceUuid.toUpperCase()}, invoiceUuid) === true);
check('idempotent replay ACK accepted', valid({...acknowledged, idempotency_reused: true, mutation_performed: false}, invoiceUuid) === true);
for (const [name, change] of Object.entries({
    'missing response': null,
    'other invoice UUID': {uuid_factura: otherInvoiceUuid},
    'invalid returned invoice UUID': {uuid_factura: 'not-a-uuid'},
    'null returned invoice UUID': {uuid_factura: null},
    'numeric returned invoice UUID': {uuid_factura: 1},
    'mere ok=true': {ok: true},
    'missing command_confirmed': {command_confirmed: undefined},
    'false command_confirmed': {command_confirmed: false},
    'truthy command_confirmed': {command_confirmed: 1},
    'missing UUID': {uuid_payment: undefined},
    'invalid UUID': {uuid_payment: 'not-a-uuid'},
    'nil UUID': {uuid_payment: '00000000-0000-0000-0000-000000000000'},
    'string reuse bit': {idempotency_reused: 'false'},
    'missing reused bit': {idempotency_reused: undefined},
    'missing mutation verdict': {mutation_performed: undefined},
    'null mutation verdict': {mutation_performed: null},
    'new CHARGE with false mutation': {mutation_performed: false},
    'replayed CHARGE with true mutation': {idempotency_reused: true, mutation_performed: true},
    'string mutation verdict': {mutation_performed: 'true'},
    'numeric mutation verdict': {mutation_performed: 1},
    'missing recovery flag': {recovery_required: undefined},
    'recovery required': {recovery_required: true},
    'false ok': {ok: false}
})) {
    // An isolated ok=true fixture must not inherit receipt/confirmation fields.
    const reply = change === null ? null : (name === 'mere ok=true' ? {ok: true} : {...acknowledged, ...change});
    check(name + ' cannot claim confirmed money', valid(reply, invoiceUuid) === false);
}
check('missing invoice context blocks an otherwise typed ACK', valid(acknowledged) === false);
check('invalid invoice context blocks an otherwise typed ACK', valid(acknowledged, 'wrong-invoice') === false);
check('foreign current invoice context blocks returned UUID', valid({...acknowledged, uuid_factura: invoiceUuid}, otherInvoiceUuid) === false);
const start = src.indexOf('function registerWorkspacePayment($form) {');
const end = src.indexOf('\nfunction renderReconciliation', start);
const code = src.slice(start, end);
const proof = code.indexOf('sifUc002HasConfirmedPaymentAck(response, uuid)');
const rotate = code.indexOf("$form.data('command', sifUuidV4());");
check('strict ACK occurs before command rotation', proof >= 0 && rotate > proof);
check('untrusted ok=true freezes the form', code.slice(proof, rotate).includes('sifUc002HoldUnknownPayment($form)'));
check('known no-mutation routing still handled separately',
    code.indexOf('response.mutation_performed === false') >= 0);
process.stdout.write('UC002 typed browser ACK: ' + passes + ' PASS / 0 FAIL\n');
