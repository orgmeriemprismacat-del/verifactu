'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

/**
 * UC087/UC128 selective promotion: CURS / GRUP / REGAL only.
 * PACK is intentionally excluded: its session confirmator is owned by #1006.
 * Static source checks are not a browser, CSRF/HMAC, or payment E2E test.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const pages = [
  'pagina_confirmar_facturacio_automatic.php',
  'pagina_confirmar_facturacio_grup.php',
  'pagina_confirmar_facturacio_regal.php'
];
let passed = 0;

for (const name of pages) {
  const source = fs.readFileSync(sourcePath(path.join(root, name)), 'utf8');
  for (const marker of [
    'CourseBillingConfirmation.php',
    "is_string($billingCsrf)",
    "preg_match('/^[a-f0-9]{64}$/D', $billingCsrf)",
    "['id_type', 'id_country']",
    'FiscalRecipientIdentification::fieldsHtml($billing)',
    'FiscalRecipientIdentification::summaryHtml($billing)',
    'CourseBillingConfirmation::validationMessage($error)',
    'http_response_code(422)',
  ]) {
    assert.ok(source.includes(marker), name + ' lacks expected boundary ' + marker);
    ++passed;
  }
  const csrfType = source.indexOf("is_string($billingCsrf)");
  const confirmCall = source.indexOf('::confirm(', csrfType);
  assert.ok(csrfType !== -1 && confirmCall > csrfType,
    name + ' must type-check the CSRF before invoking confirm');
  ++passed;
  assert.doesNotMatch(source, /<script\b(?![^>]*\bsrc=)[^>]*>/i,
    name + ' must not introduce inline JavaScript');
  ++passed;
}
assert.equal(passed, pages.length * 10);
console.log('UC087/UC128 three checkout source contracts: ' + passed + '/30 PASS (static only)');
