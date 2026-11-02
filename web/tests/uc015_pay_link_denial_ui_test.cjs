'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC-015/016: verify safe PAY access denial and browser recovery without DB, network or a real charge.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const php = read('web/ajax/mostrar_pagina_pagament_grup_automatic.php');
const ui = read('web/js1619773569/mostrarPagamentGrupAutomatic.min.js');

// All token failures must be HTTP denials, not successful AJAX responses.
const cryptoStart = php.indexOf("if (str_starts_with($encr, GroupedPaymentAccessToken::PREFIX))");
const cryptoEnd = php.indexOf('if ($original_idInsc > 0)', cryptoStart);
assert.ok(cryptoStart > 0 && cryptoEnd > cryptoStart, 'actual token decision boundary exists');
const boundary = php.slice(cryptoStart, cryptoEnd);
assert.match(boundary, /GroupedPaymentAccessToken::decode\(/);
assert.match(boundary, /GroupedPaymentLegacyCompatibility::isTokenAllowed\(/);
assert.match(boundary, /LegacyPaymentToken::decode\(/);
assert.match(boundary, /catch\s*\(\s*RuntimeException\s+\$tokenError\s*\)\s*\{\s*http_response_code\(400\);\s*throw\s+\$tokenError;/s);
assert.doesNotMatch(boundary, /INSERT\s+INTO|UPDATE\s+[a-z_]+/i);

// Evaluate the ACTUAL source handler, but intercept its AJAX before any
// response or page events. This is a browser stub, not a live HTTP test.
const begin = ui.indexOf('function mostrarPaginaPagament() {');
const finish = ui.indexOf('\nmostrarPaginaPagament();', begin);
assert.ok(begin >= 0 && finish > begin, 'checkout AJAX function found');
const source = ui.slice(begin, finish);
let ajax, role, feedback, ajaxCalls = 0;
const $ = selector => ({
    attr(key, value) {
        assert.equal(selector, '#cnt-pagament-inscripcio');
        if (key === 'role') role = value;
        return this;
    },
    text(value) {
        assert.equal(selector, '#cnt-pagament-inscripcio');
        feedback = value;
        return this;
    },
});
$.ajax = options => { ++ajaxCalls; ajax = options; };
const view = '0123456789abcdef';
vm.runInNewContext(source + '\nmostrarPaginaPagament();', {
    $, URLSearchParams, path: 'https://pay-dev.prisma.cat/',
    window: {location: {search: '?view=' + view}},
}, {timeout: 1000});
assert.equal(ajaxCalls, 1, 'only initial read sent');
assert.ok(ajax.url.endsWith('/ajax/mostrar_pagina_pagament_grup_automatic.php?view=' + view));
assert.equal(ajax.type, 'GET');
assert.equal(typeof ajax.error, 'function', 'HTTP denial must have a browser fallback');
ajax.error({status: 400});
assert.equal(role, 'alert', 'assistive technologies must receive an error');
assert.ok(typeof feedback === 'string' && feedback.includes('No podem carregar aquest pagament'));
assert.ok(feedback.includes('secretaria') && feedback.includes('ja has pagat'), 'avoid unsafe blind payment retry');
assert.doesNotMatch(feedback, /gp2[.]|IDPAG|DS_ORDER|https?:\/\/|[A-Za-z0-9_-]{60,}/, 'no bearer or sensitive identifiers in feedback');
assert.equal(ajaxCalls, 1, 'error recovery never starts a payment');
feedback = '';
ajax.error({status: 503});
assert.ok(feedback.includes('secretaria'), 'server outage also leaves clear instructions');
assert.equal(ajaxCalls, 1, '503 does not retry a charge or leak data');
console.log('PASS: UC015 PAY rejected-link recovery (synthetic/no HTTP)');
