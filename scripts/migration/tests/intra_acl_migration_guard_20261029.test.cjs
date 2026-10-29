'use strict';
const test=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const p=path.resolve(__dirname,'../review_only/2026_10_29_intra_user_role_guarded.sql');
const sql=fs.readFileSync(p,'utf8');
test('one reviewed INSERT, one transaction, and no self approval',()=>{
 assert.equal((sql.match(/^INSERT INTO\s+intra_user_role\b/gm)||[]).length,1);
 assert.equal((sql.match(/^START TRANSACTION;/gm)||[]).length,1);
 assert.equal((sql.match(/^COMMIT;/gm)||[]).length,1);
 assert.doesNotMatch(sql,/^\s*SET\s+@PRISMA_(?:MIGRATION|ROLE|INTRANET)/im);
 assert.doesNotMatch(sql,/^\s*(?:UPDATE|DELETE|TRUNCATE|DROP|GRANT|REPLACE)\b/im);
});
test('JSON_TABLE statements have complete, balanced known clauses',()=>{
 const opens=(sql.match(/\bJOIN JSON_TABLE\s*\(/gi)||[]).length;
 const columns=(sql.match(/COLUMNS\s*\(ROL_ID INT PATH '\$'\)/g)||[]).length;
 assert.equal(opens,4);
 assert.equal(columns,opens);
 assert.equal(sql.split('rows_inserted_only_if_full_role_catalog_is_reconciled').length,2);
});
test('unknown, malformed, duplicated and zero roles block the full batch',()=>{
 assert.match(sql,/expressions\.role_list NOT REGEXP/);
 assert.match(sql,/LEFT JOIN rols AS known ON known.ID = tokens.ROL_ID/);
 assert.match(sql,/WHERE known.ID IS NULL/);
 assert.match(sql,/WHERE tokens.ROL_ID = 0/);
 assert.match(sql,/GROUP BY x.ID, tokens.ROL_ID HAVING COUNT\(\*\) > 1/);
});
test('all origin and constraint gates are checked before role insert',()=>{
 for(const token of [
 "DATABASE() = 'intra_dev'",
 "@PRISMA_ROLE_ASSIGNMENT_REVIEWED = 'APPROVE_REVIEWED_INTRA_ROLE_ASSIGNMENTS'",
 "@PRISMA_MIGRATION_APPROVED = 'APPROVE_HISTORICAL_COPY_IN_DEV_ONLY'",
 '@PRISMA_INTRANET_DUMP_SHA256',
 "FIND_IN_SET('STRICT_ALL_TABLES'",
 '@@SESSION.foreign_key_checks = 1',
 '@@SESSION.unique_checks = 1',
 'intra_user_role'
 ]) assert.ok(sql.includes(token),token);
 assert.doesNotMatch(sql,/INSERT INTO\s+(?:intra_role_permission|intra_apartat_permission)/i);
});
