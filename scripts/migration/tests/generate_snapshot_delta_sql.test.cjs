'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const {compilePackage,optionsFromArgs,verifyStorageAndTriggers,verifyExportSchema}=require('../generate_snapshot_delta_sql.cjs');
const manifest=require('../web_prod_to_dev_tables_2026-10-11.json');
function col(table){
 return {TABLE_NAME:table,COLUMN_NAME:'ID',COLUMN_TYPE:'int',
  DATA_TYPE:'int',IS_NULLABLE:'NO',COLUMN_DEFAULT:null,EXTRA:'',
  CHARACTER_SET_NAME:null,COLLATION_NAME:null};
}
function idx(table){
 return {TABLE_NAME:table,INDEX_NAME:'PRIMARY',NON_UNIQUE:'0',
  SEQ_IN_INDEX:'1',COLUMN_NAME:'ID',SUB_PART:null};
}
function fixtures(){
 const web=manifest.target_schemas.web_dev;
 const gestio=manifest.target_schemas.gestio_dev.concat(['legacy_facts_rels_snapshot']);
 const stage=web.concat(manifest.target_schemas.gestio_dev,['facts_rels']);
 return {stageColumns:stage.map(col),stageIndexes:stage.map(idx),
  webColumns:web.map(col),webIndexes:web.map(idx),
  gestioColumns:gestio.map(col),gestioIndexes:gestio.map(idx)};
}
const opt={'stage-db':'web_snapshot_20261013_test','source-sha256':'c'.repeat(64),
 'baseline-sha':'a'.repeat(40)};
test('80 manifest source tables, 78 historical data scripts and two excluded live bridges',()=>{
 const report=compilePackage(opt,fixtures(),manifest);
 assert.equal(report.table_sources,80);
 assert.equal(report.compiled_tables,78);
 assert.equal(report.runtime_excluded_tables.length,2);
 assert.equal(report.table_blockers,0);
 assert.ok(!report.scripts.some(s=>s.source.endsWith('.web_sif_integration_outbox')));
 assert.ok(!report.scripts.some(s=>s.source.endsWith('.web_sif_resource_link')));
});
test('legacy facts_rels maps only to separate gestio staging, never web.fact_rels',()=>{
 const report=compilePackage(opt,fixtures(),manifest);
 assert.ok(report.scripts.some(s=>s.source.endsWith('.facts_rels')
   &&s.target.endsWith('.legacy_facts_rels_snapshot')));
 assert.ok(!report.scripts.some(s=>s.target==='web_dev.fact_rels'));
});
test('any one source schema drift blocks that table without silent fallback',()=>{
 const data=fixtures();
 data.webColumns=data.webColumns.filter(x=>x.TABLE_NAME!=='inscripcions');
 const report=compilePackage(opt,data,manifest);
 assert.equal(report.table_blockers,1);
 assert.equal(report.compiled_tables,77);
 assert.match(report.blockers[0].code,/TABLE_MISSING_FROM_METADATA/);
});
test('cli parser rejects missing metadata paths and unsafe option names',()=>{
 assert.throws(()=>optionsFromArgs(['--stage-db=web_snapshot_20261013_test']),/MISSING_ARGUMENT/);
 assert.throws(()=>optionsFromArgs(['--execute=true']),/UNSUPPORTED_ARGUMENT/);
});
test('build never runs without its own new output path',()=>{
 const args=['--stage-db=web_snapshot_20261013_test','--source-sha256='+opt['source-sha256'],
  '--baseline-sha='+opt['baseline-sha'],'--stage-columns=a.csv',
  '--stage-indexes=a-index.csv','--web-columns=w.csv','--web-indexes=w-index.csv',
  '--gestio-columns=g.csv','--gestio-indexes=g-index.csv',
  '--stage-tables=s-tables.csv','--web-tables=w-tables.csv',
  '--gestio-tables=g-tables.csv','--stage-triggers=s-triggers.csv',
  '--web-triggers=w-triggers.csv','--gestio-triggers=g-triggers.csv',
  '--stage-fks=s-fks.csv','--web-fks=w-fks.csv','--gestio-fks=g-fks.csv',
  '--mode=build'];
 assert.throws(()=>optionsFromArgs(args),/OUTPUT_DIR_REQUIRED_FOR_BUILD/);
});

test('metadata exports must prove they belong to the selected physical schema',()=>{
 verifyExportSchema([{TABLE_SCHEMA:'web_dev',TABLE_NAME:'inscripcions'}],'web_dev','web.columns');
 assert.throws(()=>verifyExportSchema([{TABLE_SCHEMA:'gestio',TABLE_NAME:'inscripcions'}],
  'web_dev','web.columns'),/EXPORT_SCHEMA_MISMATCH/);
 assert.throws(()=>verifyExportSchema([{TABLE_NAME:'inscripcions'}],
  'web_dev','web.columns'),/EXPORT_SCHEMA_MISMATCH/);
});
test('rebuild mode compiles the same source into disposable databases, never DEV',()=>{
 const custom={...opt,'web-dest':'web_test_rebuild_verified','gestio-dest':'gestio_test_rebuild_verified'};
 const report=compilePackage(custom,fixtures(),manifest);
 assert.equal(report.table_blockers,0);
 assert.equal(report.compiled_tables,78);
 assert.ok(report.scripts.every(s=>s.target.startsWith('web_test_rebuild_verified.')
   ||s.target.startsWith('gestio_test_rebuild_verified.')));
 assert.ok(!report.scripts.some(s=>s.target.startsWith('web_dev.')
   ||s.target.startsWith('gestio_dev.')));
});
test('cannot map an arbitrary production database as a rebuild target',()=>{
 const c=fixtures();
 assert.throws(()=>compilePackage({...opt,'web-dest':'gestio'},c,manifest),/TARGET_SCHEMA_MUST_BE_DEV_OR_ISOLATED_TEST/);
});

test('physical engine and trigger preflight blocks SQL output on unsafe destinations',()=>{
 const report=compilePackage(opt,fixtures(),manifest);
 const tables={
  stageTables:fixtures().stageColumns.map(x=>({TABLE_NAME:x.TABLE_NAME,ENGINE:'InnoDB'})),
  webTables:fixtures().webColumns.map(x=>({TABLE_NAME:x.TABLE_NAME,ENGINE:'InnoDB'})),
  gestioTables:fixtures().gestioColumns.map(x=>({TABLE_NAME:x.TABLE_NAME,ENGINE:'InnoDB'})),
  stageTriggers:[],webTriggers:[],gestioTriggers:[]
 };
 assert.deepEqual(verifyStorageAndTriggers(report,tables),[]);
 tables.webTables.find(x=>x.TABLE_NAME==='inscripcions').ENGINE='MyISAM';
 assert.ok(verifyStorageAndTriggers(report,tables).some(x=>
   x.table==='inscripcions'&&x.code==='TARGET_NOT_INNODB_OR_ABSENT'));
 tables.webTables.find(x=>x.TABLE_NAME==='inscripcions').ENGINE='InnoDB';
 tables.webTriggers.push({EVENT_OBJECT_TABLE:'inscripcions'});
 assert.ok(verifyStorageAndTriggers(report,tables).some(x=>
   x.table==='inscripcions'&&x.code==='TARGET_TRIGGER_PRESENT_REVIEW'));
});
