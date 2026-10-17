'use strict';
/**
 * Static safety net for UC-117 GIFT replay; complements, never replaces, the
 * PHP protocol-double tests or MySQL/E2E. Run against the combined checkout.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(process.argv[2] || path.join(__dirname, '..', '..'));
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const repo = read('sif/src/Repository/CommercialEntitlementRepository.php');
const service = read('sif/src/Service/GiftRedemptionService.php');
const proof = read('sif/src/Domain/CommercialEntitlementReplayEvidence.php');
const tests = [
  ['GIFT repository imports the pure replay proof', repo.includes('use Prisma\\Sif\\Domain\\CommercialEntitlementReplayEvidence;')],
  ['same-holder CLAIM requires original immutable event before reuse', /if \(\$current === \$canonicalPartyKey\)[\s\S]*?findEquivalentEvent\([\s\S]*?CommercialEntitlementReplayEvidence::assertClaimed\([\s\S]*?'reused' => true/.test(repo)],
  ['CLAIM replay verifies code and holder hashes', proof.includes("$entitlement['CODE_HASH']") && proof.includes("$changes['holder_key_hash']") && proof.includes("hash('sha256', $holder)")],
  ['CLAIM replay verifies cause and persisted JSON', proof.includes("$event['CAUSATION_ID']") && proof.includes("$event['CHANGESET_JSON']") && proof.includes("'UC018_CLAIM_HOLDER'")],
  ['reservation validates the event before reusing it', /if \(\$status === 'RESERVED'\)[\s\S]*?CommercialEntitlementReplayEvidence::assertReserved\([\s\S]*?return \['status' => 'RESERVED', 'reused' => true\]/.test(repo)],
  ['release retry validates original event and reason', repo.includes("in_array($status, ['ACTIVE', 'EXPIRED'], true)") && repo.includes('CommercialEntitlementReplayEvidence::assertReleased(') && repo.includes("return ['status' => $status, 'reused' => true]")],
  ['consumption replay delegates to immutable event check', /if \(\$status === 'CONSUMED'\)[\s\S]*?\$this->assertConsumedReplay\([\s\S]*?'reused' => true/.test(repo)],
  ['repository method performs strict type-specific proof', /public function assertConsumedReplay\([\s\S]*?\$this->assertGift\(\$entitlement\)[\s\S]*?findEquivalentEvent\([\s\S]*?CommercialEntitlementReplayEvidence::assertConsumed\(/.test(repo)],
  ['redemption service checks proof before origin', service.indexOf('$this->entitlements->assertConsumedReplay(') >= 0 && service.indexOf('$this->entitlements->assertConsumedReplay(') < service.indexOf('$origin = $this->loadPaidGiftOrigin($db, $entitlement);', service.indexOf("if (strtoupper((string) $entitlement['STATUS']) === 'CONSUMED')"))],
  ['release proof validates reason and clears reserved-at', proof.includes("$event['REASON_CODE']") && proof.includes("$entitlement['RESERVED_AT']")],
  ['event proof requires causation key', proof.includes('hash_equals($causationId')],
  ['event proof requires successful event', proof.includes("($event['RESULT'] ?? '')") && proof.includes("'SUCCESS'")],
  ['event proof validates consumed timestamp and operation', proof.includes("$entitlement['CONSUMED_AT']") && proof.includes("$event['UUID_OPERATION']")],
  ['GIFT replay event proof runs in transaction and uses current-read lock',
    /private function findEquivalentEvent\([\s\S]*?GiftEntitlementTransitionGuard::requireTransaction\(\$db\)[\s\S]*?LIMIT 2 FOR UPDATE/.test(repo)],
  ['duplicate action+causation events cannot pass as single replay',
    repo.includes('ORDER BY RECORDED_AT DESC LIMIT 2')
      && repo.includes('$rows = $stmt->fetchAll(\\PDO::FETCH_ASSOC);')
      && repo.includes('if (count($rows) > 1)')
      && repo.includes('GIFT_LIFECYCLE_DUPLICATE_CAUSATION')],
  ['proof has no mutation SQL', !/\b(?:INSERT INTO|UPDATE commercial_entitlement|DELETE FROM|DROP TABLE)\b/i.test(proof)],
  ['redemption service still uses transaction rollback', service.includes('$db->rollBack()')],
];
let count = 0;
for (const [label, ok] of tests) {
  assert.equal(ok, true, label);
  console.log('PASS ' + label);
  count++;
}
console.log('UC117 gift replay wiring: ' + count + '/' + tests.length + ' PASS (static; no DB)');
