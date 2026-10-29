'use strict';
// Three physically distinct immutable sources, three intentionally distinct data
// classes. Pure planning only: never connects to a database or writes money.
const planner=require('./snapshot_delta_planner.cjs');
const fkPlanner=require('./snapshot_delta_fk_planner.cjs');
const sourceName={
 web:/^web_snapshot_20261013_[a-z0-9_]{1,32}$/,
 gestio:/^gestio_snapshot_20261013_[a-z0-9_]{1,32}$/,
 links:/^legacy_links_snapshot_20261013_[a-z0-9_]{1,32}$/
};
const targetName={
 web:/^(?:web_dev|web_test_rebuild_[a-z0-9_]{1,32})$/,
 gestio:/^(?:gestio_dev|gestio_test_rebuild_[a-z0-9_]{1,32})$/
};
const allowedEmptySource=new Map([
 ['web.estat','LEGACY_ADMIN_STATE_OWNED_BY_GESTIO'],
 ['web.fact_rels','WEB_SIF_PROJECTION_RECONCILE_UUID_NO_HISTORICAL_COPY']
]);
const runtimeExcluded=new Set(['web_sif_integration_outbox','web_sif_resource_link']);
const sha=/^[a-f0-9]{64}$/i;
function validateScope(scope,expected,kind,required=true){
 if(!scope){
  if(!required)return;
  throw Error('MISSING_SOURCE_SCOPE:'+kind);
 }
 if(!sourceName[kind].test(scope.schema)||!sha.test(scope.sha))
  throw Error('INVALID_SOURCE_SCHEMA_OR_SHA:'+kind);
 for(const key of ['columns','indexes','tables','triggers','fks']){
  const rows=scope[key];
  if(!Array.isArray(rows)||(!['triggers','fks'].includes(key)&&rows.length===0))
   throw Error('MISSING_METADATA:'+kind+'.'+key);
  if(rows.some(row=>row.TABLE_SCHEMA!==scope.schema))
   throw Error('WRONG_EXPORT_SCHEMA:'+kind+'.'+key);
 }
 return scope;
}
function validateTarget(target,kind){
 if(!target||!targetName[kind].test(target.schema))throw Error('INVALID_TARGET:'+kind);
 for(const key of ['columns','indexes','tables','triggers','fks']){
  if(!Array.isArray(target[key])||(!['triggers','fks'].includes(key)&&!target[key].length))
   throw Error('MISSING_TARGET_EXPORT:'+kind+'.'+key);
  if(target[key].some(row=>row.TABLE_SCHEMA!==target.schema))
   throw Error('WRONG_TARGET_EXPORT:'+kind+'.'+key);
 }
 return target;
}
function names(rows,role){
 const out=new Map();
 for(const row of rows){
  if(!row.TABLE_NAME||out.has(row.TABLE_NAME))
   throw Error('INVALID_OR_DUPLICATE_TABLE_METADATA:'+role);
  out.set(row.TABLE_NAME,row);
 }
 return out;
}
function config(opts,manifest){
 if(!/^[a-f0-9]{40}$/i.test(opts.baselineSha||''))throw Error('UNPINNED_MAIN_SHA');
 if(!manifest||manifest.source_tables_expected!==81
  ||manifest.target_schemas?.web_dev?.length!==65
  ||manifest.target_schemas?.gestio_dev?.length!==14
  ||manifest.staging?.source_table!=='facts_rels'
  ||manifest.staging?.target_table!=='legacy_facts_rels_snapshot')
  throw Error('LEGACY_MANIFEST_VERSION_CHANGED');
 const web=manifest.target_schemas.web_dev;
 const gestio=manifest.target_schemas.gestio_dev;
 if(new Set(web).size!==web.length||new Set(gestio).size!==gestio.length
  ||!web.includes('web_sif_integration_outbox')
  ||!web.includes('web_sif_resource_link'))
  throw Error('UNSAFE_MANIFEST_SOURCE');
 if(opts.allowEncodingChange!==true&&opts.allowEncodingChange!==false)
  throw Error('ENCODING_REVIEW_REQUIRED_EXPLICIT_BOOLEAN');
}
function plan(opts,data,manifest){
 config(opts,manifest);
 const sources={
  web:validateScope(data.sources?.web,opts,'web'),
  gestio:validateScope(data.sources?.gestio,opts,'gestio'),
  links:validateScope(data.sources?.links,opts,'links',false)
 };
 const targets={
  web:validateTarget(data.targets?.web,'web'),
  gestio:validateTarget(data.targets?.gestio,'gestio')
 };
 const targetTables={web:names(targets.web.tables,'web'),gestio:names(targets.gestio.tables,'gestio')};
 const sourceTables={};
 for(const [k,source] of Object.entries(sources))
  if(source)sourceTables[k]=names(source.tables,k);
 const jobs=[];
 for(const table of manifest.target_schemas.web_dev)
  jobs.push({table,sourceKind:'web',targetKind:'web',to:table,
    kind:runtimeExcluded.has(table)?'EXCLUDED_RUNTIME_BRIDGE':'SOURCE_COPY'});
 for(const table of manifest.target_schemas.gestio_dev)
  jobs.push({table,sourceKind:'gestio',targetKind:'gestio',to:table,kind:'SOURCE_COPY'});
 jobs.push({table:'facts_rels',sourceKind:'links',targetKind:'gestio',
  to:'legacy_facts_rels_snapshot',kind:'REVIEWED_LINK_STAGING'});
 if(jobs.length!==80)throw Error('MAPPING_COUNT_DRIFT');
 const compiled=[],blocked=[],excluded=[],coverage=[],handledSource=new Set(),handledTarget=new Set();
 const shaVariables={web:'@PRISMA_WEB_SOURCE_DUMP_SHA256',
  gestio:'@PRISMA_GESTIO_SOURCE_DUMP_SHA256',
  links:'@PRISMA_LEGACY_SOURCE_DUMP_SHA256'};
 for(const j of jobs){
  const src=sources[j.sourceKind],dst=targets[j.targetKind];
  const targetId=dst.schema+'.'+j.to;
  if(handledTarget.has(targetId))throw Error('DUPLICATE_TARGET_MAPPING:'+targetId);
  handledTarget.add(targetId);
  if(src)handledSource.add(j.sourceKind+'.'+j.table);
  if(j.kind==='EXCLUDED_RUNTIME_BRIDGE'){
   excluded.push({source:(src?.schema||'UNKNOWN')+'.'+j.table,target:targetId,
    reason:'RUNTIME_COMMAND_OR_PROJECTION_MUST_BE_RECONCILED_WITH_LIVE_SIF'});
   coverage.push({table:targetId,action:'RECONCILE_RUNTIME_BRIDGE_NOT_COPIED'});
   continue;
  }
  const errors=[];
  if(!src||!sourceTables[j.sourceKind]?.has(j.table))
   errors.push('SOURCE_TABLE_NOT_PROVEN');
  if(!targetTables[j.targetKind]?.has(j.to))errors.push('TARGET_TABLE_NOT_PROVEN');
  if(src&&sourceTables[j.sourceKind]?.get(j.table)?.ENGINE!=='InnoDB')errors.push('SOURCE_NOT_INNODB');
  if(targetTables[j.targetKind]?.get(j.to)?.ENGINE!=='InnoDB')errors.push('TARGET_NOT_INNODB');
  if(src?.triggers?.some(row=>row.EVENT_OBJECT_TABLE===j.table))errors.push('SOURCE_HAS_TRIGGERS');
  if(dst.triggers.some(row=>row.EVENT_OBJECT_TABLE===j.to))errors.push('TARGET_HAS_TRIGGERS');
  if(errors.length){
   blocked.push({source:(src?.schema||'UNPROVEN')+'.'+j.table,
    target:targetId,codes:errors});
   coverage.push({table:targetId,action:'BLOCKED_SOURCE_OR_TARGET',issues:errors});
   continue;
  }
  try{
   const result=planner.compile({
    stageDb:src.schema,from:j.table,to:j.to,targetDb:dst.schema,
    sourceDumpSha:src.sha,baselineSha:opts.baselineSha,
    sourceShaVariable:shaVariables[j.sourceKind],
    sourceColumns:src.columns,sourceIndexes:src.indexes,
    targetColumns:dst.columns,targetIndexes:dst.indexes,
    allowEncodingChange:opts.allowEncodingChange
   });
   compiled.push(result);
   coverage.push({table:targetId,action:'GUARDED_COPY_FROM_REVIEWED_SNAPSHOT',
    source:src.schema+'.'+j.table,source_sha256:src.sha});
  }catch(err){
   blocked.push({source:src.schema+'.'+j.table,target:targetId,codes:[String(err.message)]});
   coverage.push({table:targetId,action:'BLOCKED_SCHEMA_CONFLICT'});
  }
 }
 const extraSource=[];
 for(const [kind,src] of Object.entries(sources)){
  if(!src)continue;
  for(const table of sourceTables[kind].keys()){
   if(handledSource.has(kind+'.'+table))continue;
   const allowed=allowedEmptySource.get(kind+'.'+table);
   if(!allowed)extraSource.push({source:src.schema+'.'+table,
    code:'SOURCE_TABLE_WITHOUT_EXPLICIT_COPY_OR_EXCLUSION_POLICY'});
   else coverage.push({table:src.schema+'.'+table,action:allowed});
  }
 }
 blocked.push(...extraSource);
 // Include ALL physically present destination tables, including new schema
 // tables that did not exist in October. Their data is never invented.
 for(const [kind,dst] of Object.entries(targets)){
  for(const [table,meta] of targetTables[kind]){
   const qualified=dst.schema+'.'+table;
   if(handledTarget.has(qualified))continue;
   coverage.push({table:qualified,
    action:kind==='web'&&table==='fact_rels'
      ?'WEB_SIF_PROJECTION_RECONCILE_WITH_SIF_UUID'
      :'TARGET_NATIVE_TABLE_DATA_POLICY_REQUIRES_PHYSICAL_REVIEW',
    engine:meta.ENGINE});
  }
 }
 const ordered=fkPlanner.planForeignKeys({
  scripts:compiled,target_web_schema:targets.web.schema,
  target_gestio_schema:targets.gestio.schema
 },{stageForeignKeys:sources.web.fks,
  webForeignKeys:targets.web.fks,gestioForeignKeys:targets.gestio.fks});
 blocked.push(...ordered.blockers.map(x=>({source:x.source,codes:[x.code]})));
 const scripts=ordered.scripts;
 const scriptDescriptors=scripts.map(({sql,...item},i)=>({...item,application_order:i+1}));
 return {
  status:blocked.length?'BLOCKED_NO_COMPLETE_BUILD':'PREPARED_NOT_APPLIED',
  code_sha:opts.baselineSha,legacy_manifest_sources:jobs.length,
  target_table_inventory_count:targets.web.tables.length+targets.gestio.tables.length,
  source_table_inventory_count:Object.values(sources).filter(Boolean)
   .reduce((n,s)=>n+s.tables.length,0),
  compiled_data_scripts:scripts.length,excluded_runtime_sources:excluded,
  blockers:blocked,coverage,foreign_key_edges:ordered.foreign_key_edges,
  source_snapshots:Object.fromEntries(Object.entries(sources).filter(([,v])=>v)
   .map(([k,v])=>[k,{schema:v.schema,sha256:v.sha}])),
  targets:{web:targets.web.schema,gestio:targets.gestio.schema},
  scripts:scriptDescriptors,sql:scripts.map(s=>({filename:s.filename,content:s.sql}))
 };
}
module.exports={plan,config,validateScope,validateTarget};
