'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const {transform}=require('../generate_uc011_test_claim_replay.cjs');
const source=[
 '-- UC-011 · Post-snapshot repair',
 "-- SET @UC011_CLAIMS_REPAIR_APPROVED='APPROVE_ONLY_HISTORICAL_CLAIMS_DEV';",
 "WHERE DATABASE() = 'sif_dev'",
 "AND @UC011_CLAIMS_REPAIR_APPROVED = 'APPROVE_ONLY_HISTORICAL_CLAIMS_DEV'",
 "AND f.ESTAT_FACTURA = 'HISTORICAL'",
 "AND f.ESTAT_AEAT = 'NO_VERIFACTU'"
].join('\n');
test('test only source schema and human approval are replaced',()=>{
 const sql=transform(source,'sif_test_rebuild_evidence01');
 assert.match(sql,/DATABASE\(\) = 'sif_test_rebuild_evidence01'/);
 assert.doesNotMatch(sql,/DATABASE\(\) = 'sif_dev'/);
 assert.match(sql,/APPROVE_ONLY_HISTORICAL_CLAIMS_IN_TEST/);
 assert.match(sql,/HISTORICAL/);
 assert.match(sql,/NO_VERIFACTU/);
});
test('production and real DEV cannot be output by this script',()=>{
 assert.throws(()=>transform(source,'factures'),/SIF_SCHEMA_NOT_ISOLATED_TEST/);
 assert.throws(()=>transform(source,'sif_dev'),/SIF_SCHEMA_NOT_ISOLATED_TEST/);
 assert.throws(()=>transform(source,'sif_test_rebuild_foo;DROP'),/SIF_SCHEMA_NOT_ISOLATED_TEST/);
});
test('template changes are rejected rather than silently removing a gate',()=>{
 assert.throws(()=>transform(source.replace("DATABASE() = 'sif_dev'","TRUE"),
  'sif_test_rebuild_demo'),/TEMPLATE_SOURCE_SCHEMA_GUARD_CHANGED/);
 assert.throws(()=>transform(source.replaceAll("APPROVE_ONLY_HISTORICAL_CLAIMS_DEV","BAD"),
  'sif_test_rebuild_demo'),/TEMPLATE_APPROVAL_GUARD_CHANGED/);
});
