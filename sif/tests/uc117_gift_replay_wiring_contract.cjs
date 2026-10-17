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
const issuer = read('sif/src/Service/GiftEntitlementIssuerService.php');
const proof = read('sif/src/Domain/CommercialEntitlementReplayEvidence.php');
const tests = [
  ['GIFT preview proves original ISSUE after holder eligibility without locks',
    (() => {
      const preview = service.slice(service.indexOf('public function preview('),
        service.indexOf('public function redeem('));
      return preview.includes('findByCodeHash($db, $hash, false)')
        && preview.indexOf('$this->assertEligible(')
          < preview.indexOf('$this->entitlements->assertIssuedGiftEventReadOnly(')
        && preview.indexOf('$this->entitlements->assertIssuedGiftEventReadOnly(')
          < preview.indexOf('$origin = $this->loadPaidGiftOrigin(')
        && !preview.includes('$db->beginTransaction()');
    })()],
  ['GIFT redemption proves original ISSUE before either consumed replay or funds',
    service.includes('$this->entitlements->assertIssuedGiftEvent(')
      && service.indexOf('$this->entitlements->assertIssuedGiftEvent(')
        < service.indexOf('if (strtoupper((string) $entitlement[\'STATUS\']) === \'CONSUMED\')')
      && service.indexOf('$this->entitlements->assertIssuedGiftEvent(')
        < service.indexOf('$origin = $this->loadPaidGiftOrigin($db, $entitlement);')],
  ['GIFT ISSUE replay requires exactly one locked original event',
    /public function assertIssuedGiftEvent\([\s\S]*?GiftEntitlementTransitionGuard::requireTransaction\(\$db\)[\s\S]*?ACTION = 'ISSUE'[\s\S]*?LIMIT 2 FOR UPDATE[\s\S]*?count\(\$rows\) !== 1[\s\S]*?CommercialEntitlementReplayEvidence::assertIssued\(/.test(repo)],
  ['GIFT ISSUE proof validates immutable origin, hash and historical cause',
    /public static function assertIssued\([\s\S]*?CODE_HASH[\s\S]*?ORIGIN_UUID_OPERATION[\s\S]*?IDEMPOTENCY_KEY[\s\S]*?ACTION[\s\S]*?CAUSATION_ID[\s\S]*?OCCURRED_AT[\s\S]*?holder_state[\s\S]*?code_hash/.test(proof)],
  ['issuer validates reused entitlement before acknowledging success',
    /\$this->assertExistingEntitlement\([\s\S]*?\$this->entitlements->assertIssuedGiftEvent\([\s\S]*?\$db->commit\(\)/.test(issuer)],
  ['issuer still persists new ISSUE and its event atomically',
    issuer.includes('$db->beginTransaction()')
      && issuer.includes("INSERT INTO commercial_entitlement")
      && issuer.includes("'action' => 'ISSUE'")
      && issuer.indexOf("INSERT INTO commercial_entitlement")
         < issuer.indexOf("'action' => 'ISSUE'")],
  ['GIFT repository imports the pure replay proof', repo.includes('use Prisma\\Sif\\Domain\\CommercialEntitlementReplayEvidence;')],
  ['same-holder CLAIM verifies original event without binding a later request key',
    /if \(\$current === \$canonicalPartyKey\)[\s\S]*?\$this->assertClaimedHolder\([\s\S]*?'reused' => true/.test(repo)
    && /public function assertClaimedHolder\([\s\S]*?ACTION = 'CLAIM'[\s\S]*?LIMIT 2 FOR UPDATE[\s\S]*?\$originalCause[\s\S]*?CommercialEntitlementReplayEvidence::assertClaimed\(/.test(repo)],
  ['claim reuse allows future enrollment request key but demands unique original proof',
    /public function assertClaimedHolder\([\s\S]*?count\(\$rows\) !== 1[\s\S]*?GIFT_CLAIM_EVIDENCE_NOT_UNIQUE/.test(repo)
      && /assertClaimed\(\s*\$entitlement,\s*\$event,\s*\$codeHash,\s*\$canonicalPartyKey,\s*\$originalCause/.test(repo)],
  ['CLAIM replay verifies code and holder hashes', proof.includes("$entitlement['CODE_HASH']") && proof.includes("$changes['holder_key_hash']") && proof.includes("hash('sha256', $holder)")],
  ['CLAIM replay verifies cause and persisted JSON', proof.includes("$event['CAUSATION_ID']") && proof.includes("$event['CHANGESET_JSON']") && proof.includes("'UC018_CLAIM_HOLDER'")],
  ['reservation validates the event before reusing it', /if \(\$status === 'RESERVED'\)[\s\S]*?CommercialEntitlementReplayEvidence::assertReserved\([\s\S]*?return \['status' => 'RESERVED', 'reused' => true\]/.test(repo)],
  ['RELEASE audit reason is bounded and nonblank before replay/mutation',
    /public function release\([\s\S]*?\$reasonCode = strtoupper\(trim\(\$reasonCode\)\)[\s\S]*?\$reasonCode === '' \|\| strlen\(\$reasonCode\) > 80[\s\S]*?SifException::validation/.test(repo)],
  ['release retry validates original event and reason', repo.includes("in_array($status, ['ACTIVE', 'EXPIRED'], true)") && repo.includes('CommercialEntitlementReplayEvidence::assertReleased(') && repo.includes("return ['status' => $status, 'reused' => true]")],
  ['consumption replay delegates to immutable event check', /if \(\$status === 'CONSUMED'\)[\s\S]*?\$this->assertConsumedReplay\([\s\S]*?'reused' => true/.test(repo)],
  ['repository method performs strict type-specific proof', /public function assertConsumedReplay\([\s\S]*?\$this->assertGift\(\$entitlement\)[\s\S]*?findEquivalentEvent\([\s\S]*?CommercialEntitlementReplayEvidence::assertConsumed\(/.test(repo)],
  ['redemption service checks proof before origin', service.indexOf('$this->entitlements->assertCommittedConsumption(') >= 0 && service.indexOf('$this->entitlements->assertCommittedConsumption(') < service.indexOf('$origin = $this->loadPaidGiftOrigin($db, $entitlement);', service.indexOf("if (strtoupper((string) $entitlement['STATUS']) === 'CONSUMED')"))],
  ['same-destination retry proves original committed cause, independent of new request key',
    /public function assertCommittedConsumption\([\s\S]*?GIFT_CONSUMED_DESTINATION_MISMATCH[\s\S]*?ACTION = 'CONSUME'[\s\S]*?LIMIT 2 FOR UPDATE[\s\S]*?CAUSATION_ID[\s\S]*?assertConsumed\([\s\S]*?findEquivalentEvent\([\s\S]*?'RESERVE'[\s\S]*?assertReserved\(/.test(repo)],
  ['same-destination replay does not rewrite the original causation',
    /public function assertCommittedConsumption\([\s\S]*?\$originalCause = trim\([\s\S]*?assertConsumed\([\s\S]*?\$originalCause/.test(repo)
      && !/public function assertCommittedConsumption\([\s\S]*?UPDATE commercial_entitlement/.test(repo.slice(repo.indexOf('public function assertCommittedConsumption('), repo.indexOf('public function release(', repo.indexOf('public function assertCommittedConsumption('))))],
  ['redemption service accepts same destination with caller key absent from proof',
    /assertCommittedConsumption\(\s*\$db,\s*\$entitlement,\s*\$destinationUuid\s*\)/.test(service)],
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
