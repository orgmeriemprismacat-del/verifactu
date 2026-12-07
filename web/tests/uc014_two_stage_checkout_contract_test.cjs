'use strict';
// Static contract only: native PHP/HTTP/Redsys validation remains mandatory.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = (p) => fs.readFileSync(path.join(root, p), 'utf8');

const page = read('web/public/pagina_confirmar_facturacio_automatic.php');
const pay = read('web/public/pagina_efectuar_pagament_automatic.php');
const service = read('web/app/inc/CourseBillingConfirmation.php');
const script = read('web/public/js1619773569/pay-billing-confirmation-shell.js');
const doc = read('00-control/01-governanca/DEC-UC014-REVIEW-2026-11-09-01.md');
const registry = read('00-control/01-governanca/registre-decisions.md');

for (const [name, original, mirror] of [
  ['confirmation', page, read('sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php')],
  ['payment', pay, read('sif/private/checkout-release/pagina_efectuar_pagament_automatic.php')],
  ['service', service, read('sif/private/checkout-release/inc/CourseBillingConfirmation.php')],
  ['script', script, read('sif/private/checkout-release/js1619773569/pay-billing-confirmation-shell.js')],
]) assert.equal(original, mirror, 'PAY mirrored release differs for ' + name);

for (const pattern of [
  'id="billing-edit-form"', 'id="billing-edit-toggle"', 'Revisar i continuar',
  'id="billing-review-title"', 'Dades de la matrícula', 'Destinatari de la factura',
  'Dades del pagament', "Dades de l'alumne introduïdes en accedir al pagament", 'Import a pagar ara',
  'name="billing_action" value="review"', 'name="billing_action" value="edit"',
  'name="billing_final_action" value="confirm"', 'name="billing_review_nonce"',
  'name="billing_csrf"', 'name="checkout_token"', 'name="importPagare"',
  'Important: revisa les dades de facturació abans de continuar',
  "la data d'expedició i, quan pertoqui, la data de l'operació",
  'si ja existeix una factura vàlida',
  "PrismaPayUrls::url('/efectPagAuto/')",
  "PrismaPayUrls::url('/confirmarFacturacioAuto/')",
]) assert.ok(page.includes(pattern), 'Missing UC014 review contract ' + pattern);
assert.equal((page.match(/<form\b/g)||[]).length, 2, 'one phase-specific form per rendered view');
assert.ok(page.indexOf('CourseCheckoutPostGuard::authorize') <
    page.indexOf('CourseBillingConfirmation::review('),
    'browser fiscal review cannot precede checkout authorization');
assert.ok(page.indexOf('CourseBillingConfirmation::review(') <
    page.indexOf('id="billing-review-title"'), 'review before rendering summary');

for (const method of ['begin', 'review', 'editReviewed', 'confirmReviewed', 'requireConfirmed']) {
  assert.ok(service.includes('public static function ' + method + '('), 'missing protected session method ' + method);
}
assert.match(service, /review_nonce_hash/);
assert.match(service, /unset\(\$_SESSION\[self::SESSION_KEY\]\['review'\]/);
assert.ok(service.includes('CourseCheckoutToken::verify($checkoutToken)'));
assert.ok(service.includes('hash_equals($entry[\'csrf\'], $csrf)'));
assert.ok(!service.includes('issueInvoice(') && !service.includes('registerPayment('),
    'review service must not own economic effects');

const preflight = pay.indexOf('CourseCheckoutPostGuard::authorize');
const final = pay.indexOf('CourseBillingConfirmation::confirmReviewed');
const confirmed = pay.indexOf('CourseBillingConfirmation::requireConfirmed');
const intent = pay.indexOf('(new SifRedsysCourseIntentClient())->create');
assert.ok(preflight > 0 && final > preflight && confirmed > final && intent > confirmed,
    'final reviewed nonce must be created and checked before SIF intent');
assert.ok(pay.includes("($_POST['billing_final_action'] ?? null) !== 'confirm'"));
assert.ok(pay.includes("array_key_exists('billing_confirmation_nonce', $_POST)"),
    'ambiguous browser confirmation posts must be refused');
assert.ok(!page.includes('CourseBillingConfirmation::confirm('),
    'fiscal nonce must never be minted on preview POST');

assert.match(script, /unlockBillingFields/);
assert.match(script, /billing-edit-locked/);
assert.match(script, /reviewForm\.dataset\.submitting/);
assert.match(script, /credentials:\s*'omit'/);
assert.doesNotMatch(script, /checkout_token|billing_csrf|billing_confirmation_nonce|localStorage|sessionStorage/);
assert.ok(doc.includes('PENDENT VALIDACIÓ FISCAL'));
assert.ok(registry.includes('DEC-UC014-REVIEW-2026-11-09-01'));

console.log('UC014 two-stage review: mirror, binding, fiscal isolation and final anti-bypass PASS');
