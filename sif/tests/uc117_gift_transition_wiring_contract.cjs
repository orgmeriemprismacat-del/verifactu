'use strict';
/**
 * UC-117/GIFT: static contract against the full real repository.
 * Complements native PHP with PDO doubles, never substitutes for MySQL.
 */
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(process.argv[2] || path.join(__dirname, '..', '..'));
const repo = fs.readFileSync(path.join(root, 'sif/src/Repository/CommercialEntitlementRepository.php'), 'utf8');
const method = (name, next) => {
  const start = repo.indexOf('public function ' + name + '(');
  const end = next ? repo.indexOf('public function ' + next + '(', start + 1) : -1;
  return start < 0 ? '' : repo.slice(start, end < 0 ? repo.length : end);
};
const claim = method('claimGiftHolder','reserve');
const reserve = method('reserve','consume');
const consume = method('consume','assertConsumedReplay');
const release = method('release','appendEvent');
const append = method('appendEvent','isExpired');
const txn = 'GiftEntitlementTransitionGuard::requireTransaction($db)';
const expiry = 'GiftEntitlementTransitionGuard::requireUnexpired($entitlement, $now)';
const beforeUpdate = (body, token) => body.indexOf(token) >= 0 && body.indexOf(token) < body.indexOf('UPDATE commercial_entitlement');
const databaseExpiry = '(EXPIRES_AT IS NULL OR EXPIRES_AT > UTC_TIMESTAMP())';
const tests = [
  ['guard imported', repo.includes('use Prisma\\Sif\\Domain\\GiftEntitlementTransitionGuard;')],
  ['CLAIM transaction before update', beforeUpdate(claim,txn)],
  ['CLAIM expiry before update', beforeUpdate(claim,expiry)],
  ['CLAIM replay not treated as mutation', claim.indexOf('if ($current === $canonicalPartyKey)') < claim.indexOf(txn)],
  ['RESERVE transaction before update', beforeUpdate(reserve,txn)],
  ['RESERVE expiry before update', beforeUpdate(reserve,expiry)],
  ['RESERVE replay separate from new mutation', reserve.indexOf('CommercialEntitlementReplayEvidence::assertReserved') < reserve.indexOf(txn)],
  ['CONSUME transaction before update', beforeUpdate(consume,txn)],
  ['CONSUME expiry before update', beforeUpdate(consume,expiry)],
  ['CONSUME replay separate from new mutation', consume.indexOf('$this->assertConsumedReplay(') < consume.indexOf(txn)],
  ['RELEASE transaction before update', beforeUpdate(release,txn)],
  ['RELEASE may move expired reservation into EXPIRED', !release.includes(expiry) && release.includes('$target = $this->isExpired(')],
  ['RELEASE replay independent of new mutation', release.indexOf('CommercialEntitlementReplayEvidence::assertReleased(') < release.indexOf(txn)],
  ['CLAIM repeats expiry predicate in MySQL UPDATE', claim.slice(claim.indexOf('UPDATE commercial_entitlement')).includes(databaseExpiry)],
  ['RESERVE repeats expiry predicate in MySQL UPDATE', reserve.slice(reserve.indexOf('UPDATE commercial_entitlement')).includes(databaseExpiry)],
  ['CONSUME repeats expiry predicate in MySQL UPDATE', consume.slice(consume.indexOf('UPDATE commercial_entitlement')).includes(databaseExpiry)],
  ['RELEASE may transition an expired reservation without expiry restriction', !release.includes(databaseExpiry)],
  ['append-only event requires transaction before INSERT', append.indexOf(txn) >= 0 && append.indexOf(txn) < append.indexOf('INSERT INTO commercial_entitlement_event')],
];
let failures = 0;
for (const [name, ok] of tests) {
  if (!ok) { failures++; console.error('FAIL ' + name); }
  else console.log('PASS ' + name);
}
console.log('UC117 GIFT transition wiring: ' + (tests.length-failures) + '/' + tests.length + ' PASS');
process.exitCode = failures ? 1 : 0;
