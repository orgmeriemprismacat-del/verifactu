'use strict';
// UC-019 code readiness is distinct from migration, integration and runtime GO.
// Read-only. It never connects to a database, sends mail, creates a payment or
// changes hosting configuration. Use against an actual complete checkout.
const fs=require('node:fs');
const path=require('node:path');
const checklist=[
  {name:'denial_source',file:'sif/src/Service/UsocDeniedOfferCheckoutProof.php',
   require:['class UsocDeniedOfferCheckoutProof','FROM usoc_validation_decision','FROM curs','LIMIT 2']},
  {name:'denial_ap_policy',file:'sif/src/Service/UsocDeniedPrismaStudentDecisionPolicy.php',
   require:['class UsocDeniedPrismaStudentDecisionPolicy','UC019_DENIED_AP_FROZEN_V1']},
  {name:'denial_internal_route',file:'sif/src/Service/PrismaStudentCourseCheckoutService.php',
   require:['UsocPrismaStudentCheckoutStatePolicy::resolve','UsocDeniedOfferCheckoutProof','UsocDeniedPrismaStudentDecisionPolicy::fromProof']},
  {name:'denial_state_guard',file:'sif/src/Service/UsocPrismaStudentCheckoutStatePolicy.php',
   require:['class UsocPrismaStudentCheckoutStatePolicy','DENIED_USOC_AP']},
  {name:'denial_web_preview_helper',file:'web/inc/Uc019DeniedWebOfferGuard.php',
   require:['class Uc019DeniedWebOfferGuard','assertFrozenWebOffer','UC019_DENIED_OFFER_SIF_ONLY_NO_LEGACY']},
  {name:'denial_web_checkout_gate',owner_pr:996,file:'web/inc/JasomNovicePaymentGate.php',
   require:['Uc019DeniedWebOfferGuard::assertFrozenWebOffer',
    'if ($deniedUsoc && !$deniedVerified)',
    'if ($discountType === 4','!in_array($enrollment[']},
  {name:'denial_browser_usoc2',file:'web/ajax/mostrar_pagina_pagament_automatic.php',
   require:['UC019_DENIAL_REQUIRES_USOC2_HANDOFF','Uc019DeniedWebOfferGuard::assertFrozenWebOffer']},
  {name:'denial_browser_display',file:'web/PagamentCursAutomatic.php',
   require:['Uc019DeniedWebOfferGuard::mayDisplay','uc019DeniedView']},
  {name:'denial_consent',file:'web/inc/Uc019DeniedOfferConsentPolicy.php',
   require:['class Uc019DeniedOfferConsentPolicy','assertConfirmed']},
  {name:'denial_billing_ui',file:'web/pagina_confirmar_facturacio_automatic.php',
   require:['Uc019DeniedOfferConsentPolicy::assertConfirmed','name="uc019_accept_offer"']},
  {name:'denial_billing_nonce',file:'web/inc/CourseBillingConfirmation.php',
   require:['Uc019DeniedOfferConsentPolicy::identity']},
  {name:'denial_ordinary_price',file:'sif/src/Service/UsocDeniedOrdinaryPricePolicy.php',
   require:['class UsocDeniedOrdinaryPricePolicy','UC019_DENIED_ORDINARY_FROZEN_V1']},
  {name:'affiliate_web_freeze',file:'web/inc/Uc019AffiliateEnrollmentPriceFreeze.php',
   require:['class Uc019AffiliateEnrollmentPriceFreeze','FOR UPDATE','USOC_AFFILIATE_REQUIRES_INNODB']},
  {name:'affiliate_sif_reader',file:'sif/src/Repository/UsocAffiliateDiscountSnapshotReader.php',
   require:['usoc_affiliate_enrollment_price_snapshot','FROM usoc_affiliate_enrollment_price_snapshot'],
   forbid:['FROM preu p INNER JOIN descomptes']},
  {name:'affiliate_sql_immutable',file:'web/database/migrations/2026_10_17_uc019_affiliate_enrollment_price_snapshot.sql',
   require:['usoc_affiliate_enrollment_price_snapshot','BEFORE UPDATE','BEFORE DELETE']},
  // The owner PRs must put these calls in their existing transactional/guarded paths.
  {name:'affiliate_writer_hook',owner_pr:978,file:'web/ajax/enviarInscripcio.php',
   require:['Uc019AffiliateEnrollmentPriceFreeze::freeze','CourseRegistrationPriceGuard::validate','beginTransaction','commitTransaction']},
  {name:'denial_pay_dispatch',owner_pr:996,file:'sif/src/Service/RedsysCoursePaymentIntentService.php',
   require:['UsocDeniedOfferCheckoutProof','UsocDeniedOrdinary',
    'UsocDeniedPrismaStudentDecisionPolicy',
    "findUnnotifiedBySource($sifDb, 'CURS', $sourceId, true)",
    "findUnnotifiedBySource($sifDb, 'USOC_ALUMNE', $sourceId, true)",
    'Invalid Redsys course DS_ORDER']},
];
const requiredRuntime=[
 'src/Service/UsocDeniedOfferCheckoutProof.php',
 'src/Service/UsocDeniedPrismaStudentDecisionPolicy.php',
 'src/Service/UsocPrismaStudentCheckoutStatePolicy.php',
 'src/Service/UsocDeniedOrdinaryPricePolicy.php',
 'src/Repository/UsocAffiliateDiscountSnapshotReader.php',
];
const requiredWebRuntime=['inc/Uc019AffiliateEnrollmentPriceFreeze.php',
 'inc/Uc019DeniedWebOfferGuard.php','inc/Uc019DeniedOfferConsentPolicy.php'];
function inspect(root){
 const tests=checklist.map(check=>{
   let src;
   try{src=fs.readFileSync(path.resolve(root,check.file),'utf8');}
   catch(_){return {name:check.name,file:check.file,owner_pr:check.owner_pr||null,status:'MISSING_SOURCE'};}
   const missing=check.require.filter(x=>!src.includes(x));
   const forbidden=(check.forbid||[]).filter(x=>src.includes(x));
   return {name:check.name,file:check.file,owner_pr:check.owner_pr||null,
     status:missing.length||forbidden.length?'MISSING_WIRING':'READY',missing,forbidden};
 });
 const manifestPath=path.resolve(root,'sif/config/pay-domain-deployment.json');
 let manifest;
 try{manifest=JSON.parse(fs.readFileSync(manifestPath,'utf8'));}
 catch(_){manifest=null;}
 const runtimeMissing=manifest&&Array.isArray(manifest.sifFiles)&&Array.isArray(manifest.webRuntimeFiles)
   ? [...requiredRuntime.filter(p=>!manifest.sifFiles.includes(p)).map(p=>'sif/'+p),
      ...requiredWebRuntime.filter(p=>!manifest.webRuntimeFiles.includes(p)).map(p=>'web/'+p)]
   : ['INVALID_OR_MISSING_RUNTIME_MANIFEST'];
 const failures=tests.filter(t=>t.status!=='READY');
 const ownerBlockers=failures.filter(t=>t.owner_pr).map(t=>({name:t.name,owner_pr:t.owner_pr,status:t.status}));
 return {uc:'UC-019',code_ready:failures.length===0&&runtimeMissing.length===0,
   operational_go:false,migrations_executed:'UNVERIFIED',
   environment_tests:'NOT_EXECUTED_BY_PREFLIGHT',
   tests,missing_runtime:runtimeMissing,owner_blockers:ownerBlockers};
}
if(require.main===module){
 const i=process.argv.indexOf('--root');
 if(i>=0 && (i+1>=process.argv.length||process.argv[i+1].startsWith('--'))){
   process.stderr.write('USAGE: node preflight-uc019-functional-code.cjs [--root checkout]\n');process.exit(2);
 }
 const root=i<0?path.resolve(__dirname,'../..'):path.resolve(process.argv[i+1]);
 const report=inspect(root);
 process.stdout.write(JSON.stringify(report,null,2)+'\n');
 // 2: code blockers, 3: source integration may be complete but must NOT GO.
 process.exit(report.code_ready?3:2);
}
module.exports={inspect,checklist,requiredRuntime,requiredWebRuntime};
