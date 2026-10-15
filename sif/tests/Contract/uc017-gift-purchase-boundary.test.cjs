'use strict';

// Read-only, offline UC-017 contract. This is not MySQL, HTTP or Redsys E2E.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const source = file => fs.readFileSync(path.join(root, file), 'utf8');
let passed = 0;
let failed = 0;
function check(title, verify) {
  try {
    verify();
    ++passed;
    process.stdout.write('[PASS] ' + title + '\n');
  } catch (error) {
    ++failed;
    process.stderr.write('[FAIL] ' + title + ': ' + error.message + '\n');
  }
}

const routes = source('sif/config/pay-web-routes.php');
const checkout = source('web/PagamentRegalAutomatic.php');
const confirm = source('web/pagina_confirmar_facturacio_regal.php');
const pay = source('web/pagina_efectuar_pagament_regal_sif.php');
const oldCheckout = source('web/pagina_efectuar_pagament_regal_automatic.php');
const intentApi = source('sif/public/api/redsys/gift-intent.php');
const callback = source('sif/public/api/redsys/callback.php');
const statusApi = source('sif/public/api/redsys/gift-status.php');
const statusService = source('sif/src/Service/RedsysGiftPaymentStatusService.php');
const callbackWorker = source('sif/scripts/process-redsys-callback-queue.php');
const invoice = source('sif/src/Service/RedsysGiftInvoiceService.php');
const entitlement = source('sif/src/Service/GiftEntitlementIssuerService.php');
const notification = source('sif/src/Service/GiftPaymentNotificationService.php');
const courseMailWorker = source('sif/scripts/process-course-notification-outbox.php');

check('PAY routes point at confirmed REGAL SIF checkout', () => {
  assert.match(routes, /'confirmarFacturacioRegal'\s*=>\s*'pagina_confirmar_facturacio_regal\.php'/);
  assert.match(routes, /'regal\/efectuarPagamentSif'\s*=>\s*'pagina_efectuar_pagament_regal_sif\.php'/);
  assert.match(routes, /'respostaOkPagamentRegal\.php'/);
  assert.match(routes, /'respostaKoPagamentRegal\.php'/);
});

check('Legacy drain and cutover gate REGAL entry and new intent', () => {
  for (const code of [checkout, confirm, pay, intentApi]) {
    assert.match(code, /SIF_REDSYS_GIFT_CUTOVER_ENABLED/);
    assert.match(code, /SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED/);
  }
  assert.match(oldCheckout, /http_response_code\(410\)/);
});

check('Billing scope is server-owned and confirmed before merchant parameters', () => {
  assert.match(confirm, /GiftCheckoutToken::verify/);
  assert.match(confirm, /GiftBillingScopeReader::read/);
  assert.match(confirm, /GiftBillingConfirmation::confirm/);
  const nonce = pay.indexOf('GiftBillingConfirmation::requireConfirmed');
  const create = pay.indexOf('(new SifRedsysGiftIntentClient())->create');
  const parameters = pay.indexOf('createMerchantParametersV2()');
  assert.ok(nonce > 0 && create > nonce && parameters > create);
  assert.match(intentApi, /Gift billing confirmation is required/);
});

check('Signed callback is separate from browser return', () => {
  assert.match(pay, /\/api\/redsys\/callback\.php/);
  assert.match(callback, /RedsysSignatureValidator/);
  assert.match(callback, /RedsysSignedCallbackEvidenceRepository/);
  for (const file of ['web/respostaOkPagamentRegal.php', 'web/respostaKoPagamentRegal.php']) {
    const rendered = source(file);
    assert.match(rendered, /Pagament pendent/i);
    assert.doesNotMatch(rendered, /<h1>Pagament (del regal )?confirmat<\/h1>/i);
    assert.doesNotMatch(rendered, /InvoiceService::issueInvoice|registerPayment\(/);
  }
});

check('Gift status is SIF-owned and only confirmed with processed UUIDs', () => {
  assert.match(statusApi, /RedsysGiftPaymentStatusService/);
  assert.match(statusService, /SOURCE_TYPE.*REGAL/);
  assert.match(statusService, /queueStatus === 'PROCESSED'/);
  assert.match(statusService, /\$uuidFactura === null \|\| \$uuidPayment === null/);
  for (const state of ['PENDING', 'PROCESSING', 'CONFIRMED', 'REJECTED', 'REVIEW']) {
    assert.ok(statusService.includes("'" + state + "'"), state + ' missing');
  }
});

check('REGAL worker dispatches to canonical invoice and entitlement path', () => {
  assert.match(callbackWorker, /new RedsysGiftInvoiceService\(/);
  assert.match(callbackWorker, /new GiftPaymentNotificationService\(/);
  assert.match(invoice, /InvoiceService|->issueInvoice\(/);
  assert.match(invoice, /->issueInvoice\(/);
  assert.match(invoice, /giftEntitlements->issue\(/);
  assert.match(entitlement, /GIFT\|PURCHASE\|REGAL:/);
  assert.match(entitlement, /GIFT\|ENTITLEMENT\|REGAL:/);
});

check('Purchase notice is an outbox event, not a browser acknowledgement', () => {
  assert.match(invoice, /giftNotifications->enqueue\(/);
  assert.match(notification, /GIFT_PAYMENT_CONFIRMED/);
  assert.match(notification, /NOTIFY\|GIFT_PAYMENT_CONFIRMED\|ORDER:/);
  assert.match(notification, /NotificationOutboxRepository/);
  assert.match(courseMailWorker, /COURSE_PAYMENT_CONFIRMED/);
  assert.doesNotMatch(courseMailWorker, /GIFT_PAYMENT_CONFIRMED/);
  // Ownership of actual GIFT SMTP delivery belongs to UC-019 PR #902.
});

process.stdout.write('UC-017 static contract: ' + passed + ' PASS, ' + failed +
  ' FAIL. No PHP/MySQL, HTTP, Redsys, AEAT or SMTP executed.\n');
process.exitCode = failed ? 1 : 0;
