'use strict';
// UC-088: pack and group use the same branded billing-review shell as CURS.
// Structural contract only: does not perform a browser checkout or charge.
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const canonical = read('web/public/pagina_confirmar_facturacio_receptor.php');
const mirror = read('sif/private/checkout-release/pagina_confirmar_facturacio_receptor.php');
const course = read('web/public/pagina_confirmar_facturacio_automatic.php');
const sharedStyles = read('web/app/inc/PrismaBillingSharedStyles.php');
const mirroredStyles = read('sif/private/checkout-release/inc/PrismaBillingSharedStyles.php');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
let checks = 0;
function check(ok, message) { assert.ok(ok, message); checks++; }
check(canonical === mirror, 'WEB/PAY recipient template parity');
const expectedHash = crypto.createHash('sha256').update(mirror).digest('hex');
const entry = manifest.files.find(item => item.path === 'pagina_confirmar_facturacio_receptor.php');
check(entry && entry.sha256 === expectedHash, 'PAY private release manifest matches bytes');
for (const value of [
  'id="prisma-checkout-header"',
  'id="prisma-checkout-footer"',
  'data-prisma-shell=',
  'id="contingut-principal"',
  'class="billing-progress"',
  'class="billing-card"',
  'class="billing-summary"',
  'class="billing-review-grid"',
  'pay-billing-confirmation-shell.js',
  'header.min.css',
  'footer.min.css',
  "form-action 'self'",
]) check(canonical.includes(value), 'Required shell marker: ' + value);
const cssOf = file => file.match(/  <style>\n([\s\S]*?)\n  <\/style>/)?.[1];
check(Boolean(cssOf(course)) && cssOf(canonical).startsWith(cssOf(course)),
  'CURS and receptor include the same common style entry point');
check(cssOf(course).includes("require PrismaWebLayout::path('inc/PrismaBillingSharedStyles.php')"),
  'one private shared stylesheet is required by both pages');
check(sharedStyles === mirroredStyles && sharedStyles.includes('.billing-card{'),
  'shared PHP CSS payload mirrors canonical PrisMa card classes');
const cssEntry = manifest.files.find(item => item.path === 'inc/PrismaBillingSharedStyles.php');
check(cssEntry && cssEntry.sha256 === crypto.createHash('sha256').update(mirroredStyles).digest('hex'),
  'PAY private release manifest owns the common CSS SHA-256');
for (const value of [
  'name="selected_inscription_ids[]"',
  'name="recipient_amount"',
  'name="payer_name"',
  'name="payer_document"',
  'name="billing_csrf"',
  'name="recipient_confirm"',
  'name="recipient_billing_nonce"',
  'name="checkout_token"',
  'name="source_type"',
  'name="idPag"',
  "PrismaPayUrls::url('/pagamentReceptor/')",
  "PrismaPayUrls::url($formPath)",
  'RecipientScopedBillingConfirmation::resumeForConfirmation',
  'RecipientScopedBillingConfirmation::confirm',
  'RecipientScopedCheckout::token',
  'RedsysExactMoney::cents',
]) check(canonical.includes(value), 'Checkout field/guard preserved: ' + value);
check(!canonical.includes('<title>Saldo de la compra · PrisMa</title><main>'),
  'No independent unbranded no-balance page');
check(canonical.includes('$terminalError = true;') && canonical.includes('http_response_code('),
  'Errors retain original HTTP status and render within shell');
check(!canonical.includes('billing_final_action"'),
  'No invented editable/final action is added to frozen recipient receipt');
console.log('UC088 recipient Prisma billing shell source contract PASS ' + checks + '/' + checks);
