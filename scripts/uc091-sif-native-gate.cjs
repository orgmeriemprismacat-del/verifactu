#!/usr/bin/env node
'use strict';

// UC-091 offline PHP gate. Source/runtime verification only: NEVER a fiscal,
// bank, MySQL, HTTP, mail, migration, environment or deployment approval.
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '..');

const runtime = [
  'src/Repository/Uc091FrozenGroupQuoteReader.php',
  'src/Service/Uc091FrozenGroupQuoteContract.php',
  'src/Service/Uc091FrozenGroupSnapshotEnricher.php',
  'src/Service/Uc091GroupInvoicePayloadVerifier.php',
  'src/Service/Uc091GroupCommercialPreflight.php',
  'src/Service/Uc091GroupLockedPreIntentBoundary.php',
];
const runners = [
  'sif/tests/run-uc091-frozen-group-quote-pure.php',
  'sif/tests/run-uc091-frozen-group-quote-reader-pdo-pure.php',
  'sif/tests/run-uc091-snapshot-enricher-pure.php',
  'sif/tests/run-uc091-enricher-to-payload-pure.php',
  'sif/tests/run-uc091-web-sif-quote-interoperability-pure.php',
  'sif/tests/run-uc091-commercial-preflight-fake-pdo.php',
  'sif/tests/run-uc091-built-payload-guard-pure.php',
  'sif/tests/run-uc091-locked-pre-intent-boundary-pure.php',
];
const files = [...runtime.map(p => 'sif/' + p), ...runners];
const intentWriter = 'sif/src/Service/RedsysGroupPaymentIntentService.php';
const wiringTest = 'sif/tests/uc091_group_intent_wiring_contract.cjs';
const jobs = [
  ...files.map(file => ({kind:'PHP_LINT', file, args:['-l', file]})),
  ...runners.map(file => ({kind:'PHP_PURE', file, args:[file]})),
  {kind:'PHP_LINT', file:intentWriter, args:['-l',intentWriter]},
  {kind:'NODE_SOURCE', bin:process.execPath, file:wiringTest, args:[wiringTest]},
];

function descriptorsValid() {
  return files.length === new Set(files).size
    && runtime.length === 6 && runners.length === 8
    && jobs.length === 24 && jobs.every(j => j.file.startsWith('sif/'))
    && new Set(jobs.map(j => j.kind + ':' + j.file)).size === jobs.length;
}
if (!descriptorsValid()) {
  process.stderr.write('UC091 SIF offline gate: duplicate/malformed job descriptor.\n');
  process.exitCode = 1;
} else if (process.argv.includes('--self-test')) {
  process.stdout.write(JSON.stringify({scope:'UC091_SIF_NATIVE_GATE_DESCRIPTOR',
    jobs:jobs.length,runtime:runtime.length,runners:runners.length,
    pass:true,php:'NOT_EXECUTED',mysql:'NOT_EXECUTED'}) + '\n');
} else {
  let failed = 0;
  let passed = 0;
  try {
    const manifest = JSON.parse(fs.readFileSync(
      path.join(root,'sif/config/pay-domain-deployment.json'),'utf8'));
    if (!Array.isArray(manifest.sifFiles)
        || new Set(manifest.sifFiles).size !== manifest.sifFiles.length) {
      throw new Error('missing/duplicate sifFiles inventory');
    }
    for (const file of runtime) {
      if (!manifest.sifFiles.includes(file)
          || !fs.existsSync(path.join(root,'sif',file))) {
        throw new Error('missing runtime dependency: sif/' + file);
      }
    }
  } catch (error) {
    process.stderr.write('UC091 SIF manifest FAIL: ' + error.message + '\n');
    failed++;
  }
  if (failed === 0) {
    for (const job of jobs) {
      if (!fs.existsSync(path.join(root,job.file))) {
        process.stderr.write('MISSING ' + job.kind + ': ' + job.file + '\n');
        failed++;
        continue;
      }
      const result = spawnSync(job.bin || 'php',job.args,{cwd:root,stdio:'inherit',
        shell:false,windowsHide:true,timeout:120000,env:process.env});
      if (result.error || result.status !== 0) {
        process.stderr.write('FAIL ' + job.kind + ' ' + job.file +
          (result.error ? ': ' + result.error.message : ': exit=' + result.status) + '\n');
        failed++;
      } else {
        passed++;
      }
    }
  }
  process.stdout.write('UC091 SIF local gate: ' + passed + '/' + jobs.length +
    ' offline jobs passed; failures=' + failed +
    '. NOT MySQL/WEB-PAY-SIF/Redsys/SMTP/AEAT/deployment GO.\n');
  process.exitCode = failed ? 1 : 0;
}
