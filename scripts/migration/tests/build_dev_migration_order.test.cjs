'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const {hazards}=require('../build_dev_migration_order.cjs');
test('comment-only superseded UC106 is not an executable migration',()=>{
 const out=hazards('-- CREATE TABLE fake (id int);\n/* ALTER TABLE fake ADD amount DECIMAL(12,2); */',
   '2026_10_17_uc106_verified_campus_binding.sql');
 assert.equal(out.executable,false);
});
test('plain additive DDL is classified as executable without DML',()=>{
 const out=hazards('CREATE TABLE IF NOT EXISTS a (id INT PRIMARY KEY);');
 assert.equal(out.executable,true);
 assert.deepEqual(out.operations.map(x=>x.operation),['CREATE_TABLE']);
});
test('dynamic MySQL DDL needs human review',()=>{
 const out=hazards("SET @ddl=IF(1=0,'ALTER TABLE redsys_notifications ADD COLUMN CURRENCY_CODE VARCHAR(3)','SELECT 1'); PREPARE stmt FROM @ddl; EXECUTE stmt;");
 assert.ok(out.review.includes('DYNAMIC_SQL_POSSIBLE_STATIC_PARSER_GAP'));
 assert.ok(out.review.includes('PHPMYADMIN_STATEMENTS_REQUIRE_INDIVIDUAL_REVIEW'));
});
test('trigger creation and destructive operations cannot be silently approved',()=>{
 const out=hazards("DROP TABLE old_stuff; CREATE TRIGGER t BEFORE UPDATE ON x FOR EACH ROW SIGNAL SQLSTATE '45000';");
 assert.ok(out.review.includes('DESTRUCTIVE_OR_MUTATING_DML_MANUAL_REVIEW'));
 assert.ok(out.review.includes('PHPMYADMIN_STATEMENTS_REQUIRE_INDIVIDUAL_REVIEW'));
});
test('historical INSERT is not assumed safe as a DDL-only migration',()=>{
 const out=hazards("INSERT INTO historical_invoice_legacy_coverage SELECT * FROM fact_rels;");
 assert.ok(out.review.includes('DATA_MIGRATION_REQUIRES_SOURCE_AND_IDEMPOTENCY_PROOF'));
});
