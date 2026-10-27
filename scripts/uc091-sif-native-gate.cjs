#!/usr/bin/env node
'use strict';

// Default: complete SIF regression checkout and effective PAY manifest.
// --integration-core: explicitly selective, native new-regression checkout;
// it does NOT claim the whole WEB/SIF tree, MySQL or hosting was validated.
const fs=require('node:fs');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
const manifestExtension=require('../sif/config/uc091-runtime-manifest.cjs');
const coreSources=[
  'sif/src/Exception/SifException.php',
  'sif/src/Domain/DecimalAmount.php',
  'sif/src/Service/FiscalYearResolver.php',
  'sif/src/Service/LegacyGroupInvoicePayloadBuilder.php',
  'sif/src/Service/GroupIntentSnapshotValidator.php',
  'sif/src/Service/RedsysGroupPaymentIntentService.php',
  'sif/src/Repository/Uc091FrozenGroupQuoteReader.php',
  'sif/src/Service/Uc091FrozenGroupQuoteContract.php',
  'sif/src/Service/Uc091FrozenGroupSnapshotEnricher.php',
  'sif/src/Service/Uc091GroupCommercialPreflight.php',
  'sif/src/Service/Uc091GroupInvoicePayloadVerifier.php',
  'sif/src/Service/Uc091GroupLockedPreIntentBoundary.php',
];
const originalRunners=[
  'sif/tests/run-uc091-frozen-group-quote-pure.php',
  'sif/tests/run-uc091-frozen-group-quote-reader-pdo-pure.php',
  'sif/tests/run-uc091-snapshot-enricher-pure.php',
  'sif/tests/run-uc091-enricher-to-payload-pure.php',
  'sif/tests/run-uc091-web-sif-quote-interoperability-pure.php',
  'sif/tests/run-uc091-commercial-preflight-fake-pdo.php',
  'sif/tests/run-uc091-built-payload-guard-pure.php',
];
const newRunners=[
  'sif/tests/run-uc091-two-phase-integration-fake-pdo.php',
  'sif/tests/run-uc091-real-intent-transaction-fake-pdo.php',
  'sif/tests/run-uc091-real-builder-bank-boundary-pure.php',
];
const nodeRunners=[
  'sif/tests/uc091_runtime_manifest_pure.cjs',
  'sif/tests/uc091_real_package_builder_pure.cjs',
];
const argv=process.argv.slice(2);
if(argv.some(arg=>!['--integration-core','--self-test'].includes(arg))){
  process.stderr.write('Unknown UC091 native gate argument.\n');process.exitCode=1;
}else{
  const selective=argv.includes('--integration-core');
  const sources=[...new Set([...coreSources,...(selective?[]:
    manifestExtension.sifFiles.filter(file=>file.endsWith('.php')).map(file=>'sif/'+file))])];
  const runners=selective?newRunners:[...originalRunners,...newRunners];
  const lint=[...new Set([...sources,...runners,'sif/tests/support/Uc091TwoPhaseFixture.php'])];
  const js=['scripts/uc091-sif-native-gate.cjs','sif/config/uc091-runtime-manifest.cjs',
    'sif/scripts/build-pay-dev-overlay.cjs',...nodeRunners];
  const jobs=[
    ...lint.map(file=>({type:'PHP_LINT',file,bin:'php',args:['-l',file]})),
    ...js.map(file=>({type:'NODE_LINT',file,bin:process.execPath,args:['--check',file]})),
    ...runners.map(file=>({type:'PHP_NATIVE',file,bin:'php',args:[file]})),
    ...nodeRunners.map(file=>({type:'NODE_NATIVE',file,bin:process.execPath,args:[file]})),
  ];
  if(argv.includes('--self-test')){
    process.stdout.write(JSON.stringify({scope:'UC091_GATE_DESCRIPTOR_ONLY',jobs:jobs.length,
      selective,php:'NOT_EXECUTED',mysql:'NOT_EXECUTED'})+'\n');
  }else{
    let passed=0;let failed=0;let manifestError=null;
    if(!selective){
      try{
        const base=JSON.parse(fs.readFileSync(path.join(root,'sif/config/pay-domain-deployment.json'),'utf8'));
        const manifest=manifestExtension.extend(base);
        for(const file of manifestExtension.sifFiles){
          if(!manifest.sifFiles.includes(file)||!fs.existsSync(path.join(root,'sif',file))){
            throw new Error('Missing reviewed UC091 runtime: '+file);
          }
        }
      }catch(error){manifestError=error.message;failed++;}
    }
    if(manifestError){
      process.stderr.write('UC091 effective manifest FAIL: '+manifestError+'\n');
    }else{
      for(const job of jobs){
        if(!fs.existsSync(path.join(root,job.file))){
          process.stderr.write('MISSING '+job.type+' '+job.file+'\n');failed++;continue;
        }
        const result=spawnSync(job.bin,job.args,{cwd:root,stdio:'inherit',shell:false,
          windowsHide:true,timeout:120000,env:process.env});
        if(result.error||result.status!==0){
          process.stderr.write('FAIL '+job.type+' '+job.file+' '+(result.error?.message||'exit='+result.status)+'\n');failed++;
        }else{passed++;}
      }
    }
    process.stdout.write(JSON.stringify({scope:selective?'UC091_SELECTIVE_NATIVE_INTEGRATION':'UC091_FULL_OFFLINE_SIF_REGRESSION',
      jobs:jobs.length,passed,failed,manifest:selective?'NOT_CHECKED_SELECTIVE_MODE':manifestError||'PASS',
      mysql:'NOT_EXECUTED',http:'NOT_EXECUTED',redsys:'NOT_EXECUTED',hosting:'NOT_EXECUTED',deployment_go:false})+'\n');
    process.exitCode=failed?1:0;
  }
}
