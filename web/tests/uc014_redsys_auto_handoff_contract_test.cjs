'use strict';
// UC-014 static regression only: no database, Redsys requests or browser navigation.
// Run: node web/tests/uc014_redsys_auto_handoff_contract_test.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');

const course = read('web/public/pagina_efectuar_pagament_automatic.php');
const release = read('sif/private/checkout-release/pagina_efectuar_pagament_automatic.php');
assert.equal(course, release, 'PAY private checkout must be byte-for-byte identical to WEB source');

const guard = course.indexOf('CourseCheckoutPostGuard::authorize(');
const review = course.indexOf('CourseBillingConfirmation::confirmReviewed(');
const confirmed = course.indexOf('CourseBillingConfirmation::requireConfirmed(');
const intent = course.indexOf('(new SifRedsysCourseIntentClient())->create(');
const sign = course.indexOf('$miObj->createMerchantSignatureV2($kc)');
const form = course.indexOf('<form id="frm"');
const auto = course.indexOf('if (form) form.submit();');
assert.ok(guard >= 0 && review > guard && confirmed > review && intent > confirmed
  && sign > intent && form > sign && auto > form,
  'checkout authorization, review, SIF intent and signing must precede browser POST');

assert.ok(course.includes("CourseRedsysGatewayGuard::assertTrusted("),
  'Redsys endpoint must stay allowlisted by environment');
assert.ok(course.includes("PrismaPayUrls::assertPayUrl($sifMerchantUrl)"),
  'SIF callback must remain on the approved PAY origin');
assert.ok(course.includes("if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') === '1')"),
  'revoked payment links must still fail closed');
assert.ok(course.includes("htmlspecialchars($gatewayUrl, ENT_QUOTES, 'UTF-8')"),
  'Redsys form action must be HTML-escaped');
assert.match(course, /<form id="frm" name="frm" action="[^\n]+" method="post"/,
  'Redsys handoff must retain a real POST, never a GET redirect');

const handoff = course.slice(course.indexOf('<!doctype html>'));
assert.equal((handoff.match(/<form\b/g) || []).length, 1, 'one gateway POST form');
for (const field of ['Ds_SignatureVersion', 'Ds_MerchantParameters', 'Ds_Signature']) {
  assert.equal((handoff.match(new RegExp('name="' + field + '"', 'g')) || []).length, 1,
    'signed Redsys field ' + field);
}
assert.match(handoff, /<button type="submit">Continuar al pagament segur<\/button>/,
  'manual fallback must work without JavaScript');
assert.match(handoff, /document\.getElementById\('frm'\)/,
  'automatic gateway POST must target the correct form');
assert.match(handoff, /if \(form\) form\.submit\(\);/,
  'the final fiscal confirmation sends directly to the bank');
assert.doesNotMatch(handoff,
  /form_cancelar_dades|form_enviar_dades|Confirmo el pagament|En un altre moment|mostrarEfectuarPagamentAutomatic\.js/,
  'the redundant screen and legacy button handler must not render');
assert.doesNotMatch(handoff,
  /Titular de la targeta:|<div id=['"](?:dni|nom-titular|email)['"]/,
  'the transport handoff must not echo payer identifiers in HTML');

console.log('UC014 direct Redsys handoff: transport, security ordering, mirror and fallback PASS (static only)');
