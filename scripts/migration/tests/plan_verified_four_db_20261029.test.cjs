'use strict';
const test=require('node:test'),assert=require('node:assert/strict');
const {plan}=require('../plan_verified_four_db_20261029.cjs');
function makeScope(schema,names,engine,sha){
 const columns=names.map(TABLE_NAME=>({TABLE_SCHEMA:schema,TABLE_NAME,
 COLUMN_NAME:'ID',COLUMN_TYPE:'int',DATA_TYPE:'int',IS_NULLABLE:'NO',
 COLUMN_DEFAULT:null,EXTRA:'',CHARACTER_SET_NAME:null,COLLATION_NAME:null}));
 const indexes=names.map(TABLE_NAME=>({TABLE_SCHEMA:schema,TABLE_NAME,
  INDEX_NAME:'PRIMARY',NON_UNIQUE:'0',SEQ_IN_INDEX:'1',COLUMN_NAME:'ID',SUB_PART:null}));
 return {schema,sha256:sha,rowCounts:Object.fromEntries(names.map(name=>[name,0])),
  tables:names.map(TABLE_NAME=>({TABLE_SCHEMA:schema,TABLE_NAME,ENGINE:engine})),
  columns,indexes,triggers:[],fks:[]};
}
const arr=(prefix,count)=>Array.from({length:count},(_,i)=>prefix+String(i).padStart(2,'0'));
function fixture(){
 const web=arr('web_',63),gestio=arr('gestio_',13).concat(['estat']);
 const intra=arr('intra_',11),obsolete=['calendari_moduls','model_calendaris','xerrades'];
 const sg=makeScope('gestio_snapshot_20261028',[...web,...gestio,...obsolete,'facts_rels'],
  'MyISAM','a'.repeat(64));
 const si=makeScope('intranet_snapshot_20261028',[...intra,'apartats_',...obsolete.slice(0,2)],
  'MyISAM','b'.repeat(64));
 const tw=makeScope('web_dev',[...web,'estat','fact_rels','idpag_sequence',
  'web_sif_integration_outbox','web_sif_resource_link'],'InnoDB');
 const tg=makeScope('gestio_dev',gestio,'InnoDB');
 const ti=makeScope('intra_dev',[...intra,...arr('native_',6)],'InnoDB');
 return {sources:{gestio:sg,intranet:si},targets:{web:tw,gestio:tg,intra:ti}};
}
const options={baselineSha:'a'.repeat(40),encodingReviewed:false};
test('frozen MyISAM source is allowed; 63 WEB + 14 GESTIO + 11 INTRA',()=>{
 const result=plan(fixture(),options);
 assert.equal(result.mapped_historical_sources,88);
 assert.deepEqual(result.source_mapping,{web:63,gestio:14,intra:11});
 assert.equal(result.physical_errors.length,0);
 assert.equal(result.compiled,88);
 assert.equal(result.status,'READY_FOR_MYSQL_TEST_NOT_APPLIED');
 assert.ok(!result.scripts.some(x=>x.source.endsWith('.facts_rels')));
 assert.ok(result.coverage.some(x=>x.target==='web_dev.web_sif_integration_outbox'
  &&x.action==='NATIVE_OR_NEW_TABLE_NOT_LEGACY_DATA_REPLAY'));
});
test('target DDL may add WEB/INTRA tables without treating them as historic rows',()=>{
 const data=fixture();
 for(let i=0;i<21;i++){
  const name='new_web_'+i;
  data.targets.web.tables.push({TABLE_SCHEMA:'web_dev',TABLE_NAME:name,ENGINE:'InnoDB'});
  data.targets.web.columns.push({TABLE_SCHEMA:'web_dev',TABLE_NAME:name,COLUMN_NAME:'ID',
   COLUMN_TYPE:'int',DATA_TYPE:'int',IS_NULLABLE:'NO',COLUMN_DEFAULT:null,
   EXTRA:'',CHARACTER_SET_NAME:null,COLLATION_NAME:null});
  data.targets.web.indexes.push({TABLE_SCHEMA:'web_dev',TABLE_NAME:name,
   INDEX_NAME:'PRIMARY',NON_UNIQUE:'0',SEQ_IN_INDEX:'1',COLUMN_NAME:'ID',SUB_PART:null});
 }
 const result=plan(data,options);
 assert.equal(result.compiled,88);
 assert.ok(result.coverage.some(x=>x.target==='web_dev.new_web_0'
  &&x.action==='NATIVE_OR_NEW_TABLE_NOT_LEGACY_DATA_REPLAY'));
});
test('destination MyISAM is blocked; never treat existing table as safe transaction',()=>{
 const data=fixture();
 data.targets.gestio.tables.find(x=>x.TABLE_NAME==='estat').ENGINE='MyISAM';
 const result=plan(data,options);
 assert.equal(result.compiled,87);
 assert.match(result.status,/BLOCKED/);
 assert.ok(result.physical_errors.some(x=>x.target==='gestio_dev.estat'
  &&x.codes.includes('TARGET_NEEDS_INNODB')));
});
test('wrong physical metadata database is refused',()=>{
 const data=fixture();
 data.targets.web.columns[0].TABLE_SCHEMA='gestio';
 assert.throws(()=>plan(data,options),/METADATA_SCHEMA_MISMATCH/);
});
test('production cannot masquerade as a frozen source',()=>{
 const data=fixture();data.sources.gestio.schema='gestio';
 assert.throws(()=>plan(data,options),/INVALID_SCHEMA_SCOPE/);
});
test('user exclusions and shadow table preserve original data, never copied',()=>{
 const out=plan(fixture(),options);
 for(const table of ['calendari_moduls','model_calendaris','xerrades']){
  assert.ok(out.exclusions.some(x=>x.source.endsWith('.'+table)
    &&x.policy==='USER_EXCLUDED_KEEP_SOURCE'));
 }
 assert.ok(out.exclusions.some(x=>x.source.endsWith('.apartats_')
  &&x.policy.includes('SHADOW_ARCHIVE')));
 assert.ok(!out.scripts.some(x=>x.target.endsWith('.apartats_')));
});
test('missing source table cannot silently shrink mapping',()=>{
 const data=fixture();data.sources.gestio.tables.pop();
 assert.throws(()=>plan(data,options),/CENSUS_UNRECOGNIZED_TABLE|PHYSICAL_SNAPSHOT_TABLE_INVENTORY_CHANGED/);
});

test('every guarded INSERT pins frozen source row count',()=>{
 const data=fixture();
 data.sources.gestio.rowCounts.web_00=73;
 const out=plan(data,options);
 assert.equal(out.compiled,88);
 const item=out.scripts.find(x=>x.target==='web_dev.web_00');
 assert.ok(item);
 assert.equal(item.expected_source_rows,73);
 assert.ok(item.sql.includes('(SELECT COUNT(*) FROM \x60gestio_snapshot_20261028\x60.\x60web_00\x60) = 73'));
});
test('source row census must be present and internally coherent',()=>{
 const missing=fixture();
 delete missing.sources.gestio.rowCounts;
 assert.throws(()=>plan(missing,options),/SOURCE_ROW_CENSUS_REQUIRED/);
 const unknown=fixture();
 unknown.sources.gestio.rowCounts.unexpected_table=4;
 assert.throws(()=>plan(unknown,options),/CENSUS_UNRECOGNIZED_TABLE/);
 const absentOne=fixture();
 delete absentOne.sources.gestio.rowCounts.web_00;
 assert.throws(()=>plan(absentOne,options),/SOURCE_CENSUS_TABLE_MISSING/);
 const invalid=fixture();
 invalid.sources.intranet.rowCounts.intra_00=-1;
 assert.throws(()=>plan(invalid,options),/INVALID_ROW_CENSUS/);
});
