'use strict';
const assert = require('node:assert/strict');
const {FILES, inspect} = require('../scripts/inspect-uc116-checkout-wiring.cjs');

const fake = {
  [FILES.enrollment]: '$sif->beginTransaction(); WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE; $web->beginTransaction();',
  [FILES.projection]: '$sif->beginTransaction(); $web->beginTransaction();',
  [FILES.owner]: [
    'assertDocumentaryDiscountPayable($row);',
    '(new DiscountEvidenceCheckoutProvenanceGuard())->verify($sif,$web,$row);',
    'lockAndAssertUnclaimed($sif,42);',
    '(new DiscountEvidenceCheckoutProvenanceGuard())->verify($sif,$web,$row);'
  ].join('\n'),
  [FILES.ap]: 'lockInscription($db,$id);\n(new DiscountEvidenceCheckoutProvenanceGuard())->verify($sif,$web,$row);',
  [FILES.guard]: "SOURCE_TYPE='UC116_DOC' LIMIT 2 FOR UPDATE; DiscountEvidenceCheckoutProvenanceReader; $reader->verify(); FROM inscripcions WHERE ID=? LIMIT 2 FOR SHARE; UC116 WEB enrollment changed before checkout. discount_documentary_projection; discount_documentary_acceptance; UC116 WEB documentary journal has no matching SIF origin.",
  [FILES.reader]: [
    'discount_documentary_projection WHERE ID_INSC=? LIMIT 2 FOR SHARE',
    'discount_documentary_acceptance WHERE ID_INSC=? LIMIT 2 FOR SHARE',
    'DiscountEvidenceCheckoutProvenancePolicy::assertEligible()'
  ].join('\n'),
  [FILES.policy]: 'final class DiscountEvidenceCheckoutProvenancePolicy {}',
};
let count = 0;
function test(name, change, expected, ok) {
  const files = {...fake};
  change(files);
  const result = inspect(path => files[path] ?? null);
  assert.equal(result.ok, ok, name + ' status');
  if (expected) assert.ok(result.findings.includes(expected), name + ' code');
  ++count;
}
test('complete source contract', () => {}, null, true);
for (const [role, filename] of Object.entries(FILES)) {
  test('missing ' + role, f => { delete f[filename]; },
    'MISSING_' + role.toUpperCase() + ':' + filename, false);
}
test('old guard absent', f => { f[FILES.owner] = f[FILES.owner].replace('assertDocumentaryDiscountPayable($row);', ''); },
  'DOCUMENTARY_PAYMENT_GATE_MISSING', false);
test('single preflight only', f => { f[FILES.owner] = f[FILES.owner].replace(
  'lockAndAssertUnclaimed($sif,42);\n(new DiscountEvidenceCheckoutProvenanceGuard())->verify($sif,$web,$row);', 'lockAndAssertUnclaimed($sif,42);'); },
  'COURSE_CHECKOUT_PROVENANCE_NOT_RECHECKED_UNDER_LOCK', false);
test('AP internal bypass', f => { f[FILES.ap] = 'lockInscription($db,$id);'; },
  'AP_CHECKOUT_PROVENANCE_NOT_RECHECKED_UNDER_LOCK', false);
test('unlocked case lookup', f => { f[FILES.guard] = f[FILES.guard].replace('FOR UPDATE', ''); },
  'CHECKOUT_SOURCE_GUARD_INCOMPLETE', false);
test('reader has write lock', f => { f[FILES.reader] = f[FILES.reader].replaceAll('FOR SHARE', 'FOR UPDATE'); },
  'WEB_READONLY_SHARE_LOCKS_NOT_USED', false);
test('reader skips policy', f => { f[FILES.reader] = f[FILES.reader].replace('DiscountEvidenceCheckoutProvenancePolicy::assertEligible()', ''); },
  'CHECKOUT_PROVENANCE_POLICY_NOT_CALLED', false);
test('stale WEB source not rechecked', f => { f[FILES.guard] = f[FILES.guard].replace('FROM inscripcions WHERE ID=? LIMIT 2 FOR SHARE', 'FROM inscripcions WHERE ID=?'); },
  'WEB_ENROLLMENT_FRESH_SNAPSHOT_NOT_RECHECKED', false);
test('missing orphaned acceptance check', f => {
  f[FILES.guard] = f[FILES.guard].replace('UC116 WEB documentary journal has no matching SIF origin.', '');
}, 'ORPHANED_WEB_ACCEPTANCE_CAN_BYPASS_DOCUMENTARY_PROVENANCE', false);
test('enrollment lock inversion', f => {
  f[FILES.enrollment] = '$web->beginTransaction(); $sif->beginTransaction(); WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE;';
}, 'UC116_ENROLLMENT_REVERSES_SIF_WEB_LOCK_ORDER', false);
test('projection lock inversion', f => {
  f[FILES.projection] = '$web->beginTransaction(); $sif->beginTransaction();';
}, 'UC116_PROJECTOR_REVERSES_SIF_WEB_LOCK_ORDER', false);
assert.equal(count, 18);
console.log('UC116 checkout lock wiring: ' + count + '/' + count + ' PASS (synthetic; no MySQL/Redsys)');
