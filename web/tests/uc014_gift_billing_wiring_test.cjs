'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const base = path.resolve(__dirname, '../..');
const source = (p) => fs.readFileSync(path.join(base, p), 'utf8');

const form = source('web/PagamentRegalAutomatic.php');
const routes = source('sif/config/pay-web-routes.php');
const legacy = source('web/pagina_efectuar_pagament_regal_automatic.php');
const confirm = source('web/pagina_confirmar_facturacio_regal.php');
const pay = source('web/pagina_efectuar_pagament_regal_sif.php');
const client = source('web/inc/SifRedsysGiftIntentClient.php');
const api = source('sif/public/api/redsys/gift-intent.php');
const service = source('sif/src/Service/RedsysGiftPaymentIntentService.php');
const builder = source('sif/src/Service/LegacyGiftInvoicePayloadBuilder.php');
const reader = source('web/inc/GiftBillingScopeReader.php');
const session = source('web/inc/GiftBillingConfirmation.php');
const policy = source('sif/src/Service/GiftBillingConfirmationPolicy.php');
const manifest = JSON.parse(source('sif/config/pay-domain-deployment.json'));
const dependencies = JSON.parse(source('sif/config/pay-web-dependencies.json'));

assert.match(form, /url\('\/regal\/confirmarFacturacio\/'\)/);
assert.match(routes, /'regal\/confirmarFacturacio'\s*=>/);
assert.match(routes, /'regal\/efectuarPagamentSif'\s*=>/);
assert.match(legacy, /http_response_code\(410\)/);
assert.match(confirm, /GiftBillingConfirmation::begin/);
assert.match(confirm, /GiftBillingConfirmation::confirm/);
assert.match(confirm, /billing_csrf/);
assert.match(confirm, /regal\/efectuarPagamentSif/);
assert.match(session, /session_set_cookie_params/);
assert.match(session, /CourseBillingConfirmation::normalize/);
assert.match(reader, /FROM regal WHERE ID/);
assert.match(reader, /code_hash/);
const guard = pay.indexOf('GiftBillingConfirmation::requireConfirmed');
const intent = pay.indexOf('(new SifRedsysGiftIntentClient())->create');
const merchant = pay.indexOf('createMerchantParametersV2');
assert.ok(guard > 0 && intent > guard && merchant > intent,
    'must confirm before SIF intent and gateway signature');
assert.match(pay, /SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED/);
assert.match(pay, /SIF_REDSYS_CALLBACK_URL/);
assert.match(client, /billing_confirmation/);
assert.match(api, /Gift billing confirmation is required/);
assert.match(service, /GiftBillingConfirmationPolicy::normalize/);
assert.match(service, /GiftBillingConfirmationPolicy::assertSameFrozen/);
assert.match(builder, /confirmed_billing/);
assert.match(policy, /CourseBillingConfirmationPolicy::assertSameFrozen/);

for (const [group,file] of [
    ['webFiles','pagina_confirmar_facturacio_regal.php'],
    ['webFiles','pagina_efectuar_pagament_regal_sif.php'],
    ['webRuntimeFiles','inc/GiftBillingScopeReader.php'],
    ['webRuntimeFiles','inc/GiftBillingConfirmation.php'],
    ['webRuntimeFiles','inc/SifRedsysGiftIntentClient.php'],
    ['sifFiles','src/Service/GiftBillingConfirmationPolicy.php'],
]) {
    assert.ok(manifest[group].includes(file), 'missing release ' + file);
}
for (const f of [
    'pagina_confirmar_facturacio_regal.php','pagina_efectuar_pagament_regal_sif.php',
    'inc/GiftBillingScopeReader.php','inc/GiftBillingConfirmation.php',
    'inc/SifRedsysGiftIntentClient.php',
]) {
    assert.ok(dependencies.includes(f), 'missing runtime dependency ' + f);
}
console.log('UC014 REGAL static wiring: PASS — no E2E claim');
