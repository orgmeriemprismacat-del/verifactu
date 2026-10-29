#!/usr/bin/env node
'use strict';
// Offline-only UC-019 integration gate. No DB connection, SMTP, HTTP, bank or AEAT.
// Every test runs in a fresh process with a minimal test-only environment.
// This establishes code regressions only, never live readiness.
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'../..');
const php=[
 'sif/tests/run-uc019-affiliate-frozen-snapshot-no-db.php',
 'sif/tests/run-uc019-denied-offer-checkout-proof-no-db.php',
 'sif/tests/run-uc019-denied-ap-decision-pure.php',
 'sif/tests/run-uc019-denied-ap-route-pure.php',
 'sif/tests/run-uc019-denied-ordinary-price-pure.php',
 'sif/tests/run-uc019-web-model-reader-pure.php',
 'sif/tests/run-uc019-affiliate-discount-pure.php',
 'sif/tests/run-uc019-affiliate-tariff-scope-pure.php',
 'sif/tests/run-uc019-affiliate-validation-post-gate-pure.php',
 'sif/tests/run-uc116-documentary-payment-gate-pure.php',
 'web/tests/uc019_affiliate_freeze_mysqli_simulated_test.php',
 'web/tests/uc019_denied_offer_consent_pure.php',
 'web/tests/uc019_denied_web_offer_guard_simulated.php',
 'sif/tests/run-uc019-secretaria-denial-offer-no-db.php',
 'sif/tests/run-uc019-secretaria-payment-access-no-db.php',
];
const node=[
 'sif/tests/uc019-integration-code-ownership.test.cjs',
 'sif/tests/uc019-functional-code-preflight.test.cjs',
 'sif/tests/uc019_uc116_main_regression_contract.test.cjs',
 'web/tests/uc019_affiliate_immutability_sql_contract_test.cjs',
];
const lint=[
 'web/ajax/enviarInscripcio.php',
 'web/ajax/mostrar_pagina_pagament_automatic.php',
 'web/PagamentCursAutomatic.php',
 'web/pagina_confirmar_facturacio_automatic.php',
 'web/inc/CourseBillingConfirmation.php',
 'web/inc/JasomNovicePaymentGate.php',
 'web/inc/Uc019DeniedWebOfferGuard.php',
 'web/inc/Uc019DeniedOfferConsentPolicy.php',
 'web/inc/Uc019AffiliateEnrollmentPriceFreeze.php',
 'sif/src/Service/RedsysCoursePaymentIntentService.php',
 'sif/src/Service/PrismaStudentCourseCheckoutService.php',
 'sif/src/Service/UsocDeniedOfferCheckoutProof.php',
 'sif/src/Service/UsocDeniedOrdinaryPricePolicy.php',
 'sif/src/Service/UsocDeniedPrismaStudentDecisionPolicy.php',
 'sif/src/Service/UsocPrismaStudentCheckoutStatePolicy.php',
 'sif/src/Repository/UsocAffiliateDiscountSnapshotReader.php',
];
const env={
 PATH:process.env.PATH||'/usr/bin:/bin',HOME:process.env.HOME||'/tmp',
 SIF_ENV:'test',WEB_DB_NAME:'web_test',
 SIF_REDSYS_COURSE_CUTOVER_ENABLED:'0',
 SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED:'0',
 SIF_UC019_SECRETARIA_DEV_ENABLED:'0',
 SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED:'0',
 WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED:'0',
};
const tasks=[
 ...lint.map(file=>({bin:'php',args:['-l',file],file,kind:'php-lint'})),
 ...php.map(file=>({bin:'php',args:[file],file,kind:'php-offline'})),
 ...node.map(file=>({bin:process.execPath,args:[file],file,kind:'node-offline'}))
];
let pass=0,fail=0;const errors=[];const results=[];
for(const task of tasks){
 const p=spawnSync(task.bin,task.args,{cwd:root,env,encoding:'utf8',timeout:90000,maxBuffer:4*1024*1024});
 const stdout=(p.stdout||'').trim(),stderr=(p.stderr||'').trim();
 const valid=p.status===0 && !p.error;
 results.push({task:task.file,kind:task.kind,status:valid?'PASS':'FAIL',
  summary:stdout.split('\n').slice(-1)[0]||'',exit:p.status});
 if(valid)pass++;else{
  fail++;errors.push({file:task.file,error:String(p.error||''),status:p.status,
   stdout:stdout.slice(-2600),stderr:stderr.slice(-2600)});
 }
}
console.log(JSON.stringify({uc:'UC-019',offline_tests:pass,failed:fail,
 operational_go:false,database_migrations_executed:false,
 integration_production_approved:false,results,errors},null,2));
process.exit(fail===0?0:1);
