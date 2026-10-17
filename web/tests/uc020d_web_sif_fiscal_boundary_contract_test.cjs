'use strict';
// UC-020d: WEB->PAY/SIF static safety boundary on the EXACT checkout sources.
// This is not a MySQL/Redsys/AEAT or fiscal acceptance test.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');

const writer = read('web/ajax/enviarInscripcio.php');
const pricing = read('web/inc/CourseRegistrationPriceGuard.php');
const coupon = read('web/inc/CourseRegistrationPromotionGuard.php');
const activation = read('web/inc/CourseRegistrationDevActivation.php');
const sifReader = read('sif/src/Repository/LegacyCourseSnapshotRepository.php');
const fiscal = read('sif/src/Service/LegacyCourseInvoicePayloadBuilder.php');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const runtime = [...(manifest.webFiles || []), ...(manifest.webRuntimeFiles || [])];

const begin = writer.indexOf('$connexio->beginTransaction();');
const claim = writer.indexOf('CourseRegistrationPromotionGuard::claimUnique(');
const snapshot = writer.indexOf('CourseRegistrationPromotionGuard::insertPriceSnapshot(');
const commit = writer.indexOf('$connexio->commitTransaction();');
const idpag = writer.indexOf('$connexio->reserveIdPag();');
const bridge = writer.indexOf("getenv('WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED') !== '1'");
const priceValidation = writer.indexOf('CourseRegistrationPriceGuard::validate(');

const checks = [
  ['server validates the price before IDPAG', priceValidation >= 0 && idpag > priceValidation],
  ['WEB fiscal-bridge opt-in gates promoted checkout before IDPAG',
    bridge >= 0 && bridge > priceValidation && idpag > bridge],
  ['WEB prevents client-priced promotion on authoritative pricing rollback',
    writer.includes('CourseRegistrationDevActivation::promoBlockedByPricingRollback(')
      && activation.includes('return !$pricingEnabled && ($uniqueCode !== \'\' || $meetingCode !== \'\');')],
  ['WEB performs atomic claim plus snapshot in the enrollment transaction',
    begin >= 0 && claim > begin && snapshot > claim && commit > snapshot],
  ['WEB snapshot persists exact approved gross, reduction, and net',
    coupon.includes('self::validatedSnapshotAmounts(')
      && coupon.includes('INSERT INTO course_enrollment_pricing_snapshot')
      && coupon.includes('BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT')],
  ['WEB rejects unqualified zero-amount PAY path',
    pricing.includes('COURSE_PROMOTION_ZERO_NET_FLOW_UNQUALIFIED')],
  ['WEB does not allow automatic USED release on payment errors',
    !/UPDATE\s+promocions\s+SET\s+USED\s*=\s*0/i.test(writer + coupon)],
  ['standalone ACUM=1 is permitted only without a previous discount',
    coupon.includes("$regularDiscountType !== 0")
      && coupon.includes('singleCodeAccumulation($accum)')
      && coupon.includes("'acum' => $singleAccum")
      && coupon.includes('if ((string) $accum !== (string) $expectedAcum)')
      && coupon.includes("bind_param('isi', $id, $code, $expectedAcum)")],
  ['combined ACUM1 requires preflight and claim before two frozen snapshots',
    pricing.includes("getenv('WEB_COURSE_STACKED_PROMOTION_ENABLED') !== '1'")
      && coupon.includes('CourseTemporalStackedCheckoutPlan::quote(')
      && writer.includes('CourseTemporalStackedSnapshotEnrollment::insertPair(')
      && writer.indexOf('CourseRegistrationPromotionGuard::claimUnique(')
        < writer.indexOf('CourseTemporalStackedSnapshotEnrollment::insertPair(')
      && writer.indexOf('CourseTemporalStackedSnapshotEnrollment::insertPair(')
        < writer.indexOf('$connexio->commitTransaction();')],
  ['SIF reader has separate explicit opt-in',
    sifReader.includes("getenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED') === '1'")],
  ['SIF source is frozen WEB snapshot by enrollment ID',
    sifReader.includes('FROM course_enrollment_pricing_snapshot WHERE ID_INSC = ?')],
  ['SIF binds frozen amount to IDPAG and A_PAGAR',
    sifReader.includes("(int) $row['IDPAG'] !== $idpag")
      && sifReader.includes("$registered !== $net")],
  ['SIF checks the discount arithmetic before accepting the frozen source',
    sifReader.includes('$discount !== $base - $net')
      && sifReader.includes('$base <= $net')],
  ['SIF accepts only known frozen promotion kinds and modes',
    sifReader.includes("['UNIQUE', 'MEETING']")
      && sifReader.includes("['PERCENT', 'AMOUNT', 'FIXED']")],
  ['SIF forwards verified snapshot to fiscal builder',
    sifReader.includes("$context['discount'] = $discount;")
      && fiscal.includes('$this->discountSnapshot($snapshot, $inscription)')
      && fiscal.includes('$this->discountFields(')],
  ['SIF fiscal builder validates discounted total against the payment',
    fiscal.includes('$baseCents - $discountCents !== $totalCents')],
  ['fiscal bridge never enabled implicitly in WEB source',
    !writer.includes('putenv(')
      && !activation.includes("putenv(")],
  ['WEB packaged source and guards each have one runtime entry',
    ['ajax/enviarInscripcio.php',
     'inc/CourseRegistrationPriceGuard.php',
     'inc/CourseRegistrationPromotionGuard.php'].every(
      file => runtime.filter(item => item === file).length === 1)],
];
for (const [description, passed] of checks) {
  assert.ok(passed, description);
}
console.log('UC020dWebSifFiscalBoundary: ' + checks.length
  + ' structural PASS; no DB, HTTP, SMTP, Redsys, SIF or AEAT executed');
