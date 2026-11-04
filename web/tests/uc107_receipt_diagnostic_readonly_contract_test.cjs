'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Prepared static contract: execute only with Node during final development.
// It never opens the selected WEB database and never handles PII/bearers.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const file = sourcePath(path.join(__dirname, '../database/diagnostics/UC107_RECEIPT_INTEGRITY_READ_ONLY.sql'));
const source = fs.readFileSync(file, 'utf8');
const statements = source.split('\n').filter(line => !/^\s*--/.test(line))
    .join('\n').split(';').map(s => s.trim()).filter(Boolean);
assert.equal(statements.length, 11, 'eleven aggregated read-only SQL statements');
for (const statement of statements) {
    assert.match(statement, /^SELECT\b/i, 'each query must be SELECT');
    assert.doesNotMatch(statement, /\b(?:INSERT|UPDATE|DELETE|ALTER|CREATE|DROP|TRUNCATE|REPLACE|CALL|DO|EXEC|USE|SET)\b/i,
        'no mutation/DDL or session writes');
}
assert.match(source, /information_schema\.TABLES/);
assert.match(source, /'idpag_sequence'/);
assert.match(source, /'uc107_confirmation_reissue_audit'/);
assert.match(source, /'uc106_campus_enrollment_binding'/);
assert.match(source, /COMMITTED_WITHOUT_MATCHING_WEB_ROW/);
assert.match(source, /REPEATED_COMMITTED_ENROLLMENT_GROUPS/);
assert.match(source, /BATCH_COMMITTED_WITH_MEMBER_BEARER/);
assert.match(source, /INDIVIDUAL_COMMITTED_WITHOUT_RETURN_TOKEN/);
assert.match(source, /ACADEMIC_KEYS_WITH_MULTIPLE_UNRETIRED_RECEIPTS/);
assert.match(source, /RETIRED_WITH_ENROLLMENT_OR_BEARER/);
assert.match(source, /INDIVIDUAL_PENDING_WITH_UC106_EVIDENCE/);
assert.match(source, /UC107_STARTED_WITH_UC106_RESERVED_CHECKPOINT/);
assert.match(source, /j\.STATE IN \('STARTED','REVIEW_REQUIRED'\)/);
assert.match(source, /course_enrollment_attempt_journal/);
assert.match(source, /j\.STATE IN \('STARTED','REVIEW_REQUIRED'\)/);
assert.match(source, /j\.IDPAG=r\.IDPAG/);
assert.match(source, /STATUS <> 'RECONCILED_ABORTED'/);
// Read-only predicates may reference private columns, but the *outer*
// SELECT projection must not expose sensitive enrollment/request IDs or tokens.
for (const statement of statements) {
    const projection = statement.slice(0, statement.indexOf('FROM'));
    assert.doesNotMatch(projection,
        /\b(?:DNI|EMAIL|REQUEST_HASH|RETURN_TOKEN|ID_INSC)\b/i,
        'no personally identifying values in the outer SQL projection');
}
console.log('UC107 receipt read-only aggregate diagnostic: static contract PASS (no DB)');
