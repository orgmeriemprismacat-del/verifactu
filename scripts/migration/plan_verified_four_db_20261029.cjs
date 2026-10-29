'use strict';
// Data-only migration planner for actual 28-Oct-2026 dumps, in four domains.
// NEVER executes SQL. Original gestio/intranet snapshots are MyISAM: read
// ONLY after restoring independently to frozen, private same-server schemas.
// The 3 explicitly excluded source tables are not DROP targets.
const compiler=require('./snapshot_delta_planner.cjs');
const mandatorySources={gestio:/^gestio_snapshot_20261028(?:_[a-z0-9_]{1,32})?$/,
 intranet:/^intranet_snapshot_20261028(?:_[a-z0-9_]{1,32})?$/};
const destinationNames={web:/^(?:web_dev|web_test_rebuild_[a-z0-9_]{1,32})$/,
 gestio:/^(?:gestio_dev|gestio_test_rebuild_[a-z0-9_]{1,32})$/,
 intra:/^(?:intra_dev|intra_test_rebuild_[a-z0-9_]{1,32})$/};
const EXCLUDED=new Set(['calendari_moduls','model_calendaris','xerrades']);
const EXPECTED={gestio:81,intranet:14,web:68,intra:17,gestioTarget:14};
const VALID_METADATA=['columns','indexes','tables','triggers','fks'];
const SHA=/^[a-f0-9]{64}$/i;
function validateScope(scope,kind,source){
 const rx=source?mandatorySources[kind]:destinationNames[kind];
 if(!scope||!rx?.test(scope.schema))throw Error('INVALID_SCHEMA_SCOPE:'+kind);
 if(source&&!SHA.test(scope.sha256||''))throw Error('SOURCE_SHA256_REQUIRED:'+kind);
 if(source&&(!scope.rowCounts||typeof scope.rowCounts!=='object'))
  throw Error('SOURCE_ROW_CENSUS_REQUIRED:'+kind);
 for(const k of VALID_METADATA){
  const rows=scope[k];
  if(!Array.isArray(rows)||((k!=='triggers'&&k!=='fks')&&!rows.length))
   throw Error('MISSING_METADATA:'+kind+'.'+k);
  if(rows.some(x=>x.TABLE_SCHEMA!==scope.schema))
   throw Error('METADATA_SCHEMA_MISMATCH:'+kind+'.'+k);
 }
 if(source){
  const physical=new Set(scope.tables.map(row=>row.TABLE_NAME));
  for(const table of physical){
   if(!Object.hasOwn(scope.rowCounts,table))
    throw Error('SOURCE_CENSUS_TABLE_MISSING:'+kind+'.'+table);
   const n=scope.rowCounts[table];
   if(!Number.isSafeInteger(n)||n<0)throw Error('INVALID_ROW_CENSUS:'+kind+'.'+table);
  }
  for(const table of Object.keys(scope.rowCounts)){
   if(!physical.has(table))throw Error('CENSUS_UNRECOGNIZED_TABLE:'+kind+'.'+table);
  }
 }
 return scope;
}
function names(scope){
 const map=new Map();
 for(const row of scope.tables){
  if(!row.TABLE_NAME||map.has(row.TABLE_NAME))throw Error('DUPLICATE_PHYSICAL_TABLE');
  map.set(row.TABLE_NAME,row);
 }
 return map;
}
function plan(data,opt={}){
 if(!/^[a-f0-9]{40}$/i.test(opt.baselineSha||''))
   throw Error('PIN_MAIN_BASELINE_SHA');
 if(opt.encodingReviewed!==true&&opt.encodingReviewed!==false)
   throw Error('REQUIRE_EXPLICIT_ENCODING_REVIEW');
 const srcG=validateScope(data.sources?.gestio,'gestio',true),
       srcI=validateScope(data.sources?.intranet,'intranet',true),
       web=validateScope(data.targets?.web,'web',false),
       gestio=validateScope(data.targets?.gestio,'gestio',false),
       intra=validateScope(data.targets?.intra,'intra',false);
 const sourceG=names(srcG),sourceI=names(srcI);
 const destinations={web:names(web),gestio:names(gestio),intra:names(intra)};
 if(sourceG.size!==EXPECTED.gestio||sourceI.size!==EXPECTED.intranet
  ||destinations.web.size<EXPECTED.web||destinations.web.size>140
  ||destinations.gestio.size<EXPECTED.gestioTarget||destinations.gestio.size>40
  ||destinations.intra.size<EXPECTED.intra||destinations.intra.size>60)
  throw Error('PHYSICAL_SNAPSHOT_TABLE_INVENTORY_CHANGED');
 // Destination counts grow after the 21 WEB DDLs and optional staging.
 // New operational tables are inventoried as native, NEVER historical source.
 const scopes={web,gestio,intra};
 const jobs=[],exclusions=[],errors=[],sourceCount={web:0,gestio:0,intra:0};
 for(const [name,meta] of sourceG){
  if(EXCLUDED.has(name)){
   exclusions.push({source:srcG.schema+'.'+name,policy:'USER_EXCLUDED_KEEP_SOURCE'});continue;
  }
  if(name==='facts_rels'){
   exclusions.push({source:srcG.schema+'.facts_rels',
    policy:'LEGACY_STAGING_ONLY_NOT_WEB_FACT_RELS'});continue;
  }
  const kind=name==='estat'?'gestio':destinations.web.has(name)?'web':
   destinations.gestio.has(name)?'gestio':null;
  if(!kind){errors.push({source:name,code:'UNMAPPED_LEGACY_GESTIO_TABLE'});continue;}
  sourceCount[kind]++;
  jobs.push({name,source:srcG,scope:'gestio',target:scopes[kind],kind});
 }
 for(const [name,meta] of sourceI){
  if(EXCLUDED.has(name)){
   exclusions.push({source:srcI.schema+'.'+name,policy:'USER_EXCLUDED_KEEP_SOURCE'});continue;
  }
  if(name==='apartats_'){
   exclusions.push({source:srcI.schema+'.apartats_',
    policy:'SEPARATE_SHADOW_ARCHIVE_REVIEW_REQUIRED_NOT_PERMISSION_SEED'});continue;
  }
  if(!destinations.intra.has(name)){
   errors.push({source:name,code:'UNMAPPED_LEGACY_INTRANET_TABLE'});continue;
  }
  sourceCount.intra++;
  jobs.push({name,source:srcI,scope:'intranet',target:intra,kind:'intra'});
 }
 if(jobs.length!==88||sourceCount.web!==63||sourceCount.gestio!==14
  ||sourceCount.intra!==11)throw Error('HISTORICAL_88_SOURCE_MAPPING_DRIFT');
 const shaVars={gestio:'@PRISMA_GESTIO_SOURCE_DUMP_SHA256',
  intranet:'@PRISMA_INTRANET_SOURCE_DUMP_SHA256'};
 const scripts=[],coverage=[];
 for(const job of jobs){
  const {name,source,scope,target,kind}=job;
  const targetId=target.schema+'.'+name;
  const to=destinations[kind].get(name);
  const from=(scope==='gestio'?sourceG:sourceI).get(name);
  const problems=[];
  if(!to)problems.push('MISSING_TARGET_TABLE');
  // Original source is deliberately MyISAM, but a frozen dump is read-only.
  if(!['MyISAM','InnoDB'].includes(from?.ENGINE))
   problems.push('UNREVIEWED_SOURCE_ENGINE');
  if(to?.ENGINE!=='InnoDB')problems.push('TARGET_NEEDS_INNODB');
  if(source.triggers.some(x=>x.EVENT_OBJECT_TABLE===name))
   problems.push('SOURCE_TRIGGER_PRESENT');
  if(target.triggers.some(x=>x.EVENT_OBJECT_TABLE===name))
   problems.push('TARGET_TRIGGER_PRESENT');
  if(problems.length){
   errors.push({source:source.schema+'.'+name,target:targetId,codes:problems});
   coverage.push({target:targetId,action:'BLOCKED_PHYSICAL_ENGINE_OR_TRIGGER'});continue;
  }
  try{
   const sql=compiler.compile({
    stageDb:source.schema,targetDb:target.schema,from:name,to:name,
    sourceDumpSha:source.sha256,baselineSha:opt.baselineSha,
    sourceShaVariable:shaVars[scope],sourceColumns:source.columns,
    sourceIndexes:source.indexes,targetColumns:target.columns,
    targetIndexes:target.indexes,allowEncodingChange:opt.encodingReviewed,
    expectedSourceRows:source.rowCounts[name]
   });
   scripts.push(sql);
   coverage.push({target:targetId,action:'GUARDED_DATA_INSERT_NOT_EXECUTED',
    source:source.schema+'.'+name});
  }catch(e){
   errors.push({source:source.schema+'.'+name,target:targetId,code:String(e.message)});
   coverage.push({target:targetId,action:'BLOCKED_COLUMN_OR_PK_REVIEW'});
  }
 }
 for(const [kind,scope] of Object.entries(scopes)){
  for(const t of scope.tables){
   if(coverage.some(x=>x.target===scope.schema+'.'+t.TABLE_NAME))continue;
   coverage.push({target:scope.schema+'.'+t.TABLE_NAME,
    action:'NATIVE_OR_NEW_TABLE_NOT_LEGACY_DATA_REPLAY'});
  }
 }
 return {status:errors.length?'BLOCKED_NEEDS_RECONCILIATION':'READY_FOR_MYSQL_TEST_NOT_APPLIED',
  mapped_historical_sources:jobs.length,source_mapping:sourceCount,
  snapshot_engines:'SOURCE_MYISAM_ONLY_FROM_INDEPENDENTLY_FROZEN_PRIVATE_DUMP',
  exclusions,physical_errors:errors,compiled:scripts.length,
  coverage,scripts};
}
module.exports={plan,validateScope,EXCLUDED};
