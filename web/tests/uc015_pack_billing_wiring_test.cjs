'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const source = name => fs.readFileSync(sourcePath(path.join(root, name)), 'utf8');
const entry = source('web/PagamentGrupAutomatic.php');
const page = source('web/pagina_confirmar_facturacio_pack.php');
const pay = source('web/pagina_efectuar_pagament_grup_automatic.php');
const intent = source('sif/src/Service/RedsysPackPaymentIntentService.php');
const invoice = source('sif/src/Service/LegacyPackInvoicePayloadBuilder.php');
const routes = source('sif/config/pay-web-routes.php');
const manifest = JSON.parse(source('sif/config/pay-domain-deployment.json'));
const deps = JSON.parse(source('sif/config/pay-web-dependencies.json'));

assert.match(entry, /confirmarFacturacioPack/);
assert.match(entry, /PackCheckoutToken::issue/);
assert.match(page, /PackPaymentGate::assertCanPrepare/);
assert.match(page, /PackBillingConfirmation::confirm/);
assert.match(routes, /confirmarFacturacioPack/);
const guardAt = pay.indexOf('PackBillingConfirmation::requireConfirmed');
const apiAt = pay.indexOf('(new SifPaymentIntentClient())->create');
assert.ok(guardAt > 0 && apiAt > guardAt, 'confirmation must precede SIF intent');
assert.match(intent, /PackBillingConfirmationPolicy::normalize/);
assert.match(intent, /PackBillingConfirmationPolicy::assertSameFrozen/);
assert.match(intent, /SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED/);
assert.match(invoice, /confirmed_billing/);
for (const [group, names] of Object.entries({
  sifFiles: ['src/Service/PackBillingConfirmationPolicy.php'],
  webFiles: ['pagina_confirmar_facturacio_pack.php'],
  webRuntimeFiles: ['PackCheckoutToken.php', 'inc/PackBillingScope.php', 'inc/PackBillingConfirmation.php'],
})) for (const p of names) assert.ok(manifest[group].includes(p), group + ': ' + p);
for (const p of ['PackCheckoutToken.php','pagina_confirmar_facturacio_pack.php',
' inc/PackBillingScope.php'.trim(),'inc/PackBillingConfirmation.php']) assert.ok(deps.includes(p), 'dependency: ' + p);
console.log('PACK fiscal confirmation wiring PASS (not E2E)');
