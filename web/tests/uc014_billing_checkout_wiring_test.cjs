'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const source = (filename) => fs.readFileSync(path.join(root, filename), 'utf8');

const routes = source('sif/config/pay-web-routes.php');
const page = source('web/pagina_confirmar_facturacio_automatic.php');
const checkout = source('web/PagamentCursAutomatic.php');
const payment = source('web/pagina_efectuar_pagament_automatic.php');
const sifApi = source('sif/public/api/redsys/course-intent.php');
const sifService = source('sif/src/Service/RedsysCoursePaymentIntentService.php');
const normalBuilder = source('sif/src/Service/LegacyCourseInvoicePayloadBuilder.php');
const usocBuilder = source('sif/src/Service/LegacyUsocInvoicePayloadBuilder.php');
const prismaStudent = source('sif/src/Service/PrismaStudentCourseCheckoutService.php');
const manifest = JSON.parse(source('sif/config/pay-domain-deployment.json'));
const dependencies = JSON.parse(source('sif/config/pay-web-dependencies.json'));

assert.match(routes, /'confirmarFacturacioAuto'\s*=>\s*'pagina_confirmar_facturacio_automatic.php'/);
assert.match(page, /HTTP_HOST/);
assert.match(page, /HTTP_ORIGIN/);
assert.match(page, /CourseCheckoutPostGuard::authorize/);
assert.match(page, /CourseBillingConfirmation::begin/);
assert.match(page, /CourseBillingConfirmation::confirm/);
assert.match(page, /billing_confirmation_nonce/);
assert.match(page, /\/efectPagAuto\//);
assert.match(checkout, /url\(\$cutover\s*\?\s*'\/confirmarFacturacioAuto\/'\s*:\s*'\/efectPagAuto\/'\)/);

const guard = payment.indexOf('CourseBillingConfirmation::requireConfirmed');
const createIntent = payment.indexOf('(new SifRedsysCourseIntentClient())->create');
const merchantParams = payment.indexOf('createMerchantParametersV2()');
assert.ok(guard > 0 && createIntent > guard && merchantParams > createIntent,
    'billing guard must run before SIF intent and merchant parameter generation');
assert.match(payment, /SIF_AUTHORISED_BILLING_MISMATCH/);
assert.match(sifApi, /'billing_confirmation'\s*=>\s*\$payload\['billing_confirmation'\]/);
assert.match(sifService, /CourseBillingConfirmationPolicy::normalize/);
assert.match(sifService, /assertSameFrozen/);
assert.match(sifService, /\$context\['confirmed_billing'\]\s*=/);
assert.match(normalBuilder, /'billing'\s*=>\s*isset\(\$snapshot\['confirmed_billing'\]\)/);
assert.match(usocBuilder, /'billing'\s*=>\s*isset\(\$snapshot\['confirmed_billing'\]\)/);
assert.match(prismaStudent, /\$snapshot\['confirmed_billing'\]\s*=/);

for (const [group, name] of [
    ['webFiles','pagina_confirmar_facturacio_automatic.php'],
    ['webRuntimeFiles','inc/CourseBillingConfirmation.php'],
    ['sifFiles','src/Service/CourseBillingConfirmationPolicy.php'],
]) {
    assert.ok(manifest[group].includes(name), 'missing ' + name + ' from ' + group);
}
for (const name of [
    'pagina_confirmar_facturacio_automatic.php',
    'inc/CourseBillingConfirmation.php',
]) {
    assert.ok(dependencies.includes(name), 'missing ' + name + ' from PAY dependencies');
}
for (const group of ['webFiles','webRuntimeFiles','sifFiles']) {
    assert.equal(manifest[group].length, new Set(manifest[group]).size,
        'duplicate ' + group + ' release files');
}
assert.equal(manifest.webFiles.filter(f => manifest.webRuntimeFiles.includes(f)).length, 0,
    'duplicate destination between WEB lists');

console.log('UC014 billing checkout wiring: static entrypoint, SIF, fiscal builders, release PASS');
