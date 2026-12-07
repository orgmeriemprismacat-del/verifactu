'use strict';

/**
 * UC-116 checkout source check (read-only). The actual payment/settlement
 * remains owned by UC-014/020 and must be tested separately in MySQL/Redsys.
 */
const fs = require('node:fs');
const path = require('node:path');

const FILES = Object.freeze({
  owner: 'sif/src/Service/RedsysCoursePaymentIntentService.php',
  enrollment: 'sif/src/Service/DiscountEvidenceEnrollmentStager.php',
  projection: 'sif/src/Service/DiscountEvidenceCommercialProjectionService.php',
  ap: 'sif/src/Service/PrismaStudentCourseCheckoutService.php',
  guard: 'sif/src/Service/DiscountEvidenceCheckoutProvenanceGuard.php',
  reader: 'sif/src/Service/DiscountEvidenceCheckoutProvenanceReader.php',
  policy: 'sif/src/Service/DiscountEvidenceCheckoutProvenancePolicy.php',
});

function inspect(read) {
  if (typeof read !== 'function') throw new TypeError('read function required');
  const sources = Object.fromEntries(
    Object.entries(FILES).map(([role, name]) => [role, read(name)])
  );
  const findings = [];
  for (const [role, filename] of Object.entries(FILES)) {
    if (typeof sources[role] !== 'string' || !sources[role].trim()) {
      findings.push('MISSING_' + role.toUpperCase() + ':' + filename);
    }
  }
  const enroll = sources.enrollment;
  if (typeof enroll === 'string') {
    const sifTxn = enroll.indexOf('$sif->beginTransaction();');
    const earlyLock = enroll.indexOf('WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE');
    const webTxn = enroll.indexOf('$web->beginTransaction();');
    if (sifTxn < 0 || earlyLock < sifTxn || webTxn < earlyLock) {
      findings.push('UC116_ENROLLMENT_REVERSES_SIF_WEB_LOCK_ORDER');
    }
  }
  const projector = sources.projection;
  if (typeof projector === 'string'
      && (projector.indexOf('$sif->beginTransaction();') < 0
          || projector.indexOf('$web->beginTransaction();') <
             projector.indexOf('$sif->beginTransaction();'))) {
    findings.push('UC116_PROJECTOR_REVERSES_SIF_WEB_LOCK_ORDER');
  }
  const owner = sources.owner;
  if (typeof owner === 'string') {
    if (!owner.includes('assertDocumentaryDiscountPayable')) {
      findings.push('DOCUMENTARY_PAYMENT_GATE_MISSING');
    }
    const guardCalls = owner.match(/new DiscountEvidenceCheckoutProvenanceGuard\(\)\)->verify\s*\(/g) || [];
    if (guardCalls.length < 2 || owner.indexOf('lockAndAssertUnclaimed(') < 0
        || owner.lastIndexOf('DiscountEvidenceCheckoutProvenanceGuard') <
           owner.indexOf('lockAndAssertUnclaimed(')) {
      findings.push('COURSE_CHECKOUT_PROVENANCE_NOT_RECHECKED_UNDER_LOCK');
    }
  }
  const ap = sources.ap;
  if (typeof ap === 'string' && (!ap.includes('DiscountEvidenceCheckoutProvenanceGuard')
      || !/lockInscription\([^;]*;\s*(?:\/\/[^\n]*\n\s*)*\(new DiscountEvidenceCheckoutProvenanceGuard\(\)\)->verify\s*\(/.test(ap))) {
    findings.push('AP_CHECKOUT_PROVENANCE_NOT_RECHECKED_UNDER_LOCK');
  }
  const guard = sources.guard;
  if (typeof guard === 'string' &&
      (!guard.includes("SOURCE_TYPE='UC116_DOC'") || !guard.includes('FOR UPDATE')
       || !guard.includes('DiscountEvidenceCheckoutProvenanceReader')
       || !/->verify\s*\(/.test(guard))) {
    findings.push('CHECKOUT_SOURCE_GUARD_INCOMPLETE');
  }
  if (typeof guard === 'string' &&
      (!guard.includes('FROM inscripcions WHERE ID=? LIMIT 2 FOR SHARE')
       || !guard.includes('UC116 WEB enrollment changed before checkout.'))) {
    findings.push('WEB_ENROLLMENT_FRESH_SNAPSHOT_NOT_RECHECKED');
  }
  if (typeof guard === 'string' &&
      (!guard.includes('discount_documentary_projection')
       || !guard.includes('discount_documentary_acceptance')
       || !guard.includes('UC116 WEB documentary journal has no matching SIF origin.'))) {
    findings.push('ORPHANED_WEB_ACCEPTANCE_CAN_BYPASS_DOCUMENTARY_PROVENANCE');
  }
  const reader = sources.reader;
  if (typeof reader === 'string') {
    if (!reader.includes('DiscountEvidenceCheckoutProvenancePolicy::assertEligible')) {
      findings.push('CHECKOUT_PROVENANCE_POLICY_NOT_CALLED');
    }
    if (!reader.includes('discount_documentary_projection WHERE ID_INSC=? LIMIT 2 FOR SHARE')
        || !reader.includes('discount_documentary_acceptance WHERE ID_INSC=? LIMIT 2 FOR SHARE')) {
      findings.push('WEB_READONLY_SHARE_LOCKS_NOT_USED');
    }
  }
  return {ok: findings.length === 0, findings, inspected: Object.keys(FILES).length};
}

if (require.main === module) {
  if (process.argv.length !== 2) {
    process.stderr.write('Usage: node sif/scripts/inspect-uc116-checkout-wiring.cjs\n');
    process.exit(64);
  }
  try {
    const root = path.resolve(__dirname, '../..');
    const result = inspect(filename => {
      try { return fs.readFileSync(path.join(root, filename), 'utf8'); }
      catch (e) { if (e?.code === 'ENOENT') return null; throw e; }
    });
    process.stdout.write(JSON.stringify(result) + '\n');
    process.exit(result.ok ? 0 : 1);
  } catch (_error) {
    process.stderr.write('UC116 checkout wiring unavailable.\n');
    process.exit(2);
  }
}
module.exports = {FILES, inspect};
