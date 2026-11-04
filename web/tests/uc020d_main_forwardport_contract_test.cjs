'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Code-presence regression for the curated main-based UC-020d forward-port.
// Checks structure, not actual SQL locks or a deployed checkout.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const price = read('web/inc/CourseRegistrationPriceGuard.php');
const coupon = read('web/inc/CourseRegistrationPromotionGuard.php');
const activation = read('web/inc/CourseRegistrationDevActivation.php');
const writer = read('web/ajax/enviarInscripcio.php');
const meeting = read('web/ajax/obtenirCodisPromo.php');
const mailTemplate = read('web/templates/inscripcions/enviamentInscripcioCurt.php');
const mailFormatter = read('web/inc/CoursePromotionMailDescription.php');
const pureRunner = read('web/tests/run-uc020d-pure.php');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const entries = [...(manifest.webFiles || []), ...(manifest.webRuntimeFiles || [])];
const occurrences = (str,needle) => str.split(needle).length-1;
const begin=writer.indexOf('$connexio->beginTransaction();');
const academic=writer.indexOf('CourseRegistrationPromotionGuard::assertCourseTariffBinding(');
const claim=writer.indexOf('CourseRegistrationPromotionGuard::claimUnique(');
const snapshot=writer.indexOf('CourseRegistrationPromotionGuard::insertPriceSnapshot(');
const commit=writer.indexOf('$connexio->commitTransaction();');
const idpag=writer.indexOf('$connexio->reserveIdPag();');
const rollbackGate=writer.indexOf('CourseRegistrationDevActivation::promoBlockedByPricingRollback(');
const check = [
  ['preserve merged AP fallback', price.includes('allowsPrismaStudentFallback(')],
  ['only WEB DB supplies promotion proof', price.includes("'base_price_proof'] = self::baseTariffProof(")],
  ['strict coupon POST typing', price.includes('self::promotionClaims($posted)')],
  ['UNIQUE note uses approved money instead of TIPUS_CALC as euros',
    price.includes('public static function uniquePromotionNote(')
      && price.includes("['observation_note'] = self::uniquePromotionNote(")
      && writer.includes("$promotion['observation_note']")
      && !writer.includes("explode('|', $promocioAplicada)[2]")],
  ['UNIQUE note is frozen inside authoritative price guard before side effects',
    price.indexOf("['observation_note'] = self::uniquePromotionNote(")
      > price.indexOf("self::baseTariffProof(")
      && writer.indexOf('CourseRegistrationPriceGuard::validate(')
        < writer.indexOf('$connexio->reserveIdPag();')],

  ['price quotation includes effective window', price.includes('SELECT IMPORT, DATAI, DATAF FROM preu')],
  ['no implicit fiscal flag activation', !writer.includes('putenv(')],
  ['reject promotion in pricing-OFF before IDPAG', rollbackGate >= 0 && rollbackGate < idpag],
  ['reject simultaneous UNIQUE and MEETING before DB and IDPAG',
    (() => {
      const both = writer.indexOf("trim($promocioAplicada) !== '' && trim($promocioATrobadaplicada) !== ''");
      const lookup = writer.indexOf('SELECT ID_CURS, DATAI, DATAF, HORES');
      return both >= 0 && both < lookup && both < idpag;
    })()],

  ['activation helper contains explicit fail-closed rule', activation.includes('function promoBlockedByPricingRollback(')],
  ['inbound form type check precedes quote lookup', writer.indexOf("!is_string($promocioAplicada)") < writer.indexOf('CourseRegistrationPriceGuard::validate(')],
  ['academic course row identity sourced with ESTAT', writer.includes('SELECT ID_CURS, DATAI, DATAF, HORES, DATA_RESOL, ID_PREU, ESTAT FROM curs WHERE CURS=?')],
  ['academic claim locks exact ID_CURS identity, not merely price and scope',
    writer.includes('(string) $idCursServidor')
      && coupon.includes('SELECT ID_CURS, ID_PREU, HORES, ESTAT FROM curs')
      && coupon.includes('hash_equals($expectedCourseId, $lockedCourseId)')],
  ['course binding checked in transaction before coupon claim', begin >= 0 && academic > begin && claim > academic],
  ['one promo claim and one snapshot', occurrences(writer,'CourseRegistrationPromotionGuard::claimUnique(') === 1 && occurrences(writer,'CourseRegistrationPromotionGuard::insertPriceSnapshot(') === 1],
  ['freeze snapshot before commit', snapshot > claim && commit > snapshot],
  ['course uses protected original tariff and InnoDB', coupon.includes('COURSE_PROMOTION_COURSE_REQUIRES_INNODB') && coupon.includes('FROM curs\n               WHERE CURS = ? AND ANY = ? AND MES = ? FOR SHARE')],
  ['personal code protected by FOR UPDATE', coupon.includes('FROM promocions WHERE CODI_DESCOMPTE = ? FOR UPDATE')],
  ['reusable meeting code protected by FOR SHARE', coupon.includes("SUBSTRING_INDEX(CODI_DESCOMPTE, '|', 1) = ? FOR SHARE")],
  ['meeting lookup uses reviewed backend helper', meeting.includes("require_once __DIR__ . '/../inc/MeetingPromotionPreview.php'")],
  ['internal email distinguishes amount from final fixed price',
    mailTemplate.includes('CoursePromotionMailDescription::unique(')
      && mailFormatter.includes('Codi promocional amb preu final de ')
      && !mailTemplate.includes("explode('|', $promocioAplicada)[2]")],
  ['strict mail helper included once in runtime manifest',
    entries.filter(x=>x==='inc/CoursePromotionMailDescription.php').length === 1],
  ['no undefined optional fragments in real mail template',
    mailTemplate.includes("$textPagament = '';")
      && mailTemplate.includes("$textTipusDescompte = '';")],
  ['synthetic real-template regression is in the pure runner',
    pureRunner.includes("'uc020d_promotion_email_template_pure_test.php' => 18")],
  ['zero-net coupons refused by server before UC107 STARTED, IDPAG and SMTP',
    price.includes('public static function assertPayablePromotionalEnrollment(')
      && price.includes("throw new RuntimeException('COURSE_PROMOTION_ZERO_NET_FLOW_UNQUALIFIED')")
      && price.includes("throw new RuntimeException('COURSE_PROMOTION_NO_EFFECTIVE_DISCOUNT')")
      && price.includes('self::assertPayablePromotionalEnrollment($promotion);')
      && price.indexOf('self::assertPayablePromotionalEnrollment($promotion);')
        < price.indexOf("['observation_note'] = self::uniquePromotionNote(")
      && writer.indexOf('CourseRegistrationPriceGuard::validate(') < idpag],
  ['academic InnoDB checked before mail and rechecked under enrollment transaction',
    coupon.includes('public static function assertCourseTransactionalEngine(mysqli $db)')
      && price.includes('CourseRegistrationPromotionGuard::assertCourseTransactionalEngine($db);')
      && coupon.includes('self::assertCourseTransactionalEngine($db);')
      && price.indexOf('CourseRegistrationPromotionGuard::assertCourseTransactionalEngine($db);')
        < price.indexOf("['observation_note'] = self::uniquePromotionNote(")],
  ['both new fail-closed PHP suites are wired in the offline runner',
    pureRunner.includes("'uc020d_zero_net_checkout_gate_pure_test.php' => 22")
      && pureRunner.includes("'uc020d_course_engine_preflight_pure_test.php' => 19")],
  ['WEB reports zero-net or nontransactional engine without unsafe browser retry',
    writer.includes("if ($reason === 'COURSE_PROMOTION_ZERO_NET_FLOW_UNQUALIFIED')")
      && writer.includes("elseif ($promotionEngineUnready)")
      && writer.includes("http_response_code($unavailable ? 503 : 409);")
      && writer.includes("$uc107Scope->release($priceError);")],
  ['meeting edition is canonical before the downstream mail template',
    coupon.includes('public static function assertMeetingCanonicalScope(')
      && coupon.includes('self::assertMeetingCanonicalScope((string) $scope, $courseCode, $edition);')
      && coupon.includes("preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $parts[2])")
      && coupon.indexOf('self::assertMeetingCanonicalScope((string) $scope, $courseCode, $edition);')
        < coupon.indexOf('self::assertMeetingWindow((string) $rawCode, $starts);')],
  ['snapshot table shape is tested with zero-row SELECT before IDPAG and mail',
    coupon.includes('public static function assertSnapshotInsertReadiness(mysqli $db)')
      && coupon.includes('FROM course_enrollment_pricing_snapshot LIMIT 0')
      && price.includes('CourseRegistrationPromotionGuard::assertSnapshotInsertReadiness($db);')
      && price.indexOf('CourseRegistrationPromotionGuard::assertSnapshotInsertReadiness($db);')
        < price.indexOf("['observation_note'] = self::uniquePromotionNote(")
      && writer.indexOf('CourseRegistrationPriceGuard::validate(') < idpag],
  ['mysqli errors from preflight are mapped to technical 503',
    coupon.includes("throw new RuntimeException('COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY', 0, $error);")
      && writer.includes("'COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY',")
      && writer.includes('http_response_code($unavailable ? 503 : 409);')],
  ['canonical scope and snapshot schema guards included in the offline runner',
    pureRunner.includes("'uc020d_meeting_canonical_scope_pure_test.php' => 30")
      && pureRunner.includes("'uc020d_snapshot_readiness_pure_test.php' => 29")],
  ['fingerprint listed once in manifest', entries.filter(x=>x==='inc/CoursePromotionClaimFingerprint.php').length === 1],
  ['meeting helper listed once in manifest', entries.filter(x=>x==='inc/MeetingPromotionPreview.php').length === 1],
  ['no claim when pricing rollback disables commercial validation', writer.indexOf('promoBlockedByPricingRollback(') < writer.indexOf('mustValidateSubmittedDiscount(')],
];
for (const [label, ok] of check) assert.ok(ok, label);
console.log('UC020dMainForwardPort: ' + check.length + ' structural PASS; MySQL/E2E NOT EXECUTED');
