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
const projection = read('sif/src/Service/TallerWebFiscalProjectionService.php');
assert.ok(projection.includes('SHARED_FISCAL_ORIGIN_REVIEW'), 'shared SIF invoice must not verify WEB group');
assert.ok(projection.includes('LOWER(SIF_UUID_FACTURA) = ? FOR UPDATE'), 'legacy WEB pair check missing');
assert.ok(projection.includes('multiple WEB business links requiring review'), 'duplicated group invoice requires review');
assert.ok(projection.includes('EXISTING_REVIEW_REQUIRED'), 'preexisting unverified row may not be silently promoted');

const routes = read('sif/config/pay-web-routes.php');
assert.ok(routes.includes("'confirmarFacturacioTaller'"));
assert.ok(routes.includes("'tallers/efectuarPagament'"));
const dep = JSON.parse(read('sif/config/pay-web-dependencies.json'));
for (const name of ['TallerCheckoutToken.php', 'inc/TallerCanonicalPaymentGate.php', 'SifRedsysTallerIntentClient.php']) {
  assert.ok(dep.includes(name), name + ' missing in PAY manifest');
}
const registerEndpoint = read('web/ajax/enviarInscripcioTaller.php');
const registrationPreflight = read('web/inc/TallerRegistrationPreflight.php');
assert.ok(registrationPreflight.includes('return $lockKey;'), 'registration guard must expose held lock');
assert.ok(registerEndpoint.includes('$connexio->releaseNamedLock($tallerRegistrationLock)'), 'release named lock after INSERT');
assert.ok(registerEndpoint.indexOf('$connexio->releaseNamedLock($tallerRegistrationLock)') > registerEndpoint.indexOf('$idInserit = $connexio->lastInsertId()'), 'cannot release duplicate lock before INSERT completes');
assert.ok(registerEndpoint.indexOf('$connexio->releaseNamedLock($tallerRegistrationLock)') < registerEndpoint.indexOf('new MailSMTPComvive'), 'do not hold duplicate lock across SMTP');
assert.ok(registerEndpoint.includes("TALLER_REGISTRATION_INSERT_FAILED"), 'failed SQL INSERT must not send email');
assert.ok(registerEndpoint.includes("TALLER_REGISTRATION_MISSING_INSERT_ID"), 'missing enrollment ID must stop emails');
assert.ok(registerEndpoint.indexOf('new MailSMTPComvive') > registerEndpoint.indexOf('$idInserit = $connexio->lastInsertId()'), 'no SMTP before committed WEB enrollment');

const registerForm = read('web/InscripcioTaller.php');
const registerScript = read('web/js1619773569/mostrarInscripcioTaller.min.js');
const registerFragment = read('web/ajax/mostrar_inscripcio_taller.php');
assert.ok(registerEndpoint.includes('TallerRegistrationCsrf::verifyRequest'), 'registration must require session nonce');
assert.ok(registerEndpoint.indexOf('TallerRegistrationCsrf::verifyRequest') < registerEndpoint.indexOf('connectarBD()'), 'CSRF must precede WEB effects');
assert.ok(!registerEndpoint.includes('$_GET['), 'no PII may arrive via query GET');
assert.ok(registerEndpoint.includes("is_string($_POST['preuTaller']"), 'strict textual quoted price');
assert.ok(registerForm.includes('TallerRegistrationCsrf::issue()'), 'registration nonce must be in form');
assert.ok(registerScript.includes('registration_csrf: $("#taller-registration-csrf").val()'), 'nonce must be sent by AJAX');
assert.ok(registerScript.includes('method: "POST",'), 'registration must be POST');
assert.ok(registerFragment.includes('no-store'), 'nonce fragment must not be cached');
const release = JSON.parse(read('sif/config/pay-domain-deployment.json'));
assert.ok(release.webRuntimeFiles.includes('inc/TallerRegistrationCsrf.php'), 'CSRF helper missing from WEB deploy');
assert.ok(release.webFiles.includes('js1619773569/mostrarInscripcioTaller.min.js'), 'updated registration JS missing from WEB deploy');
const workshopNewEntry = read('web/pagina_efectuar_pagament_taller_automatic.php');
assert.ok(workshopNewEntry.includes('SIF_REDSYS_TALLER_CUTOVER_ENABLED'));
assert.ok(workshopNewEntry.includes('SIF_REDSYS_TALLER_LEGACY_DRAIN_CONFIRMED'));
assert.ok(workshopNewEntry.includes('pagina_efectuar_pagament_taller_sif.php'));
assert.ok(!workshopNewEntry.includes('new RedsysAPI'), 'new orders must not fall back to legacy V1');
const v1 = read('web/realitzaPagamentTallerAutomatic.php');
assert.ok(v1.includes('TallerLegacyReviewInbox'), 'V1 must stay in REVIEW custody');
assert.ok(!v1.includes('registerPayment('), 'V1 must not auto-book ledger');
console.log('UC-014a static wiring contract: PASS (not MySQL/Redsys E2E)');
