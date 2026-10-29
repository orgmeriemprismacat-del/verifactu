#!/usr/bin/env node
'use strict';

// DEV/TEST offline gate ONLY. No SQL schema mutation, bank, SMTP, AEAT or E2E.
const fs=require('node:fs');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
const runtime=[
  'src/Repository/Uc091FrozenGroupQuoteReader.php',
  'src/Service/Uc091FrozenGroupQuoteContract.php',
  'src/Service/Uc091FrozenGroupSnapshotEnricher.php',
  'src/Service/Uc091GroupInvoicePayloadVerifier.php',
  'src/Service/Uc091GroupCommercialPreflight.php',
  'src/Service/Uc091GroupLockedPreIntentBoundary.php',
];
const phpTests=[
  'sif/tests/run-uc091-frozen-group-quote-pure.php',
  'sif/tests/run-uc091-frozen-group-quote-reader-pdo-pure.php',
  'sif/tests/run-uc091-snapshot-enricher-pure.php',
  'sif/tests/run-uc091-enricher-to-payload-pure.php',
  'sif/tests/run-uc091-web-sif-quote-interoperability-pure.php',
  'sif/tests/run-uc091-commercial-preflight-fake-pdo.php',
  'sif/tests/run-uc091-built-payload-guard-pure.php',
  'sif/tests/run-uc091-locked-pre-intent-boundary-pure.php',
];
const nodeTests=['sif/tests/uc091_group_intent_wiring_contract.cjs'];
const jobs=[
  ...[...runtime.map(x=>'sif/'+x),'sif/src/Service/RedsysGroupPaymentIntentService.php'].map(file=>({kind:'PHP_LINT',bin:'php',args:['-l',file],file})),
  ...phpTests.map(file=>({kind:'PHP_TEST',bin:'php',args:[file],file})),
  ...nodeTests.map(file=>({kind:'NODE_TEST',bin:process.execPath,args:[file],file})),
];
if (new Set([...runtime,...phpTests,...nodeTests]).size!==runtime.length+phpTests.length+nodeTests.length
    || runtime.length!==6 || phpTests.length!==8 || jobs.length!==16) {
  throw new Error('UC091/016 gate job definitions inconsistent');
}
if (process.argv.includes('--self-test')) {
  process.stdout.write(JSON.stringify({scope:'UC091_UC016_LOCKED_GATE_DESCRIPTORS',
    jobs:jobs.length,runtime:runtime.length,phpTests:phpTests.length,nodeTests:1,
    php:'NOT_EXECUTED',mysql:'NOT_EXECUTED'})+'\n');
  process.exit(0);
}

let failed=0,passed=0;
try {
  const manifest=JSON.parse(fs.readFileSync(path.join(root,'sif/config/pay-domain-deployment.json'),'utf8'));
  if (!Array.isArray(manifest.sifFiles) || new Set(manifest.sifFiles).size!==manifest.sifFiles.length) {
    throw new Error('PAY SIF file inventory missing or duplicate');
  }
  for (const file of runtime) {
    if (!manifest.sifFiles.includes(file) || !fs.existsSync(path.join(root,'sif',file))) {
      throw new Error('PAY SIF missing frozen quote runtime: '+file);
    }
  }
} catch(error) {
  process.stderr.write('FAIL UC091/016 manifest: '+error.message+'\n');
  failed++;
}
if (failed===0) {
  for (const job of jobs) {
    if(!fs.existsSync(path.join(root,job.file))){failed++;process.stderr.write('MISSING '+job.file+'\n');continue;}
    const out=spawnSync(job.bin,job.args,{cwd:root,stdio:'inherit',shell:false,
      windowsHide:true,timeout:120000,env:process.env});
    if(out.error || out.status!==0){
      failed++;process.stderr.write('FAIL '+job.kind+' '+job.file+'\n');
    } else {passed++;}
  }
}
process.stdout.write('UC091/016 locked pre-DS_ORDER gate: '+passed+'/'+jobs.length+
  ' offline jobs passed, failures='+failed+
  '. NOT MySQL/WEB-DEV/PAY-DEV/SMTP/Redsys/AEAT/deploy GO.\n');
process.exitCode=failed?1:0;
