'use strict';
// UC-088 / UC-015 / UC-016: no-DB safety + presentation parity check.
// npm/node: node web/tests/uc088_recipient_prisma_fiscal_ui_no_db.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {sourcePath} = require('./support/source-tree.cjs');

const root = path.resolve(__dirname, '../..');
const canonical = relative => fs.readFileSync(sourcePath(path.join(root, 'web', relative)), 'utf8');
const privateFile = relative => fs.readFileSync(path.join(root, 'sif/private/checkout-release', relative), 'utf8');
const recipient = canonical('pagina_confirmar_facturacio_receptor.php');
const course = canonical('pagina_confirmar_facturacio_automatic.php');
const shell = canonical('js1619773569/pay-billing-confirmation-shell.js');

assert.equal(privateFile('pagina_confirmar_facturacio_receptor.php'), recipient,
  'The PAY-DEV mirror must have the same bytes as the canonical recipient page');
const manifest = JSON.parse(privateFile('release-manifest.json'));
const entries = manifest.files.filter(file => file.path === 'pagina_confirmar_facturacio_receptor.php');
assert.equal(entries.length, 1, 'The PAY manifest must have one recipient page');
assert.equal(entries[0].sha256, crypto.createHash('sha256').update(recipient, 'utf8').digest('hex'),
  'PAY release SHA-256 must match exactly the canonical/mirror bytes');

const sourceCss = html => {
  const match = html.match(/<style>([\s\S]*?)<\/style>/);
  assert.ok(match, 'Inline checkout CSS must be available even if WEB CSS fails');
  return match[1];
};
assert.ok(sourceCss(recipient).includes(sourceCss(course).trim()),
  'Recipient must retain the audited COURSE billing card, form and responsive rules');

for (const asset of [
  'estructura.min.css', 'header.min.css', 'header_wind.min.css', 'header_mbl.min.css',
  'footer.min.css', 'font-awesome-prisma.min.css',
]) assert.ok(recipient.includes('/css1619773569/' + asset), 'Missing PrisMa asset ' + asset);
for (const marker of [
  'id="prisma-checkout-header"', 'id="prisma-checkout-footer"',
  'class="prisma-container container billing-page"', 'class="billing-card"',
  'class="billing-summary"', 'class="billing-price"', 'class="billing-progress"',
  'class="billing-fiscal-advisory"', 'id="billing-back-to-previous"',
  'class="billing-review-grid"', 'class="billing-actions billing-actions--split"',
  'id="billing-edit-form"', 'id="billing-editable-fields"',
  'id="billing-edit-toggle"', 'id="billing-initial-summary"',
  'name="recipient_amount"', 'name="selected_inscription_ids[]"',
  'name="payer_name"', 'name="payer_document"', 'name="billing_name"',
  'name="billing_nif"', 'name="billing_address"', 'name="billing_country"',
  'name="billing_province"', 'name="billing_email"',
  'name="billing_csrf"', 'name="recipient_confirm"',
  'name="recipient_billing_nonce"', 'name="source_type"',
  'Confirma les dades de facturació', 'Revisar les dades i continuar',
  'Continuar al pagament amb targeta',
]) assert.ok(recipient.includes(marker), 'Missing flow or visual contract: ' + marker);
assert.equal((recipient.match(/<form\b/g) || []).length, 2,
  'Exactly one fiscal confirmation form and one payment POST form in exclusive branches');
assert.ok(recipient.includes("PrismaPayUrls::url($formPath)"),
  'Retain the PACK/GRUP fiscal POST destination');
assert.ok(recipient.includes("PrismaPayUrls::url('/pagamentReceptor/')"),
  'Retain the original single-recipient payment endpoint');
for(const guard of [
  "RecipientScopedCheckout::enabled()", "RecipientScopedCheckout::token(",
  "RecipientScopedBillingConfirmation::begin(", "RecipientScopedBillingConfirmation::confirm(",
  "RecipientScopedBillingConfirmation::resumeForConfirmation(",
  "RedsysExactMoney::cents(", "http_response_code(422)", "http_response_code(403)",
  "name=\"checkout_token\"", "name=\"billing_csrf\"",
]) assert.ok(recipient.includes(guard), 'Missing fail-closed guard ' + guard);

assert.ok(recipient.includes("script-src 'self'") &&
  recipient.includes("connect-src 'self'") && recipient.includes("form-action 'self'"),
  'Script, fragments and POST actions must remain PAY-same-origin');
assert.equal((recipient.match(/<script\b/g) || []).length, 1,
  'Recipient may load only the audited shared PAY-local shell');
assert.match(recipient, /<script defer src="\/js1619773569\/pay-billing-confirmation-shell\.js\?ver=[^"]+"><\/script>/);
assert.doesNotMatch(recipient, /\bon(?:input|change|load|submit)\s*=/i,
  'No inline handlers in the fiscal checkout');
for (const fragment of ['/ajax/mostrar_header_2.php', '/ajax/mostrar_footer_2.php']) {
  assert.ok(shell.includes(fragment), 'Use only existing PrisMa shared shell: ' + fragment);
}
assert.ok(shell.includes("credentials: 'omit'") && shell.includes("redirect: 'error'") &&
  shell.includes("cache: 'no-store'") && !shell.includes('checkout_token'),
  'Marketing fragments must never receive checkout identity or cookies');
assert.ok(recipient.includes("getenv('SIF_ENV') === 'test' ? '' : PrismaPayUrls::webBase()"),
  'Test without WEB-TEST must render a self-contained branded fallback');
console.log('UC-088 recipient billing PrisMa parity, POST/security and private PAY mirror PASS (static no DB)');
