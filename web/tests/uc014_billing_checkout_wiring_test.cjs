'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const source = (filename) => fs.readFileSync(sourcePath(path.join(root, filename)), 'utf8');

const routes = source('sif/config/pay-web-routes.php');
const page = source('web/pagina_confirmar_facturacio_automatic.php');
const billing = source('web/inc/CourseBillingConfirmation.php');
const checkout = source('web/PagamentCursAutomatic.php');
const cardTemplate = source('web/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php');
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
// PAY's no-referrer policy produces Origin: null for browser form navigation.
// The exception is explicit and requires same-origin Fetch Metadata.
assert.match(page, /HTTP_SEC_FETCH_MODE/);
assert.match(page, /HTTP_SEC_FETCH_DEST/);
assert.match(page, /CourseBillingConfirmation::isPrivacyNullOriginSameOriginNavigation/);
assert.match(billing, /public static function isPrivacyNullOriginSameOriginNavigation/);
for (const metadata of [
    "$origin === 'null'",
    "$fetchSite === 'same-origin'",
    "$fetchMode === 'navigate'",
    "$fetchDest === 'document'",
]) {
    assert.ok(billing.includes(metadata), 'missing strict browser metadata ' + metadata);
}

// An unexpected 403 must be traceable without storing request headers or secrets.
for (const reason of [
    'HOST_MISMATCH', 'ORIGIN_MISMATCH', 'FETCH_SITE_MISMATCH',
    'COURSE_CUTOVER_DISABLED', 'LEGACY_DRAIN_NOT_CONFIRMED', 'METHOD_NOT_POST',
]) {
    assert.ok(page.includes("'" + reason + "'"), 'billing entry missing denial code ' + reason);
}
assert.ok(page.includes("error_log('UC014_BILLING_ENTRY_DENIED reason=' . $billingEntryDenyReason)"),
    'billing entry must log only a fixed rejection reason');
assert.match(page, /http_response_code\(403\)/,
    'denial must remain fail-closed');
assert.match(page, /CourseCheckoutPostGuard::authorize/);
assert.match(page, /CourseBillingConfirmation::begin/);
assert.match(page, /CourseBillingConfirmation::review/);
assert.match(page, /CourseBillingConfirmation::editReviewed/);
assert.match(payment, /CourseBillingConfirmation::confirmReviewed/);
assert.match(page, /billing_review_nonce/);
assert.match(page, /billing_final_action/);
assert.match(payment, /billing_confirmation_nonce/);
assert.match(page, /\/efectPagAuto\//);
assert.match(checkout, /url\(\$cutover\s*\?\s*'\/confirmarFacturacioAuto\/'\s*:\s*'\/efectPagAuto\/'\)/);

const courseViewStart = checkout.indexOf('public function mostrar()');
const courseViewInitialised = checkout.indexOf("$vistaPag = '';", courseViewStart);
const courseViewFirstAppend = checkout.indexOf('$vistaPag .=', courseViewStart);
assert.ok(courseViewStart > 0 && courseViewInitialised > courseViewStart
    && courseViewFirstAppend > courseViewInitialised,
    'course payment page must initialise its view before concatenating markup');

// UC-014 fractions: the template selects an editable INPUT_FRACC, not the
// fixed balance paragraph, and #import is the current pending balance.
assert.ok(cardTemplate.includes('$vistaImportAPagar = "[INPUT_FRACC]"'),
    'fractional checkout must select the editable amount field');
const cardRender = cardTemplate.slice(cardTemplate.lastIndexOf('$missatge ='));
assert.ok(cardRender.includes('".$vistaImportAPagar."')
    && !cardRender.includes('".$textImportAPagar."'),
    'render must actually use the selected fractional or full-payment fragment');
assert.ok(checkout.includes('$valueInputPayFalta = $this->moneyAmount($pendingCents);')
    && checkout.includes('$valueInputPayOrig = $this->obtenirFraccionat()')
    && checkout.includes('? $valueInputPayFalta : $aPagar;'),
    'fractional browser upper bound must be the exact pending balance');
assert.ok(checkout.includes("$pendingCents = $this->moneyCents($aPagar) - $this->moneyCents($preuPagat);"),
    'pending balance must use integer cents');


assert.ok(checkout.includes('$stmt->bind_param("s", $idPag);'),
    'legacy payment reader must not convert the IDPAG lookup to a double');
assert.equal(checkout.split('$stmt->bind_param("i", $idInsc);').length - 1, 2,
    'course enrollment identity lookups must use exact integer binding');
assert.ok(!checkout.split(String.fromCharCode(10)).some(line => line.trim() === 'echo $idPag;'),
    'duplicate matches must not reveal the payment identifier in HTML');

const guard = payment.indexOf('CourseBillingConfirmation::requireConfirmed');
const createIntent = payment.indexOf('(new SifRedsysCourseIntentClient())->create');
const merchantParams = payment.indexOf('createMerchantParametersV2()');
assert.ok(guard > 0 && createIntent > guard && merchantParams > createIntent,
    'billing guard must run before SIF intent and merchant parameter generation');
assert.match(payment, /SIF_AUTHORISED_BILLING_MISMATCH/);

const billingGuard = payment.indexOf('SIF_AUTHORISED_BILLING_MISMATCH');
const returnContext = payment.indexOf('PayCourseReturnContext::remember');
assert.ok(billingGuard > createIntent && returnContext > billingGuard
    && merchantParams > returnContext,
    'SIF-confirmed recipient must be checked before storing the return context or rendering');
assert.match(payment, /array_key_exists\('billing', \$sifCourseIntent\)/,
    'an explicit malformed SIF billing field must fail closed while ordinary CURS can omit it');


// UC-014 checkout must fail before any SIF intent if the merchant cannot sign
// Redsys parameters. A failed preflight must not strand a pending DS_ORDER.
const merchantPreflight = payment.indexOf("if (trim((string) getenv('REDSYS_MERCHANT_CODE')) === ''");
const merchantKeyPreflight = payment.indexOf("|| trim((string) getenv('REDSYS_MERCHANT_KEY')) === ''");
assert.ok(merchantPreflight > 0 && merchantKeyPreflight > merchantPreflight
    && merchantPreflight < guard && merchantKeyPreflight < createIntent,
    'merchant credentials must be checked before enrolment/intent');

// Never convert authoritative decimals to floats merely for rendering. The
// non-fractional payment label must show the current charged amount, not total.
assert.ok(payment.includes("$importAPagar = (string) $validatedCheckout['total_amount'];"));
assert.ok(payment.includes("$importPagat = (string) $validatedCheckout['already_paid_amount'];"));
assert.ok(payment.includes("<p><span class='font-weight-bold'>Import a pagar: </span><?php echo htmlspecialchars($importPagare, ENT_QUOTES, 'UTF-8'); ?> euros</p>"));
assert.ok(payment.includes("<p><span class='font-weight-bold'>Preu del curs: </span><?php echo htmlspecialchars($importAPagar, ENT_QUOTES, 'UTF-8'); ?> euros</p>"));
assert.ok(payment.includes("<p><span class='font-weight-bold'>Import pagat: </span><?php echo htmlspecialchars($importPagat, ENT_QUOTES, 'UTF-8'); ?> euros</p>"));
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
