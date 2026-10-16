'use strict';

// Inert UI test: compile and call only workspace functions, never the AJAX
// bootstrap. No browser, DOM, network, SIF database or payment mutation.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.resolve(__dirname, '../js/alumnes-pagaments.js'), 'utf8');
new vm.Script(source, {filename: 'alumnes-pagaments.js'});

function functionSource(name, following) {
    const start = source.indexOf('function ' + name + '(');
    const end = source.indexOf('function ' + following + '(', start + 10);
    assert.ok(start >= 0 && end > start, 'missing workspace function ' + name);
    return source.slice(start, end);
}
const sandbox = {
    sifUuidV4: () => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    sifTodayLocal: () => '2026-10-16',
    sifEscape: value => String(value),
    sifMoney: value => String(value),
    paymentRowsHtml: () => '<p>history</p>',
};
const render = vm.runInNewContext(
    functionSource('renderWorkspace', 'loadWorkspace') + '; renderWorkspace;', sandbox
);
const fixture = {
    ok: true,
    invoice: {uuid_factura: '11111111-1111-4111-8111-111111111111'},
    financial: {total: '100.00', paid: '0.00', outstanding: '100.00'},
    payments: [],
    flow_variant: 'CURS',
    installment_enrollment_ids: [10],
};
function renderHtml(view) {
    let html = '';
    render({html(value) {html = value;}}, view);
    return html;
}
let passed = 0;
function check(label, fn) {
    fn();
    ++passed;
    console.log('PASS ' + label);
}
check('trusted SIF view renders enabled form', () => {
    const html = renderHtml({...fixture, read_integrity: true});
    assert.match(html, /data-sif-read-integrity="true"/);
    assert.doesNotMatch(html, /sif-register-payment" disabled/);
    assert.doesNotMatch(html, /Lectura SIF incompleta/);
});
check('untrusted view shows warning and disables submit', () => {
    const html = renderHtml({...fixture, read_integrity: false});
    assert.match(html, /Lectura SIF incompleta/);
    assert.match(html, /data-sif-read-integrity="false"/);
    assert.match(html, /sif-register-payment" disabled/);
});
check('missing integrity flag also disables submit', () => {
    const html = renderHtml(fixture);
    assert.match(html, /data-sif-read-integrity="false"/);
    assert.match(html, /sif-register-payment" disabled/);
});
check('untrusted payment never sends any AJAX', () => {
    let alertText = '';
    let ajaxCalls = 0;
    const stub = {
        ...sandbox,
        sifShowError: message => {alertText = message;},
        sifAjaxJson: () => {++ajaxCalls; throw Error('Unexpected network call');},
        $: {Deferred: () => ({reject() {return {promise() {return {rejected: true};}};}})},
    };
    const register = vm.runInNewContext(
        functionSource('registerWorkspacePayment', 'renderReconciliation')
            + '; registerWorkspacePayment;', stub
    );
    const result = register({attr: key => key === 'data-sif-read-integrity' ? 'false' : ''});
    assert.deepEqual(JSON.parse(JSON.stringify(result)), {rejected: true});
    assert.equal(ajaxCalls, 0);
    assert.match(alertText, /lectura SIF és incompleta/i);
});

console.log('UC002 read-integrity UI: ' + passed + ' passed, 0 failed');
