'use strict';
// Pure policy extraction and static wiring; no browser, payment POST or database.
const fs = require('fs');
const vm = require('vm');
const path = require('path');
const source = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'alumnes-pagaments.js'), 'utf8');
const policyStart = source.indexOf('function sifUc002DefinitiveNoMutation(');
const policyEnd = source.indexOf('function sifUc002HoldUnknownPayment(', policyStart);
if (policyStart < 0 || policyEnd < policyStart) throw new Error('UC002 guard missing');
const ctx = vm.createContext({});
vm.runInContext(source.slice(policyStart, policyEnd) +
    '\nthis.guard = sifUc002RequiresReconciliation;' +
    '\nthis.definitive = sifUc002DefinitiveNoMutation;', ctx);
const guard = ctx.guard;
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
    ['explicit release barrier 503', {ok: false, status: 'UNAVAILABLE', boundary: 'UC002_PRE_DISPATCH_503', mutation_performed: false, recovery_required: false}, 503, false],
    ['generic unavailable 503 stays ambiguous', {status: 'UNAVAILABLE'}, 503, true],
    ['incomplete 503 marker stays ambiguous', {status: 'UNAVAILABLE', boundary: 'UC002_PRE_DISPATCH_503'}, 503, true],
    ['ambiguous 503 even with marker', {status: 'UNAVAILABLE', boundary: 'UC002_PRE_DISPATCH_503', mutation_performed: null, recovery_required: true}, 503, true],
    ['invalid 503 no-mutation type stays ambiguous', {status: 'UNAVAILABLE', boundary: 'UC002_PRE_DISPATCH_503', mutation_performed: 'false', recovery_required: false}, 503, true],
    ['untyped validation 422 is ambiguous', {ok: false}, 422, true],
    ['untyped permission 403 is ambiguous', {ok: false}, 403, true],
    ['typed 200 no mutation', {ok: false, mutation_performed: false}, 200, false],
    ['typed validation 422 no mutation', {ok: false, mutation_performed: false}, 422, false],
    ['contradictory recovery true', {ok: false, mutation_performed: false, recovery_required: true}, 200, true],
    ['contradictory command confirmation', {ok: false, mutation_performed: false, command_confirmed: true}, 200, true],
    ['untyped 409 is ambiguous', {ok: false}, 409, true],
    ['generic 503 marked false is ambiguous', {ok: false, mutation_performed: false, recovery_required: false}, 503, true],
    ['generic 500 marked false is ambiguous', {ok: false, mutation_performed: false}, 500, true],
    ['string mutation false is ambiguous', {ok: false, mutation_performed: 'false'}, 422, true],
    ['untyped success-like 200 is ambiguous', {ok: true, uuid_payment: 'uuid'}, 200, true]
];
for (const [label, response, status, expected] of cases) {
    check(label, guard(response, status) === expected);
}
check('no-mutation is rejected if ok=true',
    ctx.definitive({ok: true, mutation_performed: false}, 200) === false);
check('only marked predispatch 503 can release a command',
    ctx.definitive({ok: false, mutation_performed: false, recovery_required: false}, 503) === false);
const fnStart = source.indexOf('function registerWorkspacePayment($form) {');
const fnEnd = source.indexOf('\nfunction renderReconciliation', fnStart);
check('payment form handler exists', fnStart >= 0 && fnEnd > fnStart);
const handler = source.slice(fnStart, fnEnd);
check('recovery mode blocks repeated submits', handler.includes("data('sif-recovery-required') === true"));
check('untyped DONE acknowledgement holds the form', handler.includes('!sifUc002HasConfirmedPaymentAck(response, uuid)') && handler.includes('sifUc002HoldUnknownPayment($form);'));
check('DONE rejection requires typed non-mutation before clearing',
    handler.includes('sifUc002DefinitiveNoMutation(response, 200)'));
check('ambiguous FAIL path holds the form', handler.includes('sifUc002RequiresReconciliation(response, xhr.status)') && handler.includes('sifUc002HoldUnknownPayment($form);'));
const holdStart = source.indexOf('function sifUc002HoldUnknownPayment($form) {');
const holdEnd = source.indexOf('\nfunction registerWorkspacePayment', holdStart);
const hold = source.slice(holdStart, holdEnd);
check('recovery holds original command and disables inputs', hold.includes("data('command')") &&
      hold.includes("data('sif-recovery-required', true)") && hold.includes("prop('disabled', true)"));
check('recovery does not dispatch or create a new command', !hold.includes('sifAjaxJson(') && !hold.includes('sifUuidV4('));
const preDispatch = fs.readFileSync(path.join(__dirname, '..', 'app', 'ajax', 'alumnes', 'efectuarPagament.php'), 'utf8');
const stop = preDispatch.indexOf('http_response_code(503);');
const marker = preDispatch.indexOf('"boundary"=>"UC002_PRE_DISPATCH_503"');
const returnAt = preDispatch.indexOf('return;', stop);
const controllerBoot = preDispatch.indexOf("require_once $root . '/Uc002PaymentActionPolicy.php';");
check('local 503 marker is before return and any controller execution',
    stop >= 0 && marker > stop && returnAt > marker && controllerBoot > returnAt);
check('local 503 has typed no-mutation and no-recovery',
    preDispatch.slice(stop, returnAt).includes('"mutation_performed"=>false') &&
    preDispatch.slice(stop, returnAt).includes('"recovery_required"=>false'));
// Keep PHP's exception boundary and the browser's release policy aligned.
const failureSource = fs.readFileSync(
    path.join(__dirname, '..', 'app', 'Uc002PaymentFailureOutcome.php'), 'utf8'
);
const postDispatch = failureSource.indexOf('if ($dispatchStarted) {');
const releaseConditional = failureSource.indexOf('...($status === 503 ? [');
check('only proven predispatch PHP 503 produces the browser release marker',
    postDispatch >= 0 && releaseConditional > postDispatch
    && failureSource.includes("'status' => 'UNAVAILABLE'")
    && failureSource.includes("'boundary' => 'UC002_PRE_DISPATCH_503'")
    && preDispatch.includes('Uc002PaymentFailureOutcome::fromThrowable($exception, $dispatchStarted)'));
check('postdispatch PHP uncertainty never carries a definite no-mutation marker',
    failureSource.slice(postDispatch, releaseConditional).includes("'mutation_performed' => null")
    && failureSource.slice(postDispatch, releaseConditional).includes("'recovery_required' => true")
    && failureSource.slice(postDispatch, releaseConditional).includes("'PAYMENT_RESULT_UNCONFIRMED'"));

process.stdout.write('UC002 ambiguous UI: ' + passed + ' PASS / 0 FAIL\n');
