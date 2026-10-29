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
  'web/inc/Uc118GroupStorageEngineGuard.php',
  'web/inc/Uc118GroupEditionDetailsReader.php',
  'web/inc/Uc118GroupConfirmationKeyReader.php',
  'web/inc/Uc118GroupSmtpCredentialsReader.php',
  'web/inc/Uc118GroupLegacyConfirmationEncoder.php',
  'web/inc/Uc087StudentDocument.php',
  'web/inc/Uc087GroupStudentDocument.php',
  'web/inc/Uc087LegacyStudentAccount.php',
  'web/inc/Uc087EnrollmentSchemaGuard.php',
  'web/inc/Uc107EnrollmentMutex.php',
  'web/inc/Uc107EnrollmentReceipt.php',
  'web/inc/Uc107MysqliEnrollmentMutexStore.php',
  'web/inc/GroupEnrollmentConfirmation.php',
  'web/pagina_confirmacio_inscripcio_grup.php',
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
  'web/tests/uc087_group_student_document_no_db.php',
  'web/tests/uc087_legacy_student_account_no_db.php',
  'web/tests/uc087_student_schema_guard_no_db.php',
  'web/tests/uc118_group_current_price_guard_test.php',
  'web/tests/uc118_group_current_price_reader_fake_db.php',
  'web/tests/uc118_group_tier_scope_guard_pure.php',
  'web/tests/uc118_group_presented_quote_gate_pure.php',
  'web/tests/uc118_group_summary_html_escaping_pure.php',
  'web/tests/uc118_group_minimum_no_db.php',
  'web/tests/uc118_group_readonly_recovery_pure.php',
  'web/tests/uc118_group_smtp_guard_pure.php',
  'web/tests/uc118_group_legacy_confirmation_encoder_pure.php',
  'web/tests/uc118_uc091_handoff_pure.php',
  'web/tests/uc091_group_quote_acceptance_pure.php',
  'web/tests/uc091_group_quote_presentation_gate_pure.php',
  'web/tests/uc091_group_tier_quote_pure.php',
];
const phpNoExtensionRunners = [
  'web/tests/uc118_group_academic_consent_fake_mysqli_no_db.php',
  'web/tests/uc118_uc091_accepted_stage_fake_mysqli_no_db.php',
  // Uses a fake mysqli class; must run PHP without actual mysqli loaded.
  'web/tests/uc091_group_tier_reader_fake_mysqli_no_db.php',
  'web/tests/uc091_group_journal_strict_fetch_fake_mysqli_no_db.php',
  'web/tests/uc118_group_storage_engine_fake_mysqli_no_db.php',
  'web/tests/uc118_group_edition_details_fake_mysqli_no_db.php',
  'web/tests/uc118_group_confirmation_key_fake_mysqli_no_db.php',
  'web/tests/uc118_group_smtp_credentials_fake_mysqli_no_db.php',
  'web/tests/uc091_group_quote_journal_fake_mysqli_no_db.php',
  'web/tests/uc091_group_quote_journal_native_no_db.php',
  'web/tests/uc087_group_confirmation_read_no_db.php',
];
const nodePureRunners = [
  'scripts/uc091-uc016-locked-native-gate.cjs',
  'web/tests/uc118_group_accepted_consent_contract.cjs',
  'web/tests/group_enrollment_channel_contract_test.cjs',
  'web/tests/uc118_uc087_integrated_contract_test.cjs',
  'web/tests/uc087_group_document_browser_pure.cjs',
  'web/tests/uc087_group_staging_browser_pure.cjs',
  'web/tests/uc087_group_confirmation_browser_pure.cjs',
  'web/tests/uc091_group_journal_strict_fetch_contract.cjs',
  'web/tests/uc118_group_postcommit_smtp_contract.cjs',
  'web/tests/uc118_group_submission_singleflight_contract.cjs',
  'web/tests/uc118_group_locked_price_wiring_test.cjs',
  'web/tests/uc118_group_html_rendering_wiring_test.cjs',
  'web/tests/uc016_uc118_academic_quote_roundtrip_contract.cjs',
];
const jobs = [
  ...phpSources.map(file => ({type:'PHP_LINT',bin:'php',args:['-l',file],file})),
  ...phpPureRunners.map(file => ({type:'PHP_PURE',bin:'php',args:[file],file})),
  ...phpNoExtensionRunners.map(file => ({type:'PHP_FAKE_MYSQLI',bin:'php',args:['-n',file],file})),
  ...nodePureRunners.map(file => ({type:'NODE_SOURCE',bin:process.execPath,args:[file],file})),
  // UC091 belongs to the same eventual offline contract suite as UC118.
  // This child gate is never interpreted as MySQL/HTTP/SMTP/Redsys approval.
  {type:'SIF_OFFLINE',bin:process.execPath,args:['scripts/uc091-sif-native-gate.cjs'],file:'scripts/uc091-sif-native-gate.cjs'},
];
let failed = 0;
let passed = 0;
let manifestFailed = false;
// Verify the DEV transfer inventory BEFORE running tests. A green unit test
// does not help if the release omits the controller or a required helper.
const requiredManifest = {
  webFiles: [
    'DescompteGrup.php',
    'pagina_descompte_grup.php',
    'pagina_confirmacio_inscripcio_grup.php',
    'ajax/mostrar_confirmacio_inscripcio_grup.php',
    'js1619773569/mostrarConfirmacioInscripcioGrup.js',
    'ajax/afegirAlumne_desompteGrup.php',
    'ajax/enviaDades_DescompteGrup.php',
    'ajax/mostrar_resum_dades_descompte_grup.php',
    'ajax/mostra_dades_curs_i_grup.php',
    'js1619773569/mostrarDescompteGrup.min.js',
  ],
  webRuntimeFiles: [
    'inc/Uc118GroupCurrentPriceGuard.php',
    'inc/Uc118GroupStorageEngineGuard.php',
    'inc/Uc118GroupEditionDetailsReader.php',
    'inc/Uc118GroupConfirmationKeyReader.php',
    'inc/Uc118GroupSmtpCredentialsReader.php',
    'inc/Uc118GroupLegacyConfirmationEncoder.php',
    'inc/GroupEnrollmentConfirmation.php',
    'inc/Uc087StudentDocument.php',
    'inc/Uc087GroupStudentDocument.php',
    'inc/Uc087LegacyStudentAccount.php',
    'inc/Uc087EnrollmentSchemaGuard.php',
    'inc/Uc118GroupPresentedQuoteGate.php',
    'inc/Uc118GroupSummaryHtml.php',
    'inc/Uc118GroupTierScopeGuard.php',
    'inc/Uc118Uc091GroupHandoff.php',
    'inc/Uc091GroupQuoteAcceptance.php',
    'inc/Uc091GroupQuotePresentationGate.php',
    'inc/Uc091GroupTierQuoteReader.php',
    'inc/Uc091GroupTierQuotePolicy.php',
    'inc/Uc091GroupTierEnrollmentBridge.php',
    'inc/Uc091GroupTierQuoteSeal.php',
    'inc/Uc091GroupTierQuoteJournal.php',
  ],
};
const inventory = path.join(root, 'sif/config/pay-domain-deployment.json');
try {
  const manifest = JSON.parse(fs.readFileSync(inventory, 'utf8'));
  const all = [...(manifest.webFiles || []), ...(manifest.webRuntimeFiles || [])];
  const requiredSif = ["src/Repository/Uc091FrozenGroupQuoteReader.php","src/Service/Uc091FrozenGroupQuoteContract.php","src/Service/Uc091FrozenGroupSnapshotEnricher.php","src/Service/Uc091GroupCommercialPreflight.php","src/Service/Uc091GroupInvoicePayloadVerifier.php","src/Service/Uc091GroupLockedPreIntentBoundary.php"];
  for (const item of requiredSif) {
    if (!Array.isArray(manifest.sifFiles) || !manifest.sifFiles.includes(item)
        || !fs.existsSync(path.join(root, 'sif', item))) {
      throw new Error('Missing SIF trusted quote dependency: ' + item);
    }
  }
  if (new Set(all).size !== all.length) {
    throw new Error('Duplicate WEB paths in deployment manifest');
  }
  for (const [section, entries] of Object.entries(requiredManifest)) {
    if (!Array.isArray(manifest[section])) {
      throw new Error('Missing manifest section: ' + section);
    }
    for (const item of entries) {
      if (!manifest[section].includes(item) ||
          !fs.existsSync(path.join(root, 'web', item))) {
        throw new Error('Missing WEB runtime dependency: ' + section + '/' + item);
      }
    }
  }
  process.stdout.write('UC118/091 WEB manifest: complete candidate file inventory; no deploy validated.\n');
} catch (error) {
  process.stderr.write('FAIL UC118/091 WEB manifest: ' + error.message + '\n');
  manifestFailed = true;
}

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
  } else {
    passed++;
  }
}
process.stdout.write('\nUC118/UC091 draft pure gate: ' +
  passed + '/' + jobs.length + ' jobs passed; ' + failed + ' jobs failed; manifest ' +
  (manifestFailed ? 'FAILED' : 'PASS') + '. ' +
  'No MySQL, browser, SMTP, PAY/SIF, Redsys, AEAT or deploy validated.\n');
process.exitCode = (failed || manifestFailed) ? 1 : 0;
