'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
// Pure invoice-lock functions from the canonical JS + static wiring checks.
// No DOM, session storage, HTTP, MySQL, payment, email or production flags.
const src = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'alumnes-pagaments.js'), 'utf8');
const start = src.indexOf('// UC-002 invoice-local fence:');
const finish = src.indexOf('// END UC-002 invoice-local fence.', start);
if (start < 0 || finish <= start) throw new Error('Missing invoice command fence');
const block = src.slice(start, finish + '// END UC-002 invoice-local fence.'.length);
const journalMap = new Map();
const storage = {
    getItem: key => journalMap.has(key) ? journalMap.get(key) : null,
    setItem: (key, value) => journalMap.set(key, value),
    removeItem: key => journalMap.delete(key)
};
const ctx = vm.createContext({window: {sessionStorage: storage}});
vm.runInContext(block + '\nthis.fence = {get: sifUc002ExistingCommand, track: sifUc002TrackInFlight, unknown: sifUc002MarkUnknown, clear: sifUc002ClearKnown};', ctx);
const f = ctx.fence;
const uuidA = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const uuidB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
const commandA = '11111111-1111-4111-8111-111111111111';
const commandB = '22222222-2222-4222-8222-222222222222';
let count = 0;
function check(label, condition) {
    if (!condition) throw new Error('FAIL ' + label);
    ++count; process.stdout.write('PASS ' + label + '\n');
}
check('no pending command initially', f.get(uuidA) === null);
check('reject missing invoice', f.track('', commandA) === false);
check('reject malformed invoice', f.track('not-a-uuid', commandA) === false);
check('reject missing command', f.track(uuidA, '') === false);
check('reject malformed command', f.track(uuidA, 'bad') === false);
check('first invoice request allowed', f.track(uuidA, commandA) === true);
check('pre-dispatch reservation exists in same-tab storage',
    JSON.parse(journalMap.get('uc002-invoice-command-v1:' + uuidA)).command === commandA);
check('same command cannot dispatch while in flight', f.track(uuidA, commandA) === false);
check('different command cannot dispatch on same invoice', f.track(uuidA, commandB) === false);
check('newly opened form gets same command', f.get(uuidA).command === commandA);
check('inflight state is explicit', f.get(uuidA).state === 'IN_FLIGHT');
check('different invoice can proceed', f.track(uuidB, commandB) === true);
f.unknown(uuidA, commandB);
check('foreign command cannot overwrite in-flight identity', f.get(uuidA).command === commandA && f.get(uuidA).state === 'IN_FLIGHT');
f.unknown(uuidA, commandA);
check('ambiguous result becomes UNKNOWN', f.get(uuidA).state === 'UNKNOWN');
check('UNKNOWN state remains journaled after uncertain ACK',
    JSON.parse(journalMap.get('uc002-invoice-command-v1:' + uuidA)).state === 'UNKNOWN');
check('unknown result blocks re-dispatch', f.track(uuidA, commandA) === false);
f.clear(uuidA, commandB);
check('wrong command cannot clear unknown', f.get(uuidA).state === 'UNKNOWN');
f.clear(uuidA, commandA);
check('confirmed matching command can clear invoice fence', f.get(uuidA) === null);
check('subsequent legitimate command allowed after confirmation', f.track(uuidA, commandB) === true);
check('invoice keys are case insensitive', f.get(uuidA.toUpperCase()).command === commandB);
f.clear(uuidA, commandB);
f.clear(uuidB, commandB);
check('independent invoice fences cleared', f.get(uuidA) === null && f.get(uuidB) === null);
check('definitive ACK clears journaled payment commands', journalMap.size === 0);

const render = src.slice(src.indexOf('function renderWorkspace('), src.indexOf('function loadWorkspace(', src.indexOf('function renderWorkspace(')));
const hold = src.slice(src.indexOf('function sifUc002HoldUnknownPayment('), src.indexOf('function registerWorkspacePayment(', src.indexOf('function sifUc002HoldUnknownPayment(')));
const submit = src.slice(src.indexOf('function registerWorkspacePayment('), src.indexOf('function renderReconciliation', src.indexOf('function registerWorkspacePayment(')));
const idx = submit.indexOf('sifUc002TrackInFlight(uuid, sentCommand)');
const dispatch = submit.indexOf('return sifAjaxJson(path + "alumnes/efectuarPagament.php", payload)');
check('render reuses command rather than generating a new key', render.includes('outstandingCommand ? outstandingCommand.command : sifUuidV4()'));
check('rerendered UNKNOWN form is held', render.includes("outstandingCommand.state === 'UNKNOWN'") && render.includes('sifUc002HoldUnknownPayment($newForm)'));
check('rerendered in-flight form stays disabled', render.includes("$newForm.data('sif-sending', true)") && render.includes("prop('disabled', true)"));
check('unknown handler records invoice and original command', hold.includes("sifUc002MarkUnknown($form.data('uuid'), $form.data('command'))"));
check('invoice is locked before any payment POST', idx >= 0 && dispatch > idx);
check('known no-mutation removes only matching lock', submit.includes('response.mutation_performed === false') && submit.includes('sifUc002ClearKnown(uuid, sentCommand)'));
check('definitive ACK clears lock before UI rotates command', submit.indexOf('sifUc002ClearKnown(uuid, sentCommand);', idx) < submit.indexOf("$form.data('command', sifUuidV4());"));
check('uncertain ACK keeps lock', submit.includes('sifUc002HoldUnknownPayment($form);'));
check('network ambiguity stays locked', submit.includes('sifUc002RequiresReconciliation(response, xhr.status)'));
check('nonambiguous failure clears or safely locks on cleanup failure',
    submit.split('if (!sifUc002ClearKnown(uuid, sentCommand))').length === 4
    && submit.includes("$form.data('sif-recovery-required', true)"));
check('session journal reserves before POST and stores no banking data',
    block.includes('sessionStorage') && !block.includes('localStorage')
    && !block.includes('DS_ORDER') && !block.includes('IMPORT_ASSIGNAT'));
process.stdout.write('UC002 invoice command rerender: ' + count + ' PASS / 0 FAIL\n');

