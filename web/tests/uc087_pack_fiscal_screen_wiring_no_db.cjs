'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

/**
 * UC087/015 — static, no-DB PACK fiscal confirmation wiring.
 * Source checks, not a PHP/HTTP checkout or deployment certification.
 */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const page = read('web/pagina_confirmar_facturacio_pack.php');
const confirmation = read('web/inc/PackBillingConfirmation.php');
const course = read('web/inc/CourseBillingConfirmation.php');
const helper = read('web/inc/FiscalRecipientIdentification.php');
const policy = read('sif/src/Service/CourseBillingConfirmationPolicy.php');
const owner = read('sif/src/Service/PackBillingConfirmationPolicy.php');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const deps = JSON.parse(read('sif/config/pay-web-dependencies.json'));

let checks = 0;
const check = (name, fn) => { fn(); checks++; };

check('PACK POST carries typed identification', () => {
  assert.match(page, /foreach \(\['id_type', 'id_country'\] as \$identityField\)/);
  assert.match(page, /\$input\[\$identityField\] = \$_POST\['billing_' \. \$identityField\]/);
});
check('typed fiscal selector and summary', () => {
  assert.match(page, /FiscalRecipientIdentification::fieldsHtml\(\$billing\)/);
  assert.match(page, /FiscalRecipientIdentification::summaryHtml\(\$billing\)/);
  assert.match(helper, /htmlspecialchars\(\(string\) \$value, ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8'\)/);
});
check('correctable fiscal errors and denied requests differ', () => {
  assert.match(page, /CourseBillingConfirmation::validationMessage\(\$error\)/);
  assert.match(page, /http_response_code\(422\)/);
  assert.match(page, /http_response_code\(409\)/);
  assert.match(page, /preg_match\('\/\^\[a-f0-9\]\{64\}\$\/D', \$billingCsrf\)/);
});
check('CSRF precedes nonce revocation and billing normalization', () => {
  const csrf = confirmation.indexOf("hash_equals($session['csrf'], $csrf)");
  const revoke = confirmation.indexOf("unset($_SESSION[self::SESSION_KEY]['entries'][self::scopeSlot($scope)]['confirmed'])");
  const normalize = confirmation.indexOf('CourseBillingConfirmation::normalize($billing)');
  assert.ok(csrf >= 0 && revoke > csrf && normalize > revoke);
});
check('recipient name AEAT limit is separate from payer', () => {
  assert.match(page, /\$field === 'name' \? '120'/);
  assert.match(confirmation, /\$nameCharacters > 120/);
  assert.match(confirmation, /BILLING_FIELD_INVALID_name/);
  assert.match(confirmation, /self::normalizePayer\(\$declaredPayer\)/);
});
check('WEB confirmator and SIF policy use UC087 classification', () => {
  assert.match(course, /require_once __DIR__ \. '\/FiscalRecipientIdentification.php'/);
  assert.match(course, /FiscalRecipientIdentification::normalize\(\$input\)/);
  assert.match(policy, /FiscalRecipientIdentificationBoundary::normalizeForCheckout\(\$input\['billing'\]\)/);
  assert.match(owner, /CourseBillingConfirmationPolicy::normalize\(\$raw\)/);
});
check('WEB UC087 helper copies match SIF', () => {
  for (const [web, sif] of [
    ['web/inc/uc087/FiscalRecipientIdentificationBoundary.php', 'sif/src/Service/FiscalRecipientIdentificationBoundary.php'],
    ['web/inc/uc087/AeatRecipientCountryCatalog.php', 'sif/src/Aeat/AeatRecipientCountryCatalog.php'],
    ['web/inc/uc087/SifException.php', 'sif/src/Exception/SifException.php'],
  ]) assert.equal(read(web), read(sif), web + ' is not byte-identical');
});
check('PAY includes all four added runtime dependencies', () => {
  for (const dependency of [
    'inc/FiscalRecipientIdentification.php',
    'inc/uc087/FiscalRecipientIdentificationBoundary.php',
    'inc/uc087/AeatRecipientCountryCatalog.php',
    'inc/uc087/SifException.php',
  ]) {
    assert.ok(manifest.webRuntimeFiles.includes(dependency), 'runtime missing ' + dependency);
    assert.ok(deps.includes(dependency), 'dependency missing ' + dependency);
  }
  assert.ok(manifest.webFiles.includes('pagina_confirmar_facturacio_pack.php'));
});
console.log('UC087 PACK fiscal wiring: ' + checks + ' static source checks PASS (not PHP/E2E).');
