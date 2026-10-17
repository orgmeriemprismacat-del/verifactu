'use strict';
// UC-020d: inspect only the versioned SQL; never open a WEB database.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const sql = fs.readFileSync(path.resolve(
  __dirname, '../database/preflight/2026_10_17_uc020d_snapshot_schema_readonly.sql'
), 'utf8');
const clean = sql.replace(/^\s*--[^\n]*$/gm, '').trim();
const statements = clean.split(';').map(x => x.trim()).filter(Boolean);
const required = [
  'ID_INSC', 'IDPAG', 'BASE_AMOUNT', 'DISCOUNT_AMOUNT', 'NET_AMOUNT',
  'DISCOUNT_KIND', 'DISCOUNT_CODE', 'DISCOUNT_MODE', 'DISCOUNT_PCT',
  'PROMOTION_REF_ID',
];
const checks = [
  ['five metadata queries', statements.length === 5],
  ['only read-only SELECTs', statements.every(x => /^SELECT\s/i.test(x))],
  ['no DDL, DML or operational changes', !/\b(?:INSERT|UPDATE|DELETE|ALTER|CREATE|DROP|REPLACE|TRUNCATE|SET|LOCK|CALL)\b/i.test(clean)],
  ['only information_schema read sources', statements.every(x => /information_schema\./i.test(x))],
  ['never read actual learner snapshot rows', !/\b(?:FROM|JOIN)\s+course_enrollment_pricing_snapshot\b/i.test(clean)],
  ['checks table and engine', clean.includes('information_schema.TABLES') && clean.includes('ENGINE')],
  ['checks all ten INSERT columns', required.every(col => clean.includes("'" + col + "'"))],
  ['reports count of present columns', clean.includes('AS insert_columns_present')],
  ['inspects uniqueness and PRIMARY indexes', clean.includes('information_schema.STATISTICS') && clean.includes('NON_UNIQUE') && clean.includes('SEQ_IN_INDEX')],
  ['inspects CHECK constraints', clean.includes('information_schema.CHECK_CONSTRAINTS') && clean.includes("CONSTRAINT_TYPE = 'CHECK'")],
];
for (const [label, ok] of checks) assert.ok(ok, label);
console.log('UC020dSnapshotSchemaReadOnly: ' + checks.length + ' structural PASS; MySQL NOT EXECUTED');
