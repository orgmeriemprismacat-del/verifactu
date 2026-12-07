#!/usr/bin/env node
'use strict';

/**
 * UC-112: source-only gate, not part of blocking CI.
 * From a complete repository checkout:
 *   node sif/tests/run-uc112-pre-tpv-acceptance-source.cjs [--json]
 *
 * NO PHP, DB, bank, external network, migration, flags or deployment.
 * PASS means only that source constructs were found, NOT runtime success.
 * Missing code => NOT_EXECUTED (exit 2); missing guard => GAP (exit 1).
 *
 * The four CURS snapshot/staging checks are owned by open PR #1096.
 */
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const json = process.argv.includes('--json');
const cache = new Map();
function read(relative) {
  if (cache.has(relative)) return cache.get(relative);
  let data = null;
  try {
    data = fs.readFileSync(path.join(root, relative), 'utf8');
  } catch (e) {
    if (e.code !== 'ENOENT') throw e;
  }
  cache.set(relative, data);
  return data;
}
const has = (...parts) => (s) => parts.every((part) => s.includes(part));
const rules = [
  ['UC112-BANK-BEFORE-REUSE', 'sif/src/Service/RedsysPaymentIntentService.php',
    has('private function assertNoBankEvidenceForReuse(', '$this->assertNoBankEvidenceForReuse(')],
  ['UC112-STRICT-EXPIRY', 'sif/src/Service/RedsysPaymentIntentService.php',
    has('private function assertUnexpiredExistingIntent(', 'private function futureUtcExpiry(')],
  ['UC112-LOCKED-RETIREMENT', 'sif/src/Service/VerifiedIntentRetirementService.php',
    has('bank_final_closed', 'evidence_sha256', 'redsys_signed_callback_evidence')],
  ['UC112-SIGNED-STATUS', 'sif/src/Service/RedsysCoursePaymentStatusService.php',
    has('signedEvidenceRequiresReview', 'redsys_signed_callback_evidence')],
  ['UC112-LATE-AUTH-REVIEW', 'sif/src/Service/RedsysCallbackService.php',
    has('intentExpired', 'REVIEW')],
  ['UC112-LINK-CAS', 'sif/src/Repository/CommercialOperationRepository.php',
    has('expectedCurrentIntent', 'rowCount() !== 1')],
  // Two UC-116 source checks appeared on main after #1096's old base.
  // Do not promote #1096's old full branch tree over current main.
  ['UC116-DUAL-PROVENANCE', 'sif/src/Service/RedsysCoursePaymentIntentService.php',
    (s) => (s.match(/DiscountEvidenceCheckoutProvenanceGuard\(\)\)->verify\(/g) || []).length >= 2],
  // Observational only: never copy or reimplement owner #1096 here.
  ['UC112-COURSE-BALANCE-VALIDATOR', 'sif/src/Service/CourseIntentSnapshotValidator.php',
    has('private function assertFrozenCourseBalance(')],
  ['UC112-STAGER-BALANCE', 'sif/src/Service/CoursePaymentCommercialStager.php',
    has('private function assertFrozenReceiptWithinContract(')],
  ['UC112-STAGER-TRANSACTION', 'sif/src/Service/CoursePaymentCommercialStager.php',
    has('staging requires a transaction', 'intent linkage requires a transaction')],
  ['UC112-FISCAL-REPLAY', 'sif/src/Service/CoursePaymentCommercialStager.php',
    has('TAX_SNAPSHOT_JSON', 'EXEMPTION_OR_NON_SUBJECT_REASON',
      'participant conflicts with the authoritative snapshot')]
];
const checks = rules.map(([id, file, predicate]) => {
  const source = read(file);
  return {id, file, status: source === null ? 'NOT_EXECUTED' : (predicate(source) ? 'PASS' : 'GAP')};
});
const counts = checks.reduce((a, c) => { a[c.status]++; return a; },
  {PASS: 0, GAP: 0, NOT_EXECUTED: 0});
const result = {
  kind: 'static-source-only', checks, counts,
  php: 'NOT_EXECUTED', mysql: 'NOT_EXECUTED', bank: 'NOT_EXECUTED',
  e2e: 'NOT_EXECUTED', capacity: 'UC-115 PAUSADA'
};
if (json) {
  console.log(JSON.stringify(result, null, 2));
} else {
  checks.forEach((c) => console.log('[' + c.status + '] ' + c.id + ': ' + c.file));
  console.log('UC-112 source: ' + counts.PASS + ' PASS / ' + counts.GAP
    + ' GAP / ' + counts.NOT_EXECUTED + ' NOT_EXECUTED');
  console.log('No PHP, MySQL, Redsys, bank, AEAT, SMTP, E2E or hosting executed.');
}
process.exitCode = counts.NOT_EXECUTED ? 2 : counts.GAP ? 1 : 0;
