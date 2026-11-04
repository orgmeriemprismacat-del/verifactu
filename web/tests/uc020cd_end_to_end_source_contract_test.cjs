'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Static source/wiring and manifest regression for the main-based integration.
// This never executes PHP/MySQL, grants a discount, activates flags or invoices.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const get = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const price = get('web/inc/CourseRegistrationPriceGuard.php');
const claim = get('web/inc/CourseRegistrationPromotionGuard.php');
const writer = get('web/ajax/enviarInscripcio.php');
const quote = get('web/inc/CoursePromotionSequentialQuote.php');
const evidence = get('web/inc/CourseTemporalStackedEvidence.php');
const pair = get('web/inc/CourseTemporalStackedSnapshotEnrollment.php');
const preview = get('web/js1619773569/mostrarInscripcions.min.js');
const temporal = get('web/inc/CourseTemporalPromotionEnrollment.php');
const repo = get('sif/src/Repository/LegacyCourseSnapshotRepository.php');
const guard = get('sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php');
const policy = get('sif/src/Repository/TemporalCourseStackedSnapshotPolicy.php');
const fiscal = get('sif/src/Service/LegacyCourseInvoicePayloadBuilder.php');
const webEnv = get('web/inc/development-php-process.environment.example.txt');
const sifEnv = get('sif/config/environments/development.runtime-secrets.example.ini');
const manifest = JSON.parse(get('sif/config/pay-domain-deployment.json'));
const migration = get('web/database/migrations/2026_10_17_course_enrollment_stacked_coupon_snapshot.sql');
const unique = (s,needle) => s.split(needle).length - 1 === 1;
const checks = [
  ['original code claim remains required', claim.includes('public static function claimUnique(')],
  ['standalone branch still bans combinations', claim.includes('COURSE_PROMOTION_COMBINATION_NOT_APPROVED')],
  ['only ACUM1 temporal quote is accepted', claim.includes('public static function validateStackedUnique(')
    && claim.includes('COURSE_STACKED_REQUIRES_ACUM_1')],
  ['client cannot submit prior discount into quote', price.includes('$temporalNetCents = $type >= 11 && $type <= 99 ? $netCents : null;')
    && price.includes('CourseRegistrationPromotionGuard::validateStackedUnique(')],
  ['approved exact-cent quote used', claim.includes('CoursePromotionSequentialQuote::calculate(')
    && quote.includes("'UC020C:CODE:QUOTE:v1'")],
  ['mode 2 is absolute final price', quote.includes('$reduction = $basis - $fixed;')],
  ['ACUM1 basis is previous net, not base', quote.includes('$basis = $acum === 1 ? $preexistingNetCents : $baseCents;')],
  ['no nonpositive Redsys amount', price.includes('self::assertPayablePromotionalEnrollment($promotion);')
    && quote.includes('COURSE_PROMOTION_NET_NOT_PAYABLE')],
  ['browser must confirm the final quote', price.includes("self::cents($posted['preuDescompte'] ?? null) !== $netCents")
    && price.includes('COURSE_PRICE_CHANGED_RECONFIRM')],
  ['temporal proof separately persists the FIRST net', price.includes("'temporal_net' =>")
    && writer.includes('$temporalNetAmount = $approvedPrice[\'temporal_net\'] ?? null;')],
  ['coupon-fiscal bridge gated independently', writer.includes("getenv('WEB_COURSE_STACKED_PROMOTION_ENABLED') !== '1'")
    && writer.includes("getenv('WEB_COURSE_TEMPORAL_PROMOTION_ENABLED') !== '1'")
    && writer.includes("getenv('WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED') !== '1'")],
  ['read-only WEB preflight precedes IDPAG and SMTP', writer.indexOf('CourseTemporalStackedSnapshotEnrollment::assertAvailable(') >= 0
    && writer.indexOf('CourseTemporalStackedSnapshotEnrollment::assertAvailable(')
       < writer.indexOf('$connexio->reserveIdPag();')],
  ['transaction starts before promotion lock', writer.indexOf('$connexio->beginTransaction();')
    < writer.indexOf('CourseRegistrationPromotionGuard::claimUnique(')],
  ['temporal source selected under DB lock before claim',
    writer.indexOf('$temporalLockedProof = CourseTemporalPromotionEnrollment::selectedProof(')
     < writer.indexOf('CourseRegistrationPromotionGuard::claimUnique(')],
  ['locked exact coupon rule compared again', claim.includes('CoursePromotionClaimFingerprint::matches($proof, $latest)')
    && claim.includes('$lockedQuote = CoursePromotionSequentialQuote::calculate(')
    && claim.includes("hash_equals($quote['quote_fingerprint'], $lockedQuote['quote_fingerprint'])")],
  ['coupon CAS binds exact ID, code and ACUM', claim.includes('FROM promocions WHERE CODI_DESCOMPTE = ? FOR UPDATE')
    && claim.includes('AND ACUM = ?')
    && claim.includes("bind_param('isi', $id, $code, $expectedAcum)")],
  ['both WEB commercial proof rows inserted via one path', unique(writer,'CourseTemporalStackedSnapshotEnrollment::insertPair(')
    && pair.includes('CourseTemporalPromotionEnrollment::insertSnapshot(')
    && pair.includes('INSERT INTO course_enrollment_stacked_coupon_snapshot')],
  ['two snapshots saved before durable UC107 receipt/commit', writer.indexOf('CourseTemporalStackedSnapshotEnrollment::insertPair(')
    < writer.indexOf('$uc107Attempt->complete(')
    && writer.indexOf('$uc107Attempt->complete(') < writer.indexOf('$connexio->commitTransaction();')],
  ['no hidden second commit or coupon release', !pair.includes('$db->commit(')
    && !pair.includes('UPDATE promocions') && !writer.includes('SET USED = 0')],
  ['same immutable WEB fingerprints revalidated', evidence.includes('public static function assertMatches(')
    && pair.includes('CourseTemporalStackedEvidence::assertMatches(')],
  ['WEB schema two snapshots guarded by immutability trigger', migration.includes('CREATE TABLE IF NOT EXISTS course_enrollment_stacked_coupon_snapshot')
    && migration.includes('BEFORE UPDATE ON course_enrollment_stacked_coupon_snapshot')
    && migration.includes('BEFORE DELETE ON course_enrollment_stacked_coupon_snapshot')],
  ['price preview uses second WEB read for prior net', preview.includes('function calcularCodiAcumulableUC020(')
    && preview.includes("url: path + 'ajax/calcularPreu.php'")
    && preview.includes('esCalculPreuVigentUC020(uc020RequestVersion)')],
  ['preview retains temporal discount type on stacked coupon', preview.includes("tipusPreuAplicat = acum === '1' ? anterior.type : 0;")],
  ['preview handles only supported combinations', preview.includes('tipus < 11 || tipus > 99')
    && preview.includes('No es pot verificar el descompte acumulable')],
  ['fiscal SIF reader only consumes paired WEB rows', repo.includes('TemporalCourseStackedSnapshotReader())->loadOptional(')
    && repo.includes('TemporalCourseStackedSnapshotPolicy::fromRows(')],
  ['fiscal downstream flag remains independent and OFF by default',
    repo.includes("getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED') === '1'")
    && guard.includes("getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED') !== '1'")],
  ['fiscal output keeps temporal and coupon reductions separate',policy.includes("'components' => [")
    && fiscal.includes('CourseInstallmentDiscountComponentsAllocator')
    && fiscal.includes('InvoiceDiscountLineSplitter')],
  ['existing UC019 joined writer not lost', writer.includes('Uc019AffiliateEnrollmentPriceFreeze::freeze(')
    && writer.includes('UC019_AFFILIATE_AUTHORITATIVE_PRICE_REQUIRED')],
  ['UC107 idempotent receipt preserved', writer.includes('$uc107Attempt->complete(')
    && writer.includes('$uc107Scope->confirmPersisted(')],
  ['gates explicitly OFF in both DEV examples', webEnv.includes('WEB_COURSE_STACKED_PROMOTION_ENABLED=0')
    && sifEnv.includes('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED="0"')
    && !webEnv.includes('WEB_COURSE_STACKED_PROMOTION_ENABLED=1')],
  ['manifest retains all main SIF sources plus owner files',manifest.sifFiles.length >= 915
    && manifest.webRuntimeFiles.length >= 662 && manifest.webFiles.length >= 124],
  ['manifest has no duplicated paths', ['sifFiles','webRuntimeFiles','webFiles'].every(k=>
    manifest[k].length===new Set(manifest[k]).size)],
  ['required owner runtime entries are present exactly once',[
    'inc/CoursePromotionClaimFingerprint.php','inc/CoursePromotionSequentialQuote.php',
    'inc/CourseTemporalPromotionEnrollment.php','inc/CourseTemporalStackedEvidence.php',
    'inc/CourseTemporalStackedSnapshotEnrollment.php','inc/MeetingPromotionPreview.php',
  ].every(x=>manifest.webRuntimeFiles.filter(s=>s===x).length===1)],
  ['main UC019 and fiscal dependencies never pruned',[
    'src/Service/UsocDeniedOfferCheckoutProof.php',
    'src/Aeat/AeatRecipientCountryCatalog.php',
    'src/Service/SpanishNifControlDiagnostic.php',
  ].every(x=>manifest.sifFiles.includes(x))],
  ['no implicit environment activation',!writer.includes('putenv(')
    && !claim.includes('putenv(') && !repo.includes('putenv(')],
];
for (const [label,yes] of checks) assert.ok(yes,label);
console.log('UC020cdAtomicStackedSourceContract: '+checks.length
  +' structural PASS; PHP/MySQL/browser/SMTP/Redsys/SIF/AEAT NOT EXECUTED');
