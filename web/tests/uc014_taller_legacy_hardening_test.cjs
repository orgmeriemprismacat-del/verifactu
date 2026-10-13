'use strict';

// Static migration regressions: new V1 order creation has been removed.
// Historical signed V1 callbacks must remain stored for reconciliation.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const read = name => fs.readFileSync(path.join(__dirname, '..', name), 'utf8');

const entry = read('pagina_efectuar_pagament_taller_automatic.php');
assert.match(entry, /REQUEST_METHOD/);
assert.match(entry, /SIF_REDSYS_TALLER_CUTOVER_ENABLED/);
assert.match(entry, /SIF_REDSYS_TALLER_LEGACY_DRAIN_CONFIRMED/);
assert.match(entry, /pagina_efectuar_pagament_taller_sif\.php/);
assert.match(entry, /http_response_code\(503\)/);
assert.doesNotMatch(entry, /createMerchantSignature|DS_MERCHANT_ORDER|new RedsysAPI/);
assert.doesNotMatch(entry, /\$_GET\[/);
assert.match(entry, /Cache-Control: private, no-store/);

const enrollment = read('PagamentTallerAutomatic.php');
assert.match(enrollment, /function tallerEscape/);
assert.match(enrollment, /self::tallerEscape\(\$this->obtenirTitol\(\)->obtenirText\(\)\)/);
assert.match(enrollment, /self::tallerEscape\(\$this->obtenirCorreu\(\)->obtenirText\(\)\)/);
assert.match(enrollment, /SIF_REDSYS_TALLER_LEGACY_DRAIN_CONFIRMED/);
assert.match(enrollment, /\/confirmarFacturacioTaller\//);

const sif = read('pagina_efectuar_pagament_taller_sif.php');
assert.match(sif, /TallerBillingConfirmation::requireConfirmed/);
assert.match(sif, /TallerCheckoutPostGuard::authorize/);
assert.match(sif, /SifRedsysTallerIntentClient/);
assert.match(sif, /HMAC_SHA512_V2/);

const callback = read('realitzaPagamentTallerAutomatic.php');
const amountGuard = read('inc/TallerLegacyAmountGuard.php');
const callbackGuard = read('inc/TallerLegacyCallbackVerifier.php');
const review = read('inc/TallerLegacyReviewInbox.php');
assert.match(amountGuard, /SELECT CURS, A_PAGAR, PAGAMENT, FRACCIONAT, VALID_DESC/);
assert.match(amountGuard, /requested > \$remaining/);
assert.match(callbackGuard, /hash_equals/);
assert.match(callbackGuard, /createMerchantSignatureNotif/);
assert.match(callbackGuard, /TALLER_REDSYS_AMOUNT_MISMATCH/);
assert.match(callbackGuard, /TALLER_REDSYS_MERCHANT_IDENTITY_MISMATCH/);
assert.match(callback, /TallerLegacyCallbackVerifier::verify/);
assert.match(callback, /TallerLegacyReviewInbox::store/);
assert.ok(
  callback.indexOf('TallerLegacyCallbackVerifier::verify') <
  callback.indexOf('TallerLegacyReviewInbox::store'),
  'signature verification must precede durable custody'
);
assert.doesNotMatch(callback, /INSERT INTO factures|UPDATE inscripcions|registerPayment\(/);
assert.match(review, /REVIEW_REQUIRED/);
assert.match(review, /SIF_TALLER_LEGACY_REVIEW_DIR/);
assert.match(review, /auto_ledger_write/);

console.log('TALLER V1 new initiation retired; signed historical callback REVIEW-only: static PASS');
