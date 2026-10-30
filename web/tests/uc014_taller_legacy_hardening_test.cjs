'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// Static regression guards only. These do not certify a safe fiscal checkout.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const file = sourcePath(path.join(__dirname, '..', 'pagina_efectuar_pagament_taller_automatic.php'));
const source = fs.readFileSync(file, 'utf8');

assert.match(source, /getenv\('REDSYS_MERCHANT_CODE'\)/);
assert.match(source, /getenv\('REDSYS_MERCHANT_KEY'\)/);
assert.match(source, /getenv\('REDSYS_TERMINAL'\)/);
assert.match(source, /getenv\('REDSYS_GATEWAY_URL'\)/);
assert.match(source, /getenv\('SIF_REDSYS_EXPECTED_GATEWAY_HOST'\)/);
assert.match(source, /sis-t\.redsys\.es:25443\/sis\/realizarPago/);
assert.doesNotMatch(source, /\$kc\s*=\s*['"][^'"]{16,}['"]/);
assert.doesNotMatch(source, /\$fuc\s*=\s*["']\d{8,15}["']/);
assert.doesNotMatch(source, /<\?php\s+echo\s+\$_POST\s*\[/);
assert.match(source, /function\s+tallerPayEscape/);
assert.match(source, /htmlspecialchars/);
assert.match(source, /HTTP_HOST|REQUEST_METHOD/);
assert.match(source, /rawurlencode\(\(string\) \$dniTitularPag\)/);
assert.match(source, /action='<\?php echo tallerPayEscape\(\$gatewayUrl\)/);
assert.match(source, /Cache-Control: private, no-store/);
assert.match(source, /Referrer-Policy: no-referrer/);

const outputFields = [
  'titol','dni','nom-titular','nom-alumne','email',
];
for (const field of outputFields) {
  assert.ok(source.includes("tallerPayEscape($_POST['" + field + "'] ?? '')"),
      'unescaped POST output: ' + field);
}

const enrollment = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'PagamentTallerAutomatic.php')), 'utf8'
);
assert.match(enrollment, /function tallerEscape/);
assert.match(enrollment, /self::tallerEscape\(\$this->obtenirTitol\(\)->obtenirText\(\)\)/);
assert.match(enrollment, /self::tallerEscape\(\$this->obtenirCorreu\(\)->obtenirText\(\)\)/);

const callback = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'realitzaPagamentTallerAutomatic.php')), 'utf8'
);
const amountGuard = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'inc', 'TallerLegacyAmountGuard.php')), 'utf8'
);
const callbackGuard = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'inc', 'TallerLegacyCallbackVerifier.php')), 'utf8'
);
assert.match(source, /SIF_REDSYS_TALLER_SANDBOX_ONLY/);
assert.match(source, /TallerLegacyAmountGuard::authorize/);
assert.match(source, /payment_cents/);
assert.doesNotMatch(source, /floatval\(str_replace/);
for (const field of ['course_code', 'total_amount', 'already_paid_amount']) {
  assert.ok(source.includes("tallerPayEscape($tallerAuthorized['" + field + "'])"));
}
assert.match(amountGuard, /SELECT CURS, A_PAGAR, PAGAMENT, FRACCIONAT, VALID_DESC/);
assert.match(amountGuard, /requested > \$remaining/);
assert.match(callbackGuard, /hash_equals/);
assert.match(callbackGuard, /createMerchantSignatureNotif/);
assert.match(callbackGuard, /TALLER_REDSYS_AMOUNT_MISMATCH/);
assert.match(callback, /TallerLegacyCallbackVerifier::verify/);
assert.match(callback, /TallerLegacyCallbackVerifier::verify/);
assert.match(callback, /TallerLegacyReviewInbox::store/);
assert.ok(
  callback.indexOf('TallerLegacyCallbackVerifier::verify') <
  callback.indexOf('TallerLegacyReviewInbox::store'),
  'verify before durable custody'
);
assert.doesNotMatch(callback, /(?:INSERT INTO factures|UPDATE inscripcions|\\$mailMe->sendMessage|\\$mailGestio->sendMessage)/);
assert.doesNotMatch(callback, /\\$kc\\s*=\\s*['"][^'"]{16,}['"]/);
const review = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'inc', 'TallerLegacyReviewInbox.php')), 'utf8'
);
assert.match(review, /REVIEW_REQUIRED/);
assert.match(review, /SIF_TALLER_LEGACY_REVIEW_DIR/);
assert.match(review, /auto_ledger_write/);
assert.match(callbackGuard, /TALLER_REDSYS_MERCHANT_IDENTITY_MISMATCH/);

console.log('TALLER legacy sandbox and REVIEW-only callback static guards: PASS (NO-GO for payment)');
