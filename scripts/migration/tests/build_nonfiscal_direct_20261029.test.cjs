'use strict';
const test=require('node:test'),assert=require('node:assert/strict');
const {classify,guardedSql,analyze,parse}=require('../build_nonfiscal_direct_20261029.cjs');
const source={
 target:'web_dev.curs',
 filename:'web_dev_curs.sql',source:'gestio_snapshot_20261028.curs',
 expected_source_rows:42,
 sql:[
  '-- REVIEWED OFFLINE COPY',
  'SELECT DATABASE();',
  'START TRANSACTION;',
  'INSERT INTO \x60web_dev\x60.\x60curs\x60 (\x60ID\x60)',
  'SELECT s.\x60ID\x60 FROM \x60gestio_snapshot_20261028\x60.\x60curs\x60 AS s',
  " WHERE DATABASE() = 'web_dev'",
  " AND @WEB_SNAPSHOT_DELTA_APPROVED = 'APPROVE_WEB_DEV_SNAPSHOT_DELTA'",
  " AND FIND_IN_SET('STRICT_ALL_TABLES', @@SESSION.sql_mode) > 0",
  ' AND (SELECT COUNT(*) FROM \x60gestio_snapshot_20261028\x60.\x60curs\x60) = 42',
  ' AND NOT EXISTS (SELECT 1 FROM \x60web_dev\x60.\x60curs\x60 AS z);',
  'SELECT ROW_COUNT();','COMMIT;'
 ].join('\n')
};
test('categorizes four fiscal holdouts and scoped sensitive business tables',()=>{
 for(const table of ['factures','cobraments','dates_cobraments','bestretes'])
  assert.equal(classify('gestio_dev.'+table),'excluded_uc011');
 assert.equal(classify('web_dev.inscripcions'),'business_review');
 assert.equal(classify('intra_dev.usuaris'),'access_review');
 assert.equal(classify('gestio_dev.estat'),'engine_review');
 assert.equal(classify('web_dev.curs'),'nonfiscal_core');
});
test('one additional nonfiscal approval and preserved source guards',()=>{
 const sql=guardedSql(source,'nonfiscal_core');
 assert.equal(sql.split('@PRISMA_NONFISCAL_SCOPE_APPROVED').length,2);
 assert.match(sql,/STRICT_ALL_TABLES/);
 assert.match(sql,/COUNT\(\*\) FROM \x60gestio_snapshot_20261028\x60/);
 assert.doesNotMatch(sql,/^SET\s+@PRISMA/mi);
});
test('commercial and access review require their separate approvals',()=>{
 assert.match(guardedSql(source,'business_review'),/@PRISMA_COMMERCIAL_SNAPSHOT_REVIEW_APPROVED/);
 assert.match(guardedSql(source,'access_review'),/@PRISMA_ACL_OR_CREDENTIAL_REVIEW_APPROVED/);
 assert.match(guardedSql(source,'engine_review'),/@PRISMA_ENGINE_CONVERSION_REVIEW_APPROVED/);
});
test('UC011 cannot be included in data-only output',()=>{
 assert.throws(()=>guardedSql(source,'excluded_uc011'),/UC011_DATA_EXCLUDED/);
 const fiscal={...source,sql:source.sql.replaceAll('\x60web_dev\x60.\x60curs\x60',
  '\x60sif_dev\x60.\x60factura\x60')};
 assert.throws(()=>guardedSql(fiscal,'nonfiscal_core'),/UNSAFE_FISCAL/);
});
test('fail closed when a required strict marker is removed',()=>{
 assert.throws(()=>guardedSql({...source,sql:source.sql.replace('STRICT_ALL_TABLES','STRICT_TRANS_TABLES')},
  'nonfiscal_core'),/SQL_STRICT_SESSION_MARKER_NOT_UNIQUE/);
});
test('no unreviewed target duplication or non-existent output before build',()=>{
 assert.throws(()=>analyze({scripts:[source,source]}),/DUPLICATE_OR_UNKNOWN_TARGET/);
 const result=analyze({scripts:[source]});
 assert.equal(result.categories.nonfiscal_core,1);
 assert.equal(result.outputs.length,1);
 assert.equal(result.rows[0].expected_source_rows,42);
});
test('unsupported CLI options and incomplete args are rejected',()=>{
 assert.throws(()=>parse(['--mode=build']),/USAGE_INPUT_MODE_OUTPUT_DIR/);
 assert.throws(()=>parse(['--input=/private/a','--mode=build','--execute=true']),
  /INVALID_OR_DUPLICATE_ARGUMENT/);
});
