'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(
    path.resolve(__dirname, '../public/js/uc002-legacy-modal-consumer.js'), 'utf8'
);
new vm.Script(source, {filename: 'uc002-legacy-modal-consumer.js'});
const listeners = {};
const fakeDocument = {
    readyState: 'loading',
    addEventListener(name, fn, capture) {listeners[name] = {fn, capture};},
};
const fakeWindow = {};
vm.runInNewContext(source, {window: fakeWindow, document: fakeDocument, Set});
const model = fakeWindow.Uc002LegacyModalReadOnly;
assert.ok(model && Object.isFrozen(model));

let passed = 0;
function check(label, test) {test(); console.log('[PASS] ' + label); ++passed;}

check('exact positive enrollment ID only', () => {
    assert.equal(model.positiveId('12'), 12);
    assert.equal(model.positiveId(12), 12);
    for (const bad of ['012', '-2', '12bad', '0', '', '1e3', '99999999999999999']) {
        assert.equal(model.positiveId(bad), null);
    }
});

function reply() {
    return {
        ok: true, resolution: 'READ_ONLY_SIF', id_insc: 12,
        mutation_allowed: false, legacy_save_allowed: false,
        legacy_send_allowed: false, invoice_issuance_allowed: false,
        has_more: false, count: 1,
        invoices: [{
            uuid_factura: '11111111-1111-4111-8111-111111111111',
            read_integrity: true, requires_review: false,
            financial: {scope: 'INVOICE_NOT_ENROLLMENT', total: '100.00', paid: '20.00', outstanding: '80.00'},
        }],
    };
}

check('valid SIF read-only response is accepted', () => {
    assert.equal(model.validReadOnlyResult(reply(), 12), true);
});
check('legacy save flag can never become writable', () => {
    const x = reply(); x.legacy_save_allowed = true;
    assert.equal(model.validReadOnlyResult(x, 12), false);
});
check('notification flag cannot become writable', () => {
    const x = reply(); x.legacy_send_allowed = true;
    assert.equal(model.validReadOnlyResult(x, 12), false);
});
check('invoice issue not inferred from absent historical invoice', () => {
    const x = reply(); x.invoices = []; x.count = 0; x.resolution = 'NO_SIF_INVOICE';
    assert.equal(model.validReadOnlyResult(x, 12), true);
    x.invoice_issuance_allowed = true;
    assert.equal(model.validReadOnlyResult(x, 12), false);
});
check('truncated SIF response cannot present trusted amounts', () => {
    const x = reply(); x.invoices[0].read_integrity = false;
    x.invoices[0].requires_review = true;
    x.invoices[0].financial = null;
    assert.equal(model.validReadOnlyResult(x, 12), true);
    x.invoices[0].financial = {scope: 'INVOICE_NOT_ENROLLMENT'};
    assert.equal(model.validReadOnlyResult(x, 12), false);
});
check('empty and nonempty resolution cannot be interchanged', () => {
    const x = reply();
    x.resolution = 'NO_SIF_INVOICE';
    assert.equal(model.validReadOnlyResult(x, 12), false);
    x.invoices = []; x.count = 0;
    x.resolution = 'READ_ONLY_SIF';
    assert.equal(model.validReadOnlyResult(x, 12), false);
    x.resolution = 'NO_SIF_INVOICE';
    assert.equal(model.validReadOnlyResult(x, 12), true);
});

check('pagination and duplicates fail closed', () => {
    const x = reply(); x.has_more = true;
    assert.equal(model.validReadOnlyResult(x, 12), false);
    x.has_more = false; x.count = 2; x.invoices.push({...x.invoices[0]});
    assert.equal(model.validReadOnlyResult(x, 12), false);
});
check('foreign enrollment cannot view economic snapshot', () => {
    assert.equal(model.validReadOnlyResult(reply(), 13), false);
});
check('obsolete financial save buttons are blocked in capture phase', () => {
    assert.equal(listeners.click.capture, true);
    const ev = {
        target: {closest: (selector) => selector.includes('.send-result') ? {} : null},
        prevented: false, stopped: false, immediate: false,
        preventDefault() {this.prevented = true;},
        stopPropagation() {this.stopped = true;},
        stopImmediatePropagation() {this.immediate = true;},
    };
    // No DOM status element in synthetic test, only capture logic.
    fakeDocument.getElementById = () => null;
    listeners.click.fn(ev);
    assert.equal(ev.prevented, true);
    assert.equal(ev.stopped, true);
    assert.equal(ev.immediate, true);
});
check('legacy form keyboard submit is blocked in capture phase', () => {
    assert.equal(listeners.submit.capture, true);
    const ev = {
        target: {closest: (selector) => selector.includes('#dades-pagament') ? {} : null},
        prevented: false, stopped: false, immediate: false,
        preventDefault() {this.prevented = true;},
        stopPropagation() {this.stopped = true;},
        stopImmediatePropagation() {this.immediate = true;},
    };
    fakeDocument.getElementById = () => null;
    listeners.submit.fn(ev);
    assert.equal(ev.prevented, true);
    assert.equal(ev.stopped, true);
    assert.equal(ev.immediate, true);
    const unrelated = {
        target: {closest: () => null},
        preventDefault() {throw Error('Unrelated form must not be blocked');},
    };
    listeners.submit.fn(unrelated);
});

check('no obsolete GET writer or payment charge API', () => {
    assert.doesNotMatch(source, /guardarEnviarDadesPagament_ConsultaInformacio\.php|guardarDadesPagament_ConsultaInformacio\.php|efectuarPagament\.php/);
    assert.ok(source.includes('method: \'POST\''));
});

console.log('UC002 legacy modal UI: ' + passed + '/12 PASS');
