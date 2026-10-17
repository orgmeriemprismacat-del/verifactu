'use strict';

/**
 * UC-116 checkout provenance cutover inspector (read-only).
 * A VALID_DESC=1 legacy field does not, by itself, prove a reviewed document.
 * Do not treat this as a payments test or a replacement for PR #996.
 */
const fs = require('node:fs');
const path = require('node:path');

const FILES = Object.freeze({
  owner: 'sif/src/Service/RedsysCoursePaymentIntentService.php',
  provenance: 'sif/src/Service/DiscountEvidenceCheckoutProvenanceReader.php',
  policy: 'sif/src/Service/DiscountEvidenceCheckoutProvenancePolicy.php',
});

function inspect(read) {
  if (typeof read !== 'function') throw new TypeError('read function required');
  const owner = read(FILES.owner);
  const provenance = read(FILES.provenance);
  const policy = read(FILES.policy);
  const findings = [];
  for (const [role, filename] of Object.entries(FILES)) {
    if (typeof ({owner, provenance, policy})[role] !== 'string') {
      findings.push('MISSING_' + role.toUpperCase() + ':' + filename);
    }
  }
  if (typeof owner === 'string') {
    if (!owner.includes('assertDocumentaryDiscountPayable')) {
      findings.push('DOCUMENTARY_PAYMENT_GATE_MISSING');
    }
    if (!owner.includes('DiscountEvidenceCheckoutProvenanceReader')
        || !/->verify\s*\(/.test(owner)) {
      findings.push('DOCUMENTARY_CHECKOUT_PROVENANCE_NOT_WIRED');
    }
  }
  if (typeof provenance === 'string'
      && !provenance.includes('DiscountEvidenceCheckoutProvenancePolicy::assertEligible')) {
    findings.push('DOCUMENTARY_CHECKOUT_PROVENANCE_POLICY_NOT_CALLED');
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
