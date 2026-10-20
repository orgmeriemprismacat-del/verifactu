'use strict';
// Pure policy extraction and static wiring; no browser, payment POST or database.
const fs = require('fs');
const vm = require('vm');
const path = require('path');
const source = fs.readFileSync(path.join(__dirname, '..', 'js', 'alumnes-pagaments.js'), 'utf8');
const match = source.match(/function sifUc002RequiresReconciliation\(response, httpStatus\) \{[\s\S]*?\n\}/);
if (!match) throw new Error('UC002 ambiguous payment guard missing');
const guard = vm.runInNewContext('(' + match[0] + ')');
let passed = 0;
const check = (label, condition) => {
    if (!condition) throw new Error('FAIL ' + label);
    ++passed;
    process.stdout.write('PASS ' + label + '\n');
};
const cases = [
    ['explicit ambiguous 409', {recovery_required: true, mutation_performed: null}, 409, true],
    ['explicit ambiguous 502', {recovery_required: true, mutation_performed: null}, 502, true],
    ['network timeout', {}, 0, true],
    ['gateway 502', {}, 502, true],
    ['gateway 504', {}, 504, true],
    ['server 500', {}, 500, true],
    ['explicit release barrier 503', {status: 'UNAVAILABLE'}, 503, false],
    ['normal validation 422', {ok: false}, 422, false],
    ['permission 403', {ok: false}, 403, false],
    ['reconciliation 200 false', {ok: false, mutation_performed: false}, 200, false],
    ['successful 200', {ok: true, uuid_payment: 'uuid'}, 200, false]
];
for (const [label, response, status, expected] of cases) {
    check(label, guard(response, status) === expected);
}
const fnStart = source.indexOf('function registerWorkspacePayment($form) {');
const fnEnd = source.indexOf('\nfunction renderReconciliation', fnStart);
check('payment form handler exists', fnStart >= 0 && fnEnd > fnStart);
const handler = source.slice(fnStart, fnEnd);
check('recovery mode blocks repeated submits', handler.includes("data('sif-recovery-required') === true"));
check('ambiguous DONE path holds the form', handler.includes('sifUc002RequiresReconciliation(response, 200)') && handler.includes('sifUc002HoldUnknownPayment($form);'));
check('ambiguous FAIL path holds the form', handler.includes('sifUc002RequiresReconciliation(response, xhr.status)') && handler.includes('sifUc002HoldUnknownPayment($form);'));
const holdStart = source.indexOf('function sifUc002HoldUnknownPayment($form) {');
const holdEnd = source.indexOf('\nfunction registerWorkspacePayment', holdStart);
const hold = source.slice(holdStart, holdEnd);
check('recovery holds original command and disables inputs', hold.includes("data('command')") &&
      hold.includes("data('sif-recovery-required', true)") && hold.includes("prop('disabled', true)"));
check('recovery does not dispatch or create a new command', !hold.includes('sifAjaxJson(') && !hold.includes('sifUuidV4('));
process.stdout.write('UC002 ambiguous UI: ' + passed + ' PASS / 0 FAIL\n');
