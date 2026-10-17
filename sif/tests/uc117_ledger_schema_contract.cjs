'use strict';

/**
 * UC-117 / GIFT: read-only schema↔consumer contract.
 * Static regression checks only. Never opens a database or executes DDL.
 * Native PHP and two-connection MySQL tests are separate gates.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(process.argv[2] || path.join(__dirname, '..', '..'));
const read = name => fs.readFileSync(path.join(root, name), 'utf8');
const sql = read('sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql');
const repo = read('sif/src/Repository/CommercialEntitlementRepository.php');
const issuer = read('sif/src/Service/GiftEntitlementIssuerService.php');
const stager = read('sif/src/Service/GiftEnrollmentStager.php');
const redeem = read('sif/src/Service/GiftRedemptionService.php');
const proof = read('sif/src/Domain/CommercialEntitlementReplayEvidence.php');

const table = name => {
  const match = new RegExp('CREATE TABLE IF NOT EXISTS ' + name +
    '\\s*\\(([\\s\\S]*?)\\)\\s*ENGINE=InnoDB').exec(sql);
  return match ? match[1] : '';
};
const entitlement = table('commercial_entitlement');
const events = table('commercial_entitlement_event');
const hasColumns = (body, columns) => columns.every(column =>
  new RegExp('^\\s*' + column + '\\s+', 'm').test(body)
);
const tests = [
  ['entitlement table exists', entitlement.length > 400],
  ['event table exists', events.length > 400],
  ['event schema covers persisted proof fields', hasColumns(events, [
    'UUID_EVENT', 'UUID_ENTITLEMENT', 'ACTION', 'RESULT', 'FROM_STATUS',
    'TO_STATUS', 'UUID_OPERATION', 'ACTOR_TYPE', 'ACTOR_ID',
    'CORRELATION_ID', 'CAUSATION_ID', 'REASON_CODE', 'CHANGESET_JSON',
    'OCCURRED_AT', 'RECORDED_AT'
  ])],
  ['entitlement schema covers gift transitions', hasColumns(entitlement, [
    'CODE_HASH', 'STATUS', 'IDEMPOTENCY_KEY', 'EXPIRES_AT', 'RESERVED_AT',
    'CONSUMED_AT', 'ORIGIN_UUID_OPERATION', 'CONSUMED_UUID_OPERATION', 'ISSUED_AT'
  ])],
  ['code hash unique', /\bCODE_HASH\s+CHAR\(64\)\s+NULL\s+UNIQUE/.test(entitlement)],
  ['entitlement idempotency key unique',
    /\bIDEMPOTENCY_KEY\s+VARCHAR\(140\)\s+NOT NULL\s+UNIQUE/.test(entitlement)],
  ['events foreign-keyed to entitlement',
    /FOREIGN KEY \(UUID_ENTITLEMENT\) REFERENCES commercial_entitlement\(UUID_ENTITLEMENT\)/.test(events)],
  ['original ISSUE must be unique', repo.includes("ACTION = 'ISSUE'") &&
    repo.includes('GIFT_ISSUE_EVENT_NOT_UNIQUE')],
  ['repository supports a row-locking read', repo.includes('findByCodeHash') &&
    repo.includes('FOR UPDATE')],
  ['replay denies duplicate events per causation',
    repo.includes('GIFT_LIFECYCLE_DUPLICATE_CAUSATION') &&
    repo.includes('count($rows) > 1')],
  ['event INSERT has all required schema columns', [
    'UUID_EVENT', 'UUID_ENTITLEMENT', 'ACTION', 'RESULT', 'FROM_STATUS',
    'TO_STATUS', 'UUID_OPERATION', 'ACTOR_TYPE', 'ACTOR_ID',
    'CORRELATION_ID', 'CAUSATION_ID', 'REASON_CODE', 'CHANGESET_JSON', 'OCCURRED_AT'
  ].every(column => repo.includes(column))],
  ['issuer appends ISSUE before committing',
    issuer.indexOf("'action' => 'ISSUE'") >= 0 &&
    issuer.indexOf("'action' => 'ISSUE'") < issuer.indexOf('$db->commit()')],
  ['stager proves original ISSUE before holder CLAIM',
    stager.indexOf('assertIssuedGiftEvent(') >= 0 &&
    stager.indexOf('assertIssuedGiftEvent(') < stager.indexOf('claimGiftHolder(')],
  ['consumed replay proof precedes funds reconciliation',
    redeem.indexOf('assertCommittedConsumption(') >= 0 &&
    redeem.indexOf('assertCommittedConsumption(') < redeem.indexOf('allocateGiftFunds(')],
  ['immutable evidence validator contains no write SQL',
    !/\b(?:UPDATE|INSERT|DELETE)\s+(?:commercial_entitlement|INTO\s+commercial_entitlement)/i.test(proof)],
  ['reservation and consumption both append events',
    repo.includes("'action' => 'RESERVE'") && repo.includes("'action' => 'CONSUME'")],
  ['manual RELEASE has explicit reason and event',
    repo.includes('Invalid GIFT release reason code') &&
    repo.includes("'action' => 'RELEASE'")],
  ['migration does not contain runtime secrets', !/(?:DB_PASSWORD|RDS_SECRET)/.test(sql)]
];

let passed = 0;
for (const [label, ok] of tests) {
  assert.equal(ok, true, label);
  console.log('PASS ' + label);
  passed++;
}
console.log('UC117 ledger schema/wiring: ' + passed + '/' + tests.length +
  ' PASS (static only; no DB or DDL).');
