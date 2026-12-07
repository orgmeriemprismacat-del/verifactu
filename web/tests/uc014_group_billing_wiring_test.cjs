'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = (p) => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');

const route = read('sif/config/pay-web-routes.php');
const form = read('web/PagamentGrupAutomatic.php');
const page = read('web/pagina_confirmar_facturacio_grup.php');
const confirmation = read('web/inc/GroupBillingConfirmation.php');
const scope = read('web/inc/GroupBillingScopeReader.php');
const payment = read('web/pagina_efectuar_pagament_grup_automatic.php');
const client = read('web/inc/SifRedsysGroupIntentClient.php');
const api = read('sif/public/api/redsys/group-intent.php');
const service = read('sif/src/Service/RedsysGroupPaymentIntentService.php');
const policy = read('sif/src/Service/GroupBillingConfirmationPolicy.php');
const invoice = read('sif/src/Service/LegacyGroupInvoicePayloadBuilder.php');
const stager = read('sif/src/Service/GroupInvoiceCommercialStager.php');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const dependencies = JSON.parse(read('sif/config/pay-web-dependencies.json'));

assert.match(route, /'confirmarFacturacioGrup'\s*=>\s*'pagina_confirmar_facturacio_grup.php'/);
assert.match(form, /group_checkout_token/);
assert.match(form, /SIF_REDSYS_GROUP_CUTOVER_ENABLED/);
assert.match(form, /confirmarFacturacioGrup/);
assert.match(page, /GroupBillingScopeReader::read/);
assert.match(page, /GroupBillingConfirmation::begin/);
assert.match(page, /GroupBillingConfirmation::confirm/);
assert.match(page, /group_billing_nonce/);
assert.match(scope, /FROM inscripcions/);
assert.match(scope, /FROM respGrups/);
assert.match(confirmation, /CourseBillingConfirmation::normalize/);
assert.match(confirmation, /session_set_cookie_params/);

const atGuard = payment.indexOf('GroupBillingConfirmation::requireConfirmed');
const atIntent = payment.indexOf('(new SifRedsysGroupIntentClient())->create');
assert.ok(atGuard >= 0 && atIntent > atGuard, 'GRUP must confirm before SIF intent');
assert.match(payment, /\$validatedGroupBilling\['payer'\]\['name'\]/);
assert.match(client, /billing_confirmation/);
assert.match(api, /GRUP billing confirmation is required/);
assert.match(service, /GroupBillingConfirmationPolicy::normalize/);
assert.match(service, /GroupBillingConfirmationPolicy::assertSameFrozen/);
assert.match(policy, /idsFromSnapshot/);
assert.match(invoice, /confirmed_billing/);
assert.match(stager, /Group confirmed billing differs from fiscal invoice payload/);

for (const [kind,file] of [
    ['webFiles','pagina_confirmar_facturacio_grup.php'],
    ['webRuntimeFiles','GroupCheckoutToken.php'],
    ['webRuntimeFiles','inc/GroupBillingConfirmation.php'],
    ['webRuntimeFiles','inc/GroupBillingScopeReader.php'],
    ['sifFiles','src/Service/GroupBillingConfirmationPolicy.php'],
]) {
    assert.ok(manifest[kind].includes(file), 'missing release dependency ' + file);
}
for (const p of [
    'GroupCheckoutToken.php',
    'inc/GroupBillingConfirmation.php',
    'inc/GroupBillingScopeReader.php',
    'pagina_confirmar_facturacio_grup.php',
]) {
    assert.ok(dependencies.includes(p), 'missing runtime dependency ' + p);
}
for (const list of ['webFiles', 'webRuntimeFiles','sifFiles']) {
    assert.equal(new Set(manifest[list]).size, manifest[list].length, 'duplicate ' + list);
}
console.log('UC014 GRUP billing wiring: static controls conform (not E2E)');
