'use strict';

/**
 * UC-117: fail closed on CI file-path drift and accidental execution of
 * destructive MySQL test gates. This script uses only the local checkout.
 * No database, network, actions API or filesystem mutation.
 */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..', '..');
const workflow = fs.readFileSync(path.join(root,
  '.github/workflows/uc117-entitlement-ledger-offline.yml'), 'utf8');
const lines = workflow.split(/\r?\n/);
const required = [
  'sif/src/Service/GiftEnrollmentStager.php',
  'sif/src/Service/GiftRedemptionService.php',
  'sif/src/Service/GiftEntitlementIssuerService.php',
  'sif/src/Repository/CommercialEntitlementRepository.php',
  'sif/tests/Support/CanonicalGiftEventFixture.php',
  'sif/tests/run-uc117-canonical-gift-fixture-no-db.php',
  'sif/tests/run-uc117-gift-issuer-replay-no-db.php',
  'sif/tests/run-uc117-gift-issue-replay-no-db.php',
  'sif/tests/run-uc117-gift-issue-preview-no-db.php',
  'sif/tests/run-uc117-gift-mysql-gate-no-db.php',
  'sif/tests/run-uc117-gift-issue-pure-no-db.php',
];
let passed = 0;
const test = (ok, label) => {
  assert.equal(ok, true, label);
  console.log('PASS ' + label);
  passed++;
};
const triggers = new Set();
const lint = new Set();
const run = new Set();
for (const line of lines) {
  const pathMatch = /^\s+- "([^"]+)"\s*$/.exec(line);
  if (pathMatch) triggers.add(pathMatch[1]);
  const lintMatch = /^\s+php -l ([a-zA-Z0-9_./-]+\.php)\s*$/.exec(line);
  if (lintMatch) lint.add(lintMatch[1]);
  const runMatch = /^\s+php (sif\/tests\/[a-zA-Z0-9_./-]+\.php)\s*$/.exec(line);
  if (runMatch) run.add(runMatch[1]);
}
test(!lines.some(line => /^\s+- "(sif\/|\.github\/).*[^"]$/.test(line)),
  'every quoted CI file trigger closes correctly');
test(!lines.some(line => /^\s+php -l [^\n]*"/.test(line)),
  'no stray quote can break PHP lint command');
test(required.every(file => triggers.has(file)), 'all critical GIFT sources/tests trigger CI');
test(required.every(file => lint.has(file)), 'all critical GIFT PHP sources/tests are linted');
test(required.filter(file => file.startsWith('sif/tests/run-') &&
  file !== 'sif/tests/run-uc117-gift-mysql-gate-no-db.php').every(file => run.has(file)),
  'pure and synthetic GIFT tests have executable CI commands');
test(run.has('sif/tests/run-uc117-gift-mysql-gate-no-db.php'),
  'safe offline MySQL-denial test is executable');
test(!run.has('sif/tests/run-uc117-gift-integration-mysql.php'),
  'destructive MySQL integration is never run by offline CI');
test(lines.every(line => !/^\s+php -n sif\/tests\//.test(line)),
  'PDO-double tests never run with PHP extensions disabled');
test(lines.some(line => line.includes('compose-uc117-pay-manifest.cjs --mode=check')),
  'PAY manifest baseline preservation gate is mandatory');
test(lines.some(line => line.includes('fetch-depth: 0')),
  'baseline manifest can be checked against full Git history');
test(required.every(file => fs.statSync(path.join(root, file),
  {throwIfNoEntry:false})?.isFile()), 'every required source exists in the checkout');
console.log('UC117 offline workflow contract: ' + passed + ' PASS, no DB/HTTP.');
