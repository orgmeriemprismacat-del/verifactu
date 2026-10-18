'use strict';

// UC-128: executable static contract for the four PAY fiscal-confirmation
// templates. No database, browser, payment, or protected credentials required.
// The ES province guard is owned by UC-128 PR #945 (shared PAY/SIF validators).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const pages = [
  'pagina_confirmar_facturacio_automatic.php',
  'pagina_confirmar_facturacio_grup.php',
  'pagina_confirmar_facturacio_pack.php',
  'pagina_confirmar_facturacio_regal.php',
];

let passed = 0;
for (const file of pages) {
  const source = fs.readFileSync(path.join(root, file), 'utf8');
  const diagnostic = (detail) => `${file}: ${detail}`;

  assert.ok(
    source.includes("Content-Security-Policy: default-src 'none'"),
    diagnostic('expected restrictive CSP'),
  );
  assert.doesNotMatch(
    source, /<script\b|\bon(?:input|change|load|submit)\s*=/i,
    diagnostic('script/inline handler would be blocked by CSP'),
  );
  assert.ok(
    source.includes('Província (obligatòria si país ES)'),
    diagnostic('Spanish province field must be clearly explained'),
  );
  assert.ok(
    (source.includes('billing_country') && source.includes('billing_province')) ||
      (source.includes('name="billing_<?=') &&
        /'country'\s*=>/.test(source) && /'province'\s*=>/.test(source)),
    diagnostic('country/province fields must both be editable (literal or PHP loop)'),
  );
  assert.ok(
    source.includes('billing_csrf') && source.includes('nonce'),
    diagnostic('existing confirmation CSRF/nonce boundary must be preserved'),
  );
  assert.ok(
    source.includes('CourseBillingConfirmation.php'),
    diagnostic('must use existing confirmed billing policy, not local fiscal writer'),
  );
  assert.ok(
    source.includes('method="post"'),
    diagnostic('confirmation step must remain a POST'),
  );
  const confirmStart = source.indexOf('<?php if ($confirmed): ?>');
  const paymentFormStart = source.indexOf('<form', confirmStart);
  assert.ok(
    confirmStart >= 0 && paymentFormStart > confirmStart &&
      source.slice(confirmStart, paymentFormStart).includes('Província / regió:') &&
      source.slice(confirmStart, paymentFormStart).includes("billing['province']"),
    diagnostic('fiscal province must be visible in the confirmed summary before payment'),
  );
  passed++;
}

// UC-015 PACK: form PHP array shapes must be denied before token parsing,
// MySQL or a fresh billing session. This test reads the actual guarded page.
const packSource = fs.readFileSync(path.join(root, 'pagina_confirmar_facturacio_pack.php'), 'utf8');
const tokenTypeCheck = packSource.indexOf('!is_string($token) || !is_string($idpag)');
const tokenVerify = packSource.indexOf('PackCheckoutToken::verify($token)');
const firstDb = packSource.indexOf('new ConnexioBBDDSTMT()');
assert.ok(tokenTypeCheck > 0 && tokenVerify > tokenTypeCheck && firstDb > tokenVerify,
  'PACK array-valued token/idPag rejected before HMAC and database');
assert.ok(packSource.includes("($phase !== null && $phase !== '1')") &&
  packSource.includes("$confirmed = $phase === '1';"),
  'PACK confirmation selector accepts only missing or exact scalar 1');
const recovery = packSource.indexOf('CourseBillingConfirmation::validationMessage($error)');
const payerTypedRecovery = packSource.indexOf("is_string($_POST['payer_name'] ?? null)", recovery);
assert.ok(recovery > 0 && payerTypedRecovery > recovery &&
  packSource.includes("is_string($_POST['payer_document'] ?? null)"),
  'PACK correctable 422 cannot reflect an array as visible payer text');

assert.equal(passed, 4);
console.log(`UC128 PAY confirmation pages (CSP/fields/POST): ${passed}/4 PASS`);
