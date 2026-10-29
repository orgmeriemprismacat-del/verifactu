'use strict';
// This is a code-only integration contract, NOT a deployment qualification.
// Read source files and the packaged source manifest; no I/O to SIF/WEB DB.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {inspect}=require('../scripts/preflight-uc019-functional-code.cjs');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
let pass=0;
const ok=(val,label)=>{assert.ok(val,label);++pass;};
const result=inspect(root);
ok(result.code_ready===true,JSON.stringify(result.tests.filter(x=>x.status!=='READY')));
ok(result.operational_go===false,'code readiness must never be operational GO');
ok(result.owner_blockers.length===0,'owner #978/#996 hooks are now integrated');
ok(result.missing_runtime.length===0,'all required UC019 runtime entries packaged');
const m=JSON.parse(read('sif/config/pay-domain-deployment.json'));
for(const [key,directory]of [['sifFiles','sif'],['webFiles','web'],['webRuntimeFiles','web']]){
  ok(Array.isArray(m[key])&&new Set(m[key]).size===m[key].length,key+' unique');
  const missing=m[key].filter(p=>!fs.existsSync(path.join(root,directory,p)));
  ok(missing.length===0,key+' all paths physically present: '+missing.slice(0,10).join(','));
}
// Runtime manifests are additive: unrelated merged UCs must not break UC019.
// Check the actual shipping surfaces instead of freezing the 17/10 file counts.
const uc019Packaged = {
  sifFiles: [
    'public/api/usoc/manage.php',
    'scripts/process-usoc-secretary-notifications.php',
    'src/Service/UsocSecretaryValidationService.php',
    'src/Service/UsocSecretaryNotificationService.php',
    'src/Service/RedsysUsocInvoiceService.php',
    'src/Service/UsocEntityInvoiceService.php',
    'src/Service/UsocDeniedOfferCheckoutProof.php',
    'src/Repository/UsocAffiliateDiscountSnapshotReader.php',
  ],
  webFiles: [
    'ajax/enviarInscripcio.php',
    'ajax/enviarInscripcioAfiliat.php',
  ],
  webRuntimeFiles: [
    'inc/Uc019AffiliateEnrollmentPriceFreeze.php',
    'inc/Uc019DeniedWebOfferGuard.php',
    'inc/Uc019DeniedOfferConsentPolicy.php',
  ],
};
for (const [key, paths] of Object.entries(uc019Packaged)) {
  const missing = paths.filter(file => !m[key].includes(file));
  ok(missing.length === 0, 'UC019 ' + key + ' missing: ' + missing.join(', '));
}
const writer=read('web/ajax/enviarInscripcio.php');
const freeze=writer.indexOf('Uc019AffiliateEnrollmentPriceFreeze::freeze(');
const inserted=writer.indexOf('$idInserit = $connexio->lastInsertId()');
const completed=writer.indexOf('$uc107Attempt->complete(');
const commit=writer.indexOf('$connexio->commitTransaction()');
ok(writer.includes('|| $submittedDiscountType === 4'),'affiliate always server price validated');
ok(inserted>=0&&inserted<freeze&&freeze<completed&&completed<commit,
 'affiliate snapshot frozen between INSERT and UC107 commit');
ok(writer.includes("($approvedPrice['promotion'] ?? null) !== null"),
 'unapproved stacked promotion rejected for affiliate');

const directAp=read('sif/src/Service/PrismaStudentCourseCheckoutService.php');
ok(directAp.includes('SELECT ID, IDPAG, `ANY`, MES, CURS'),
 'internal AP legacy SELECT quotes the reserved WEB year column');
const deniedStart=directAp.indexOf('if ($apRoute === UsocPrismaStudentCheckoutStatePolicy::DENIED_USOC)',directAp.indexOf('$priorLegacyAmount'));
const originalStart=directAp.indexOf('} else {',deniedStart);
const deniedBlock=directAp.slice(deniedStart,originalStart);
ok(deniedStart>=0 && originalStart>deniedStart &&
   deniedBlock.includes("$rawDsOrder = $intentRequest['ds_order'] ?? null;") &&
   deniedBlock.includes("preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)") &&
   !deniedBlock.includes('trim('),
 'internal denied USOC AP validates exact DS_ORDER without trimming');
ok(directAp.slice(originalStart).includes("trim((string) ($intentRequest['ds_order'] ?? ''))"),
 'ordinary UC020 internal AP contract remains compatible');
const ap=read('sif/src/Service/RedsysCoursePaymentIntentService.php');
ok(ap.includes("findUnnotifiedBySource($sifDb, 'CURS', $sourceId, true)"),
 'preserve main CURS pending-intent row lock');
ok(ap.includes("findUnnotifiedBySource($sifDb, 'USOC_ALUMNE', $sourceId, true)"),
 'preserve main USOC pending-intent row lock');
ok(ap.includes('Invalid Redsys course DS_ORDER') &&
   !ap.includes("trim((string) ($input['ds_order'] ?? ''))"),
 'raw DS_ORDER cannot be trimmed on ingress');
ok(ap.indexOf('UsocDeniedPrismaStudentDecisionPolicy::fromProof')
   <ap.indexOf('$dsOrder = $this->dsOrder($requestedDsOrder)',ap.indexOf('UsocDeniedPrismaStudentDecisionPolicy::fromProof')),
 'AP denial proven before DS_ORDER creation');
ok(ap.indexOf('UsocDeniedOrdinaryPricePolicy::fromProof')
   <ap.indexOf('$createdBy = trim('),'ordinary denial price proven before commercial staging');
const webGate=read('web/inc/JasomNovicePaymentGate.php');
ok(webGate.includes('if ($discountType === 4')&&webGate.includes('[5, 6, 7, 8]'),
 'unvalidated USOC and pending documentary discounts remain blocked');
ok(webGate.includes('Uc019DeniedWebOfferGuard::assertFrozenWebOffer'),
 'WEB denial proof sourced from database, never a POST price');
const selector=read('web/ajax/mostrar_pagina_pagament_automatic.php');
ok(selector.includes('UC019_DENIAL_REQUIRES_USOC2_HANDOFF') &&
   selector.includes('Uc019DeniedWebOfferGuard::assertFrozenWebOffer'),
 'denied page requires usoc2 and frozen offer');
const confirmation=read('web/pagina_confirmar_facturacio_automatic.php');
ok(confirmation.includes('name="uc019_accept_offer"') &&
   confirmation.indexOf('Uc019DeniedOfferConsentPolicy::assertConfirmed')
   < confirmation.indexOf('CourseBillingConfirmation::confirm'),
 'student accepts frozen replacement before billing confirmation');
ok(read('web/inc/CourseBillingConfirmation.php').includes('Uc019DeniedOfferConsentPolicy::identity'),
 'billing nonce binds requestId and full replacement NET');
const affiliate=read('sif/src/Repository/UsocAffiliateDiscountSnapshotReader.php');
ok(affiliate.includes('FROM usoc_affiliate_enrollment_price_snapshot') &&
   !affiliate.includes('FROM preu p INNER JOIN descomptes'),
 'affiliate receipt never reconstructs the past from live WEB tariffs');
const sql=read('web/database/migrations/2026_10_17_uc019_affiliate_enrollment_price_snapshot.sql');
ok(sql.includes('BEFORE UPDATE')&&sql.includes('BEFORE DELETE')&&sql.includes('ENGINE=InnoDB'),
 'unapplied WEB migration includes immutable constraints');
console.log('UC019 integrated code ownership: '+pass+' PASS / 0 FAIL; OPERATIONAL_GO=false');
