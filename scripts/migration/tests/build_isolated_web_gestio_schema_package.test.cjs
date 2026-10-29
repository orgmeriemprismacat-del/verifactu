'use strict';
const test=require('node:test'),assert=require('node:assert/strict');
const {compile,retarget,checkSchemas}=require('../build_isolated_web_gestio_schema_package.cjs');
const webBase='web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql';
const gestioBase='gestio/database/schema-candidates/gestio_dev_admin_historic_candidate_2026-10-11.sql';
const staging='gestio/database/migrations/2026_10_11_legacy_facts_rels_snapshot_dev_only.sql';
const unique='web/database/migrations/2026_10_28_000001_fact_rels_group_document_unique.sql';
function fixture(){
 const sources=[
 {path:webBase,sql:'USE '+String.fromCharCode(96)+'web_dev'+String.fromCharCode(96)+';\nCREATE TABLE foo(ID INT);'},
 {path:gestioBase,sql:'USE '+String.fromCharCode(96)+'gestio_dev'+String.fromCharCode(96)+';\nCREATE TABLE b(ID INT);'},
 {path:staging,sql:'USE '+String.fromCharCode(96)+'gestio_dev'+String.fromCharCode(96)+';\nCREATE TABLE st(ID INT);'},
 {path:unique,sql:'ALTER TABLE fact_rels ADD UNIQUE KEY uq_pair (id,UUID);'}
 ];
 for(let i=0;i<26;i++){
  const n=i===0?'2026_10_17_uc106_verified_campus_binding.sql':
     '2026_10_'+String(i).padStart(2,'0')+'_other.sql';
  sources.push({path:'web/database/migrations/'+n,sql:i===0?'-- inactive':'CREATE TABLE IF NOT EXISTS table_'+i+' (ID INT);'});
 }
 return sources;
}
test('one base + 26 WEB SQL + two GESTIO + one integrity DDL = 30 exact files',()=>{
 const c=compile({webSchema:'web_test_rebuild_assai1',
  gestioSchema:'gestio_test_rebuild_assai1',files:fixture()});
 assert.equal(c.totalFiles,30);
 assert.equal(c.files.filter(x=>x.purpose==='COMMENT_ONLY_NO_ACTION').length,1);
 assert.ok(c.files[0].sql.includes('web_test_rebuild_assai1'));
 assert.ok(c.files.some(x=>x.source===staging));
 assert.equal(c.mainWebMigrations,26);
});
test('retarget modifies the actual USE, never an unverified missing USE',()=>{
 assert.throws(()=>retarget('CREATE TABLE x(ID INT)','web_dev','web_test_rebuild_safe'),
   /CANONICAL_USE_NOT_EXACTLY_ONCE|BASE_SQL_USE_MISMATCH/);
 const out=retarget('USE '+String.fromCharCode(96)+'web_dev'+String.fromCharCode(96)+';',
  'web_dev','web_test_rebuild_safe');
 assert.ok(out.includes('web_test_rebuild_safe'));
});
test('real DEV or PROD cannot be selected as a greenfield rebuild target',()=>{
 assert.throws(()=>checkSchemas('web_dev','gestio_dev'),/ONLY_DISPOSABLE/);
 assert.throws(()=>checkSchemas('gestio','gestio_test_rebuild_a'),/ONLY_DISPOSABLE/);
});
test('obsolete UC106 SQL must stay comment-only',()=>{
 const a=fixture();
 a.find(x=>x.path.endsWith('2026_10_17_uc106_verified_campus_binding.sql')).sql='CREATE TABLE unauthorized (id INT);';
 assert.throws(()=>compile({webSchema:'web_test_rebuild_a',
  gestioSchema:'gestio_test_rebuild_a',files:a}),/OBSOLETE_UC106_SQL_ACTIVATED/);
});
test('a source catalog drift blocks rather than silently skipping SQL',()=>{
 const a=fixture().filter(x=>!x.path.endsWith('_other.sql'));
 assert.throws(()=>compile({webSchema:'web_test_rebuild_a',
  gestioSchema:'gestio_test_rebuild_a',files:a}),/WEB_MAIN_SQL_COUNT_DRIFT/);
});

test('each active standalone WEB migration selects the disposable WEB schema',()=>{
 const c=compile({webSchema:'web_test_rebuild_case2',
  gestioSchema:'gestio_test_rebuild_case2',files:fixture()});
 const active=c.files.filter(x=>x.purpose==='WEB_ADDITIVE_TEST'
   ||x.purpose==='WEB_FACT_RELS_PAIR_UNIQUE_REVIEW');
 const statement='USE '+String.fromCharCode(96)+'web_test_rebuild_case2'+String.fromCharCode(96)+';';
 assert.ok(active.every(x=>x.sql.startsWith(statement)));
 assert.ok(!c.files.filter(x=>x.purpose==='COMMENT_ONLY_NO_ACTION')
   .some(x=>x.sql.includes('CREATE TABLE unauthorized')));
});
