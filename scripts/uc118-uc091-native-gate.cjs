#!/usr/bin/env node
'use strict';

/**
 * UC-118/UC-091: reproducible LOCAL gate for the draft WEB integration.
 * Uses only checked-out source files and PHP/Node CLIs; no MySQL, HTTP,
 * SMTP, Redsys, migrations or production access. Passing is NOT deployment GO.
 *
 * Usage from repository root: node scripts/uc118-uc091-native-gate.cjs
 */
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const root = path.resolve(__dirname, '..');
const phpSources = [
  'web/DescompteGrup.php',
  'web/ajax/afegirAlumne_desompteGrup.php',
  'web/ajax/enviaDades_DescompteGrup.php',
  'web/ajax/mostrar_resum_dades_descompte_grup.php',
  'web/inc/Uc118GroupCurrentPriceGuard.php',
  'web/inc/Uc118GroupTierScopeGuard.php',
  'web/inc/Uc118GroupPresentedQuoteGate.php',
  'web/inc/Uc118GroupSummaryHtml.php',
  'web/inc/Uc118Uc091GroupHandoff.php',
  'web/inc/Uc091GroupQuoteAcceptance.php',
  'web/inc/Uc091GroupQuotePresentationGate.php',
  'web/inc/Uc091GroupTierEnrollmentBridge.php',
  'web/inc/Uc091GroupTierQuoteReader.php',
  'web/inc/Uc091GroupTierQuoteJournal.php',
  'web/inc/Uc091GroupTierQuoteSeal.php',
  'web/inc/Uc091GroupTierQuotePolicy.php',
];
const phpPureRunners = [
  'web/tests/uc118_group_current_price_guard_test.php',
  'web/tests/uc118_group_current_price_reader_fake_db.php',
  'web/tests/uc118_group_tier_scope_guard_pure.php',
  'web/tests/uc118_group_presented_quote_gate_pure.php',
  'web/tests/uc118_group_summary_html_escaping_pure.php',
  'web/tests/uc118_group_minimum_no_db.php',
  'web/tests/uc118_uc091_handoff_pure.php',
  'web/tests/uc091_group_quote_acceptance_pure.php',
  'web/tests/uc091_group_quote_presentation_gate_pure.php',
  'web/tests/uc091_group_tier_quote_pure.php',
];
const phpNoExtensionRunners = [
  // Uses a fake mysqli class; must run PHP without actual mysqli loaded.
  'web/tests/uc091_group_tier_reader_fake_mysqli_no_db.php',
];
const nodePureRunners = [
  'web/tests/uc118_group_locked_price_wiring_test.cjs',
  'web/tests/uc118_group_html_rendering_wiring_test.cjs',
];
const jobs = [
  ...phpSources.map(file => ({type:'PHP_LINT',bin:'php',args:['-l',file],file})),
  ...phpPureRunners.map(file => ({type:'PHP_PURE',bin:'php',args:[file],file})),
  ...phpNoExtensionRunners.map(file => ({type:'PHP_FAKE_MYSQLI',bin:'php',args:['-n',file],file})),
  ...nodePureRunners.map(file => ({type:'NODE_SOURCE',bin:process.execPath,args:[file],file})),
];
let failed = 0;
for (const job of jobs) {
  if (!fs.existsSync(path.join(root, job.file))) {
    process.stderr.write('MISSING ' + job.type + ' ' + job.file + '\n');
    failed++;
    continue;
  }
  process.stdout.write('\n>>> ' + job.type + ' ' + job.file + '\n');
  const result = spawnSync(job.bin, job.args, {
    cwd:root, stdio:'inherit', shell:false, env:process.env,
    timeout:120000, windowsHide:true
  });
  if (result.error || result.status !== 0) {
    process.stderr.write('FAIL ' + job.type + ' ' + job.file +
      (result.error ? ' ' + result.error.message : ' exit=' + result.status) + '\n');
    failed++;
  }
}
process.stdout.write('\nUC118/UC091 draft pure gate: ' +
  (jobs.length - failed) + '/' + jobs.length + ' jobs passed. ' +
  'No MySQL, browser, SMTP, PAY/SIF, Redsys, AEAT or deploy validated.\n');
process.exitCode = failed ? 1 : 0;
