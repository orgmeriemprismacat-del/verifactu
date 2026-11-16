'use strict';
// UC-014/UC-088: static presentation-only source contract. No bank or PHP runtime.
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const common = read('web/app/inc/PrismaBillingSharedStyles.php');
const mirror = read('sif/private/checkout-release/inc/PrismaBillingSharedStyles.php');
const course = read('web/public/pagina_confirmar_facturacio_automatic.php');
const recipient = read('web/public/pagina_confirmar_facturacio_receptor.php');
const pack = read('web/public/pagina_confirmar_facturacio_pack.php');
const group = read('web/public/pagina_confirmar_facturacio_grup.php');
const gate = read('web/app/inc/RecipientScopedCheckout.php');
const files = JSON.parse(read('sif/private/checkout-release/release-manifest.json')).files;
const runtime = JSON.parse(read('sif/config/pay-domain-deployment.json')).webRuntimeFiles;
const dependencies = JSON.parse(read('sif/config/pay-web-dependencies.json'));
const cssBlock = value => value.match(/  <style>\n([\s\S]*?)\n  <\/style>/)?.[1] || '';
const include = "require PrismaWebLayout::path('inc/PrismaBillingSharedStyles.php')";
let count = 0;
function check(value, description) { assert.ok(value, description); count++; }
check(common === mirror, 'WEB/PAY common CSS parity');
check(common.startsWith('<?php\ndeclare(strict_types=1);\n'), 'PHP source not a public stylesheet');
check(common.includes("echo <<<'PRISMA_BILLING_CSS'"), 'Only literal CSS emitted');
for (const cls of ['.billing-card{', '.billing-summary{', '.billing-review-grid{',
    '.billing-fiscal-advisory{', '.billing-continue-button{', '.billing-fallback-header{']) {
  check(common.includes(cls), 'PrisMa class retained: ' + cls);
}
check(!/\$_(?:POST|GET|SESSION)|getenv\(/.test(common), 'No billing/state access in visual helper');
for (const [name, page] of [['CURS', course], ['RECEPTOR', recipient]]) {
  check(cssBlock(page).includes(include), name + ' uses canonical CSS');
  check((cssBlock(page).match(/PrismaBillingSharedStyles\.php/g) || []).length === 1,
    name + ' imports common CSS once');
  check(!cssBlock(page).includes('.billing-card{'), name + ' does not duplicate common CSS');
  check(page.includes('id="prisma-checkout-header"') && page.includes('id="prisma-checkout-footer"'),
    name + ' retains branded shell');
  const privatePage = read('sif/private/checkout-release/pagina_confirmar_facturacio_'
    + (name === 'CURS' ? 'automatic' : 'receptor') + '.php');
  check(page === privatePage, name + ' WEB/PAY PHP parity');
}
check(recipient.includes('.billing-line-list{') && recipient.includes('name="selected_inscription_ids[]"'),
  'Recipient selection-only CSS and fiscal selection preserved');
for (const [kind, entry] of [['PACK', pack], ['GRUP', group]]) {
  check(entry.includes("$recipientCheckoutSource = '" + kind + "';")
    && entry.includes("require PrismaWebLayout::path('pagina_confirmar_facturacio_receptor.php')"),
    kind + ' delegates enabled circuit to one recipient page');
}
check(gate.includes("getenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED') === '1'")
  && gate.includes("['dev', 'development', 'test', 'testing']"),
  'PRE/PROD gate unchanged');
check(runtime.includes('inc/PrismaBillingSharedStyles.php')
  && dependencies.includes('inc/PrismaBillingSharedStyles.php'), 'PAY inventory declares new helper');
for (const [file, body] of [
  ['inc/PrismaBillingSharedStyles.php',common],
  ['pagina_confirmar_facturacio_automatic.php',course],
  ['pagina_confirmar_facturacio_receptor.php',recipient],
]) {
  const entry = files.find(item => item.path === file);
  check(entry && entry.sha256 === crypto.createHash('sha256').update(body).digest('hex'),
    file + ' correct PAY private SHA-256');
}
console.log('UC088 shared styles static checks PASS ' + count + '/' + count);
