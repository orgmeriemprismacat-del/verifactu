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

assert.equal(passed, 4);
console.log(`UC128 PAY confirmation pages (CSP/fields/POST): ${passed}/4 PASS`);
