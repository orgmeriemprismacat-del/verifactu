'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const {parseCSV,parseCSVWithHeader,compare} = require('../compare_model_to_physical.cjs');

function model() {return [{
  dest_db:'sif_dev',table_name:'factura',column_name:'UUID_FACTURA',
  model_type:'CHAR(36)',model_nullability:'NO',
  model_default:'NOT_DECLARED',explicit_charset:'',explicit_collation:'',
  latest_ddl_file:'sif/database/migrations/example.sql'
}];}
function physical() {return [{
  TABLE_NAME:'factura',COLUMN_NAME:'UUID_FACTURA',
  COLUMN_TYPE:'char(36)',IS_NULLABLE:'NO',COLUMN_DEFAULT:'',
  CHARACTER_SET_NAME:'utf8mb4',COLLATION_NAME:'utf8mb4_unicode_ci'
}];}
test('phpMyAdmin CSV quoted commas and line breaks are parsed as data',()=>{
  assert.deepEqual(parseCSV('A,B\n"one,two","hello\nworld"\n'),[{A:'one,two',B:'hello\nworld'}]);
});
test('matching column has no structural divergence',()=>{
  const result=compare(model(),physical(),'sif_dev');
  assert.equal(result.differences.length,0);
  assert.equal(result.model_fields,1);
});
test('column mismatch requires review, never DDL execution',()=>{
  const existing=physical();existing[0].COLUMN_TYPE='char(35)';
  assert.equal(compare(model(),existing,'sif_dev').differences[0].code,'REVIEW_TYPE');
});
test('missing table is classified separately from missing column',()=>{
  const result=compare(model(),[],'sif_dev');
  assert.equal(result.differences[0].code,'TABLE_NOT_PRESENT_IN_PHYSICAL_EXPORT');
});
test('different schema or duplicated physical evidence fails closed',()=>{
  assert.throws(()=>compare(model(),physical(),'factures'),/UNAUTHORIZED_SCHEMA_NAME/);
  assert.throws(()=>compare(model(),[...physical(),...physical()],'sif_dev'),/DUPLICATE_PHYSICAL_COLUMN/);
});

test('BOM and header-only physical export describe a genuinely empty test schema',()=>{
 const parsed=parseCSVWithHeader('\uFEFFTABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,CHARACTER_SET_NAME,COLLATION_NAME\n');
 assert.deepEqual(parsed.header,['TABLE_NAME','COLUMN_NAME','COLUMN_TYPE','IS_NULLABLE','COLUMN_DEFAULT','CHARACTER_SET_NAME','COLLATION_NAME']);
 assert.deepEqual(parsed.rows,[]);
 const outcome=compare(model(),parsed.rows,'sif_test_rebuild_demo');
 assert.equal(outcome.differences[0].code,'TABLE_NOT_PRESENT_IN_PHYSICAL_EXPORT');
});
