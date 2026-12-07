'use strict';

// Render only the canonical UC-002 search function with an inert DOM.
// A search marked incomplete cannot expose a payment-open control.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'alumnes-pagaments.js'), 'utf8');
new vm.Script(source, {filename: 'alumnes-pagaments.js'});
const start = source.indexOf('function renderSearchResults(');
const end = source.indexOf('function paymentRowsHtml(', start);
assert.ok(start >= 0 && end > start, 'Canonical UC002 search renderer missing');

let html = '';
const surface = {
    empty() {html = ''; return this;},
    prop() {return this;},
    show() {return this;},
    html(value) {html = value; return this;}
};
const render = vm.runInNewContext(source.slice(start, end) + '; renderSearchResults;', {
    $: () => surface,
    sifEscape: value => String(value === null || value === undefined ? '' : value),
    sifMoney: value => String(value),
    sifStatusBadge: () => '<span>read-only status</span>',
});
const invoice = {
    uuid_factura: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    num_visible: 'A-1', totals: {total: '100.00'},
    emesa_abans_cobrament: 1,
};
function view(response) {
    html = '';
    render(response);
    return html;
}
let passed = 0;
function check(name, fn) {fn(); ++passed; console.log('PASS ' + name);}
check('complete typed search opens invoice workspace', () => {
    const output = view({ok:true, results:[invoice], count:1, has_more:false});
    assert.match(output, /sif-payment-open/);
    assert.match(output, /Obrir situació econòmica/);
});
check('truncated result is read-only even if one invoice is visible', () => {
    const output = view({ok:true, results:[invoice], count:1, has_more:true});
    assert.doesNotMatch(output, /sif-payment-open/);
    assert.match(output, /Consulta incompleta/);
});
check('missing has_more is fail-closed', () => {
    const output = view({ok:true, results:[invoice], count:1});
    assert.doesNotMatch(output, /sif-payment-open/);
});
check('malformed has_more is fail-closed', () => {
    const output = view({ok:true, results:[invoice], count:1, has_more:'false'});
    assert.doesNotMatch(output, /sif-payment-open/);
});
check('missing result count is fail-closed', () => {
    const output = view({ok:true, results:[invoice], has_more:false});
    assert.doesNotMatch(output, /sif-payment-open/);
});
check('string count is fail-closed', () => {
    const output = view({ok:true, results:[invoice], count:'1', has_more:false});
    assert.doesNotMatch(output, /sif-payment-open/);
});
check('inconsistent count is fail-closed', () => {
    const output = view({ok:true, results:[invoice], count:2, has_more:false});
    assert.doesNotMatch(output, /sif-payment-open/);
});
check('empty complete search never shows a pay control', () => {
    const output = view({ok:true, results:[], count:0, has_more:false});
    assert.doesNotMatch(output, /sif-payment-open/);
    assert.match(output, /No s’ha trobat cap factura/);
});
check('empty incomplete search is not treated as no SIF invoice', () => {
    const output = view({ok:true, results:[], count:0, has_more:true});
    assert.doesNotMatch(output, /sif-payment-open/);
    assert.match(output, /Consulta incompleta/);
});
check('failed search never shows a pay control', () => {
    const output = view({ok:false, results:[invoice], count:1, has_more:false});
    assert.doesNotMatch(output, /sif-payment-open/);
});
console.log('UC002 incomplete search UI: ' + passed + ' PASS / 0 FAIL');

