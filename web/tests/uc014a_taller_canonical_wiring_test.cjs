'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');

const gates = [
  ['web/inc/TallerRegistrationPreflight.php', ['GET_LOCK', 'TIPUS_INSC', 'TALLER_REGISTRATION_BROWSER_PRICE_MISMATCH']],
  ['web/inc/TallerCanonicalPaymentGate.php', ['info_taller', 'TallerLegacyAmountGuard::cents', 'TALLER_REQUESTED_AMOUNT_CONFLICT']],
  ['web/TallerCheckoutToken.php', ['UC014A|TALLER_CHECKOUT|', 'UC014A_TALLER_CHECKOUT_HMAC_SECRET']],
  ['web/pagina_confirmar_facturacio_taller.php', ['TallerBillingConfirmation', 'TallerCheckoutPostGuard']],
  ['web/pagina_efectuar_pagament_taller_sif.php', ['TallerBillingConfirmation::requireConfirmed', 'SifRedsysTallerIntentClient', 'HMAC_SHA512_V2']],
  ['sif/public/api/redsys/taller-intent.php', ["'product_variant' => 'TALLER'", 'InternalApiAuthenticator']],
  ['sif/src/Repository/LegacyCourseSnapshotRepository.php', ['loadTallerContextByIdpag', 'TIPUS_INSC', 'exactCents']],
  ['sif/src/Service/RedsysCoursePaymentIntentService.php', ['loadTallerContextByIdpag', 'product_variant', "source_type' => 'CURS'"]],
  ['sif/src/Service/RedsysLegacySyncingProcessor.php', ['CourseLegacyPaymentSyncService', 'uuid_payment', 'notification_outbox']],
  ['sif/src/Service/TallerWebFiscalProjectionService.php', ['web_sif_resource_link', 'fact_rels', 'payment_allocation', 'INSCRIPCIO']],
  ['sif/src/Service/LegacyCourseInvoicePayloadBuilder.php', ['Taller presencial', "'source_type' => 'INSCRIPCIO'"]],
  ['sif/src/Service/CoursePaymentNotificationService.php', ['product_variant', 'NOTIFY|COURSE_PAYMENT_CONFIRMED']]
];
for (const [file, fragments] of gates) {
  const text = read(file);
  for (const part of fragments) assert.ok(text.includes(part), file + ': ' + part);
}
const routes = read('sif/config/pay-web-routes.php');
assert.ok(routes.includes("'confirmarFacturacioTaller'"));
assert.ok(routes.includes("'tallers/efectuarPagament'"));
const dep = JSON.parse(read('sif/config/pay-web-dependencies.json'));
for (const name of ['TallerCheckoutToken.php', 'inc/TallerCanonicalPaymentGate.php', 'SifRedsysTallerIntentClient.php']) {
  assert.ok(dep.includes(name), name + ' missing in PAY manifest');
}
const v1 = read('web/realitzaPagamentTallerAutomatic.php');
assert.ok(v1.includes('TallerLegacyReviewInbox'), 'V1 must stay in REVIEW custody');
assert.ok(!v1.includes('registerPayment('), 'V1 must not auto-book ledger');
console.log('UC-014a static wiring contract: PASS (not MySQL/Redsys E2E)');
