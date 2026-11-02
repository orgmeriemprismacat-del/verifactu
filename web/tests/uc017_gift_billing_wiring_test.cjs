'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const base = sourcePath(path.resolve(__dirname, '../..'));
const source = p => fs.readFileSync(path.join(base, p), 'utf8');

const entry = source('web/PagamentRegalAutomatic.php');
const route = source('sif/config/pay-web-routes.php');
const page = source('web/pagina_confirmar_facturacio_regal.php');
const pay = source('web/pagina_efectuar_pagament_regal_sif.php');
const legacy = source('web/pagina_efectuar_pagament_regal_automatic.php');
const client = source('web/SifRedsysGiftIntentClient.php');
const api = source('sif/public/api/redsys/gift-intent.php');
const intent = source('sif/src/Service/RedsysGiftPaymentIntentService.php');
const policy = source('sif/src/Service/GiftBillingConfirmationPolicy.php');
const invoice = source('sif/src/Service/LegacyGiftInvoicePayloadBuilder.php');
const stager = source('sif/src/Service/GiftPurchaseCommercialStager.php');
const manifest = JSON.parse(source('sif/config/pay-domain-deployment.json'));
const deps = JSON.parse(source('sif/config/pay-web-dependencies.json'));

assert.match(entry, /confirmarFacturacioRegal/);
assert.match(entry, /SIF_GIFT_CHECKOUT_URL/);
assert.match(route, /'confirmarFacturacioRegal'\s*=>\s*'pagina_confirmar_facturacio_regal.php'/);
assert.match(route, /'regal\/efectuarPagamentSif'\s*=>\s*'pagina_efectuar_pagament_regal_sif.php'/);
assert.match(page, /GiftBillingScopeReader::read/);
assert.match(page, /GiftBillingConfirmation::confirm/);
assert.match(page, /gift_billing_nonce/);
assert.match(legacy, /SIF_REDSYS_GIFT_CUTOVER_ENABLED/);
assert.match(legacy, /http_response_code\(410\)/);
const confirmAt = pay.indexOf('GiftBillingConfirmation::requireConfirmed');
const intentAt = pay.indexOf('(new SifRedsysGiftIntentClient())->create');
const paramsAt = pay.indexOf('createMerchantParametersV2()');
assert.ok(confirmAt > 0 && intentAt > confirmAt && paramsAt > intentAt);
assert.match(pay, /\/api\/redsys\/callback.php/);
assert.match(pay, /HMAC_SHA512_V2/);
assert.match(client, /billing_confirmation/);
assert.match(client, /'gift_id'\s*=>\s*\$giftId/);
assert.match(api, /Gift billing confirmation is required/);
for (const part of [entry, page, pay, api]) {
  assert.match(part, /SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED/, 'legacy drain must gate REGAL SIF');
}
assert.match(source('web/GiftCheckoutToken.php'), /str_contains\(\$secret, '<'\)/);
assert.match(source('web/inc/GiftBillingScopeReader.php'), /\$invoice !== null/);
assert.match(intent, /GiftBillingConfirmationPolicy::normalize/);
assert.match(intent, /GiftBillingConfirmationPolicy::assertSameFrozen/);
assert.match(intent, /confirmed_gift_scope/);
assert.match(policy, /code_sha256/);
assert.match(invoice, /confirmed_billing/);
assert.match(stager, /pay_checkout_declared/);
assert.match(stager, /declared payer document/);

for (const [group, file] of [
  ['webFiles', 'pagina_confirmar_facturacio_regal.php'],
  ['webFiles', 'pagina_efectuar_pagament_regal_sif.php'],
  ['webRuntimeFiles', 'SifRedsysGiftIntentClient.php'],
  ['webRuntimeFiles', 'inc/GiftBillingScopeReader.php'],
  ['webRuntimeFiles', 'inc/GiftBillingConfirmation.php'],
  ['sifFiles', 'src/Service/GiftBillingConfirmationPolicy.php'],
]) {
  assert.ok(manifest[group].includes(file), 'missing release: ' + group + '/' + file);
}
for (const p of ['pagina_confirmar_facturacio_regal.php',
  'pagina_efectuar_pagament_regal_sif.php',
  'inc/GiftBillingScopeReader.php', 'inc/GiftBillingConfirmation.php',
  'SifRedsysGiftIntentClient.php']) {
  assert.ok(deps.includes(p), 'missing PAY dependency: ' + p);
}
for (const group of ['webFiles', 'webRuntimeFiles', 'sifFiles']) {
  assert.equal(manifest[group].length, new Set(manifest[group]).size, 'duplicate ' + group);
}

// The old PAY runtime examples must never route REGAL back to the legacy
// charge handler; activation remains a separate post-FTP decision.
for (const [filename, expected] of [
  ['sif/config/pay-domain.development.runtime-secrets.example.ini', 'pay-dev'],
  ['sif/config/pay-domain.runtime-secrets.example.ini', 'pay-pre'],
]) {
  const env = source(filename);
  assert.ok(env.includes('https://' + expected + '.prisma.cat/confirmarFacturacioRegal/'),
    'wrong gift fiscal checkout URL in ' + filename);
  assert.doesNotMatch(env, /SIF_GIFT_CHECKOUT_URL="[^"]*regal\/efectuarPagament\//);
  assert.match(env, /SIF_REDSYS_GIFT_CUTOVER_ENABLED="0"/);
  assert.match(env, /SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED="0"/);
  assert.match(env, /SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=/);
}
assert.doesNotMatch(client, /trim\(str_replace\(',', '\.', \$requestedAmount\)\)/);
assert.match(pay, /hash_equals\(\$trusted\['amount'\], \$amount\)/);
assert.match(pay, /GIFT_SIF_ORDER_INVALID/);

console.log('UC017 billing confirmation wiring: static checks PASS (not Redsys E2E)');
