'use strict';

/**
 * UC-117: read-only STATIC gate for the WEB writer's price-guard-OFF path.
 * This never contacts DB/SMTP/TPV and is NOT an HTTP/transaction test.
 *
 * node web/tests/uc117_promo_pricing_off_static_contract_test.cjs
 * node web/tests/uc117_promo_pricing_off_static_contract_test.cjs /tmp/overlay/web/ajax/enviarInscripcio.php
 *
 * Non-zero result intentionally blocks claiming coverage until the writer
 * owner adds a fail-closed gate BEFORE IDPAG / mail / enrollment insertion.
 */
const fs = require('node:fs');
const path = require('node:path');

function hasFailClosedCouponGuardBeforeAP(fallback) {
  const ap = fallback.indexOf('if ($tipusDescompte == 1)');
  if (ap < 0) return false;
  const beforeAP = fallback.slice(0, ap);
  const ifBlocks = /if\s*\(([\s\S]*?)\)\s*\{([\s\S]*?)\}/g;
  let found;
  let personalRejected = false;
  let meetingRejected = false;
  while ((found = ifBlocks.exec(beforeAP)) !== null) {
    const condition = found[1];
    const body = found[2];
    // A status code without return/exit does not stop an enrollment.
    const thrown = /throw\s+new\s+\\?RuntimeException\s*\(/i.test(body);
    const rejectedAndStopped = /http_response_code\s*\(\s*409\s*\)/i.test(body)
      && /\b(?:return|exit)\s*(?:\([^)]*\))?\s*;/i.test(body);
    const rejects = thrown || rejectedAndStopped;
    if (!rejects) continue;
    if (condition.includes('$promocioAplicada')) personalRejected = true;
    if (condition.includes('$promocioATrobadaplicada')) meetingRejected = true;
  }
  // Both fields must be denied, either together or by separate guards.
  return personalRejected && meetingRejected;
}

const fixtures = [
  ['missing gate', ' $preuCar = $numPreuCar->obtenirNumero(); if ($tipusDescompte == 1) {}', false],
  ['only rejects temporal type', "if ($tipusDescompte >= 11) { throw new RuntimeException('TEMPORAL'); } if ($tipusDescompte == 1) {}", false],
  ['guard incorrectly placed after AP', "if ($tipusDescompte == 1) {} if ($promocioAplicada !== '' || $promocioATrobadaplicada !== '') { http_response_code(409); }", false],
  ['guard present before AP', "if ($promocioAplicada !== '' || $promocioATrobadaplicada !== '') { http_response_code(409); return; } if ($tipusDescompte == 1) {}", true],
  ['separate guards valid', "if ($promocioAplicada !== '') { throw new RuntimeException('DENIED'); } if ($promocioATrobadaplicada !== '') { http_response_code(409); return; } if ($tipusDescompte == 1) {}", true],
  ['status without return does not block', "if ($promocioAplicada !== '' || $promocioATrobadaplicada !== '') { http_response_code(409); } if ($tipusDescompte == 1) {}", false],
  ['only one coupon blocked', "if ($promocioAplicada !== '') { http_response_code(409); } if ($tipusDescompte == 1) {}", false],
];
let fixturesPass = 0;
for (const [name, fragment, expected] of fixtures) {
  const got = hasFailClosedCouponGuardBeforeAP(fragment);
  if (got !== expected) {
    console.error('FAIL fixture: ' + name + ' expected ' + expected + ' got ' + got);
    process.exit(1);
  }
  fixturesPass++;
}
console.log('PASS STATIC HARNESS: ' + fixturesPass + '/' + fixtures.length);

const writer = path.resolve(process.argv[2] || path.join(__dirname, '..', 'ajax', 'enviarInscripcio.php'));
const source = fs.readFileSync(writer, 'utf8');
// Main after #1013 uses mustValidateSubmittedDiscount(pricingFromEnvironment(), ...).
// Keep both historical and current anchors; fail closed on unknown flow.
const anchors = [
  'if (CourseRegistrationDevActivation::mustValidateSubmittedDiscount(',
  'if (CourseRegistrationDevActivation::pricingFromEnvironment())',
].map(token => source.indexOf(token)).filter(index => index >= 0);
const authorized = anchors.length ? Math.min(...anchors) : -1;
const beforeIdpag = source.indexOf('$connexio->reserveIdPag()', authorized);
if (authorized < 0 || beforeIdpag <= authorized) {
  console.error('FAIL: unknown writer control-flow anchors; manually re-audit ' + writer);
  process.exit(1);
}
const priceSection = source.slice(authorized, beforeIdpag);
const legacyElse = priceSection.lastIndexOf('\n\t} else {');
if (legacyElse < 0) {
  console.error('FAIL: pricing-disabled branch not located; manually re-audit ' + writer);
  process.exit(1);
}
const fallback = priceSection.slice(legacyElse + '\n\t} else {'.length);
if (!hasFailClosedCouponGuardBeforeAP(fallback)) {
  console.error('FAIL UC117_FALLBACK_PROMO_GUARD: pricing OFF does not reject both');
  console.error('fail-closed personal/meeting coupon check before Alumne PrisMa, IDPAG and SMTP.');
  console.error('Owner: writer UC-020c/#978; do not patch from UC-117/#943.');
  process.exit(1);
}
console.log('PASS STATIC CONTRACT: both coupon fields are denied before IDPAG when pricing is OFF');
