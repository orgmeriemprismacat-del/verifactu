'use strict';
// Real source fence executed in isolated JS contexts with in-memory storage.
// No real browser, SIF, payment POST, database or user session.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../js/alumnes-pagaments.js'), 'utf8');
const first = source.indexOf('// UC-002 invoice-local fence:');
const last = source.indexOf('// END UC-002 invoice-local fence.', first);
assert.ok(first >= 0 && last > first, 'invoice fence exists');
const fence = source.slice(first, last + '// END UC-002 invoice-local fence.'.length)
    + '\nthis.api = {get:sifUc002ExistingCommand,track:sifUc002TrackInFlight,unknown:sifUc002MarkUnknown,clear:sifUc002ClearKnown};';
const invoiceA = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const invoiceB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
const commandA = '11111111-1111-4111-8111-111111111111';
const commandB = '22222222-2222-4222-8222-222222222222';
const prefix = 'uc002-invoice-command-v1:';
let count = 0;
const check = (label, value) => { assert.ok(value, label); ++count; };
function storageFixture() {
    const map = new Map();
    const fail = {get:false,set:false,remove:false};
    const storage = {
        getItem(k) { if (fail.get) throw Error('read'); return map.has(k) ? map.get(k) : null; },
        setItem(k,v) { if (fail.set) throw Error('write'); map.set(k,v); },
        removeItem(k) { if (fail.remove) throw Error('remove'); map.delete(k); }
    };
    return {map,fail,storage};
}
function context(storage) {
    const ctx = vm.createContext({window: {sessionStorage:storage}});
    vm.runInContext(fence,ctx);
    return ctx.api;
}
const tab = storageFixture();
let a = context(tab.storage);
check('starts without payment', a.get(invoiceA) === null);
check('reserves invoice command before dispatch', a.track(invoiceA,commandA));
check('journal stores same UUID and invoice, not money', JSON.parse(tab.map.get(prefix + invoiceA)).command===commandA &&
    JSON.parse(tab.map.get(prefix + invoiceA)).uuid_factura===invoiceA &&
    !tab.map.get(prefix + invoiceA).includes('amount'));
let reopened = context(tab.storage);
check('reload sees IN_FLIGHT command', reopened.get(invoiceA).state === 'IN_FLIGHT' &&
    reopened.get(invoiceA).command === commandA);
check('reload cannot dispatch a second command', !reopened.track(invoiceA,commandB));
check('ambiguous outcome recorded', a.unknown(invoiceA,commandA));
check('third instance sees UNKNOWN', context(tab.storage).get(invoiceA).state === 'UNKNOWN');
check('wrong command cannot clear', !reopened.clear(invoiceA,commandB) &&
    tab.map.has(prefix + invoiceA));
check('original command can release after definitive ACK', a.clear(invoiceA,commandA));
check('new session sees clean invoice after proper release', context(tab.storage).get(invoiceA)===null);
check('a second invoice is independent', a.track(invoiceB,commandB) &&
    context(tab.storage).get(invoiceB).command===commandB);
check('independent invoice cleanup', a.clear(invoiceB,commandB) && tab.map.size===0);

const corrupt = storageFixture();
corrupt.map.set(prefix+invoiceA, '{invalid');
let cb = context(corrupt.storage);
check('corrupt JSON blocks payment', cb.get(invoiceA).state === 'STORAGE_ERROR' &&
    !cb.track(invoiceA,commandB));
const foreign = storageFixture();
foreign.map.set(prefix+invoiceA, JSON.stringify({v:1,uuid_factura:invoiceB,command:commandA,state:'UNKNOWN'}));
check('wrong invoice journal fails closed', context(foreign.storage).get(invoiceA).state === 'STORAGE_ERROR');
const missing = context(null);
check('unavailable storage never authorizes payment', missing.get(invoiceA).state === 'STORAGE_ERROR' &&
    !missing.track(invoiceA,commandA));
const unavailableRead = storageFixture();
unavailableRead.fail.get = true;
check('read errors prevent dispatch', !context(unavailableRead.storage).track(invoiceA,commandA));
const unavailableWrite = storageFixture();
unavailableWrite.fail.set = true;
let writeContext = context(unavailableWrite.storage);
check('write errors before POST prevent dispatch', !writeContext.track(invoiceA,commandA) &&
    writeContext.get(invoiceA).state === 'STORAGE_ERROR');
const unavailableClear = storageFixture();
let clearContext = context(unavailableClear.storage);
check('clear-failure setup', clearContext.track(invoiceA,commandA));
unavailableClear.fail.remove = true;
check('failed journal removal cannot free command', !clearContext.clear(invoiceA,commandA) &&
    clearContext.get(invoiceA).state === 'STORAGE_ERROR');
const foreignCommand = storageFixture();
foreignCommand.map.set(prefix+invoiceA, JSON.stringify({
    v:1,uuid_factura:invoiceA,command:commandA,state:'UNKNOWN', extra:'alien'
}));
check('unexpected journal metadata fails closed', context(foreignCommand.storage).get(invoiceA).state === 'STORAGE_ERROR');
const noMove = source.slice(source.indexOf('function registerWorkspacePayment('),
    source.indexOf('function renderReconciliation', source.indexOf('function registerWorkspacePayment(')));
check('reservation still precedes payment POST', noMove.indexOf('sifUc002TrackInFlight(uuid, sentCommand)') <
    noMove.indexOf('return sifAjaxJson(path + "alumnes/efectuarPagament.php", payload)'));
check('confirmed ACK requires successful journal removal',
    noMove.includes('if (!sifUc002ClearKnown(uuid, sentCommand))'));
check('all three definitive results check journal removal',
    noMove.split('if (!sifUc002ClearKnown(uuid, sentCommand))').length === 4);
check('each cleanup failure freezes the payment form',
    noMove.split("$form.data('sif-recovery-required', true)").length >= 4);
console.log('UC002 invoice journal recovery: '+count+'/'+count+' PASS (simulated)');
