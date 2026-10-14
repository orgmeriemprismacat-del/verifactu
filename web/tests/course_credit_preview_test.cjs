'use strict';

// Native Node, DOM-free test for the customer-facing DEV credit preview.
// Actual balance lookup and charging are intentionally NOT implemented.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname, '..');
const js = fs.readFileSync(path.join(root, 'js1619773569/mostrarInscripcions.min.js'), 'utf8');
const php = fs.readFileSync(path.join(root, 'InscripcioCurs.php'), 'utf8');
const guard = fs.readFileSync(path.join(root, 'inc/CourseRegistrationPriceGuard.php'), 'utf8');
const begin = js.indexOf('function creditPreviewCents(');
const end = js.indexOf('function actualitzarResumSaldoInscripcio()', begin);
assert.ok(begin > 0 && end > begin, 'pure preview calculation must be present');
const pure = new Function(js.slice(begin, end) +
    'return {creditPreviewCents, calcularResumSaldoPreview};')();
const {creditPreviewCents: cents, calcularResumSaldoPreview: calc} = pure;
let count = 0;
function check(actual, expected, label) {
    assert.deepEqual(actual, expected, label);
    count++;
}
// Strict values supplied by user; floating-point leftovers from the old
// price preview are rounded only for on-screen display.
for (const [raw, expected] of [
    ['0', 0], ['0.01', 1], ['20', 2000], ['20.00', 2000],
    ['3.5', 350], ['35.00', 3500], [1.2000000000000002, 120],
    ['1e2', null], ['1,20', null], ['1.001', null],
    ['-1', null], ['', null], ['01.00', null]
]) check(cents(raw), expected, 'cent parsing of ' + raw);
check(calc(100, 90, 3500, true, '20.00'),
    {valid:true, original:10000, net:9000, available:3500, applied:2000, due:7000},
    '90 EUR course, apply 20 EUR of 35 EUR -> 70 EUR due');
check(calc(100, 90, 3500, false, '20.00'),
    {valid:true, original:10000, net:9000, available:3500, applied:0, due:9000},
    'unchecked credit does not reduce due');
check(calc(100, 25, 3500, true, '20.00'),
    {valid:true, original:10000, net:2500, available:3500, applied:2000, due:500},
    'valid partial credit below discounted contract');
check(calc(100, 25, 3500, true, '30.00').reason, 'amount',
    'cannot apply more credit than contract');
check(calc(100, 90, 3500, true, '35.01').reason, 'amount',
    'cannot apply more credit than available');
check(calc(100, 90, 3500, true, '0').reason, 'amount',
    'zero credit invalid for active checkbox');
check(calc(100, 90, 3500, true, '1e2').reason, 'amount',
    'never accept exponent notation as user money');
check(calc(100, 90, 3500, true, '0.01').due, 8999,
    'one cent correctly subtracted');
check(calc(100, 90, 3500, true, '35.00').due, 5500,
    'whole available balance can be selected');
check(calc(100, 90, 0, false, '').due, 9000,
    'zero available balance never changes payment');
check(calc(100, 90, 0, true, '0.01').reason, 'amount',
    'no available credit -> invalid selection');
check(calc('foo', 90, 3500, false, '').valid, false, 'invalid base fails closed');
check(calc(50, 51, 3500, false, '').valid, false, 'net above original fails closed');
check(php.includes("getenv('SIF_ENV') === 'development'"), true,
    'preview never appears outside development environment');
check(php.includes("getenv('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED') === '1'"), true,
    'preview additionally requires explicit config gate');
check(php.includes("data-credit-source='simulation'"), true, 'balance is labelled simulated');
check(php.includes("data-credit-preview-cents='3500'"), true,
    '35 EUR is a synthetic demo amount only');
check(php.includes("id='credit_preu_total'") &&
      php.includes("id='credit_pendent_targeta'") &&
      php.includes("id='credit_import_aplicat'"), true,
      'customer summary includes base, credit and remaining card amount');
check(php.includes("id='aplicar_saldo_credit'") &&
      php.includes("id='import_saldo_credit'"), true,
      'customer can preview partial selection');
check(js.includes("if (this.id === 'aplicar_saldo_credit')"), true,
    'generic legacy checkbox handler cannot reset regular discounts');
check(js.includes("if ($('#aplicar_saldo_credit').is(':checked'))"), true,
    'simulated selection prevents live enrollment submission');
check(js.includes("importSaldoSollicitat: $('#aplicar_saldo_credit').is(':checked')"), true,
    'unchecked demo amount must not be sent to PHP');
check(guard.includes('COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE'), true,
    'server still refuses any direct credit consumption');
console.log('Course credit preview: ' + count + ' checks PASS (offline, not SIF/payment E2E)');
