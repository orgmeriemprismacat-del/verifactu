'use strict';
const assert = require('node:assert/strict');
const {FILES, inspect} = require('../scripts/inspect-uc116-checkout-wiring.cjs');
const fake = {
  [FILES.owner]: 'function assertDocumentaryDiscountPayable() {}',
  [FILES.provenance]: 'DiscountEvidenceCheckoutProvenancePolicy::assertEligible(',
  [FILES.policy]: 'final class DiscountEvidenceCheckoutProvenancePolicy {}',
};
let count = 0;
function test(label, edit, code, ok) {
  const files = {...fake};
  edit(files);
  const found = inspect(p => files[p] ?? null);
  assert.equal(found.ok, ok, label);
  if (code) assert.ok(found.findings.includes(code), label);
  ++count;
}
test('owner not wired', () => {}, 'DOCUMENTARY_CHECKOUT_PROVENANCE_NOT_WIRED', false);
test('complete owner contract', f => {f[FILES.owner] += ' new DiscountEvidenceCheckoutProvenanceReader(); $reader->verify($sif,$web,$row);';}, null, true);
test('reader missing', f => {delete f[FILES.provenance];}, 'MISSING_PROVENANCE:' + FILES.provenance, false);
test('owner missing', f => {delete f[FILES.owner];}, 'MISSING_OWNER:' + FILES.owner, false);
test('policy missing', f => {delete f[FILES.policy];}, 'MISSING_POLICY:' + FILES.policy, false);
test('owner old guard removed', f => {f[FILES.owner] = 'new DiscountEvidenceCheckoutProvenanceReader(); $reader->verify();';}, 'DOCUMENTARY_PAYMENT_GATE_MISSING', false);
test('reader no policy', f => {f[FILES.provenance] = 'class EmptyReader {}';}, 'DOCUMENTARY_CHECKOUT_PROVENANCE_POLICY_NOT_CALLED', false);
test('direct class reference without verify', f => {f[FILES.owner] += ' new DiscountEvidenceCheckoutProvenanceReader();';}, 'DOCUMENTARY_CHECKOUT_PROVENANCE_NOT_WIRED', false);
assert.equal(count, 8);
console.log('UC116 checkout wiring inspector: ' + count + '/' + count + ' PASS (synthetic static assertions)');
