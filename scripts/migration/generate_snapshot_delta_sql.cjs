'use strict';

// Produce an exact, deterministic per-table INSERT-only SQL package from
// metadata exports of a separately restored 13/10 source snapshot.
//
// Local usage (outside webroot and Git):
// node scripts/migration/generate_snapshot_delta_sql.cjs \
// --stage-db=web_snapshot_20261013_reviewed \
// --source-sha256=<verified-64hex> \
// --baseline-sha=<pinned-40hex> \
// --stage-columns=/private/stage_columns.csv \
// --stage-indexes=/private/stage_primary_indexes.csv \
// --web-columns=/private/web_columns.csv \
// --web-indexes=/private/web_primary_indexes.csv \
// --gestio-columns=/private/gestio_columns.csv \
// --gestio-indexes=/private/gestio_primary_indexes.csv \
// --output-dir=/private/delta_20261028
//
// No DB connections, no personal row data, no SQL execution. The generated
// scripts require separate operator approval and must run only after verifying
// same-server access, InnoDB, privileges, charset and stopped writers.
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const {parseCSVWithHeader}=require('./compare_model_to_physical.cjs');
const planner=require('./snapshot_delta_planner.cjs');
const fkPlanner=require('./snapshot_delta_fk_planner.cjs');
const ROOT=path.resolve(__dirname,'../..');
const legacyManifestPath=path.join(__dirname,'web_prod_to_dev_tables_2026-10-11.json');
const FIELDS=['TABLE_SCHEMA','TABLE_NAME','COLUMN_NAME','COLUMN_TYPE','IS_NULLABLE',
 'COLUMN_DEFAULT','EXTRA','CHARACTER_SET_NAME','COLLATION_NAME','DATA_TYPE'];
const TABLES=['TABLE_SCHEMA','TABLE_NAME','ENGINE','TABLE_COLLATION'];
const TRIGGERS=['TABLE_SCHEMA','TRIGGER_NAME','EVENT_OBJECT_TABLE','EVENT_MANIPULATION','ACTION_STATEMENT'];
const INDEXES=['TABLE_SCHEMA','TABLE_NAME','INDEX_NAME','NON_UNIQUE','SEQ_IN_INDEX','COLUMN_NAME','SUB_PART'];
const FKS=['TABLE_SCHEMA','TABLE_NAME','CONSTRAINT_NAME','COLUMN_NAME','REFERENCED_TABLE_SCHEMA',
 'REFERENCED_TABLE_NAME','REFERENCED_COLUMN_NAME','ORDINAL_POSITION'];
function readExport(file,header,allowEmpty=false){
 const raw=fs.readFileSync(file,'utf8');
 const csv=parseCSVWithHeader(raw);
 for(const col of header)if(!csv.header.includes(col))
   throw Error('EXPORT_HEADER_MISSING:'+col);
 if(!allowEmpty&&!csv.rows.length)throw Error('EMPTY_EXPORT_NOT_PROOF_OF_A_READY_SCHEMA');
 return csv.rows;
}
function verifyExportSchema(rows,expected,kind) {
 if(!Array.isArray(rows)||rows.some(row=>row.TABLE_SCHEMA!==expected))
   throw Error('EXPORT_SCHEMA_MISMATCH:'+kind+':expected='+expected);
}
function optionsFromArgs(args){
 const opts={};
 for(const arg of args) {
  const m=/^--([a-z0-9-]+)=(.+)$/.exec(arg);
  if(!m||!(new Set(['stage-db','source-sha256','baseline-sha','stage-columns',
    'stage-indexes','web-columns','web-indexes','gestio-columns','gestio-indexes',
    'output-dir','mode','encoding-reviewed','web-dest','gestio-dest',
    'stage-tables','web-tables','gestio-tables',
    'stage-triggers','web-triggers','gestio-triggers',
    'stage-fks','web-fks','gestio-fks'])).has(m[1])||m[1] in opts)
    throw Error('UNSUPPORTED_ARGUMENT');
  opts[m[1]]=m[2];
 }
 const must=['stage-db','source-sha256','baseline-sha','stage-columns',
  'stage-indexes','web-columns','web-indexes','gestio-columns','gestio-indexes',
  'stage-tables','web-tables','gestio-tables',
  'stage-triggers','web-triggers','gestio-triggers',
  'stage-fks','web-fks','gestio-fks'];
 for(const name of must)if(!opts[name])throw Error('MISSING_ARGUMENT:'+name);
 if(opts.mode&& !['plan','build'].includes(opts.mode))throw Error('INVALID_MODE');
 if((opts.mode||'plan')==='build'&&!opts['output-dir'])
  throw Error('OUTPUT_DIR_REQUIRED_FOR_BUILD');
 if(opts['encoding-reviewed']&&!['YES','NO'].includes(opts['encoding-reviewed']))
  throw Error('INVALID_ENCODING_REVIEW_FLAG');
 const webDest=opts['web-dest']||'web_dev';
 const gestioDest=opts['gestio-dest']||'gestio_dev';
 if(!/^(?:web_dev|web_test_rebuild_[a-z0-9_]{1,32})$/.test(webDest)
   ||!/^(?:gestio_dev|gestio_test_rebuild_[a-z0-9_]{1,32})$/.test(gestioDest))
   throw Error('TARGET_SCHEMA_MUST_BE_DEV_OR_ISOLATED_TEST');
 return opts;
}
function compilePackage(opts, data, manifest){
 const webDest=opts['web-dest']||'web_dev';
 const gestioDest=opts['gestio-dest']||'gestio_dev';
 if(!/^(?:web_dev|web_test_rebuild_[a-z0-9_]{1,32})$/.test(webDest)
   ||!/^(?:gestio_dev|gestio_test_rebuild_[a-z0-9_]{1,32})$/.test(gestioDest))
   throw Error('TARGET_SCHEMA_MUST_BE_DEV_OR_ISOLATED_TEST');
 const {target_schemas,staging}=manifest;
 if(manifest.source_tables_expected!==81
   ||target_schemas.web_dev.length!==65
   ||target_schemas.gestio_dev.length!==14
   ||staging.source_table!=='facts_rels'
   ||staging.target_table!=='legacy_facts_rels_snapshot'
   ||staging.target_schema!=='gestio_dev')throw Error('LEGACY_TABLE_MANIFEST_CHANGED');
 // No web.fact_rels: it is a SIF projection, not a legacy source table.
 if(target_schemas.web_dev.includes('fact_rels')
   ||target_schemas.gestio_dev.includes('factures')===false)
   throw Error('UNSAFE_SOURCE_TARGET_MANIFEST');
 const entries=[];
 for(const table of target_schemas.web_dev)entries.push({
  from:table,to:table,targetDb:'web_dev'});
 for(const table of target_schemas.gestio_dev)entries.push({
  from:table,to:table,targetDb:'gestio_dev'});
 entries.push({from:'facts_rels',to:'legacy_facts_rels_snapshot',targetDb:'gestio_dev'});
 if(entries.length!==80)throw Error('SOURCE_TABLE_COUNT_UNEXPECTED');
 // Durable runtime outboxes are not historical source-of-truth.
 // Replaying a production outbox/resource link can trigger stale side effects
 // when DEV workers are enabled; these two need separate SIF reconciliation.
 const runtimeExcluded=new Set(['web_sif_integration_outbox','web_sif_resource_link']);
 const exclusions=entries.filter(e=>runtimeExcluded.has(e.from)).map(e=>({
   source:e.from,target:e.targetDb+'.'+e.to,
   reason:'RUNTIME_SIF_OUTBOX_OR_LINK_REQUIRES_SEPARATE_RECONCILIATION'
 }));
 const compiled=[];
 const failed=[];
 for(const e of entries) {
   if(runtimeExcluded.has(e.from))continue;
   try {
    compiled.push(planner.compile({
     stageDb:opts['stage-db'],from:e.from,to:e.to,
     targetDb:e.targetDb==='web_dev'?(opts['web-dest']||'web_dev'):(opts['gestio-dest']||'gestio_dev'),
     sourceDumpSha:opts['source-sha256'],baselineSha:opts['baseline-sha'],
     sourceColumns:data.stageColumns,sourceIndexes:data.stageIndexes,
     targetColumns:e.targetDb==='web_dev'?data.webColumns:data.gestioColumns,
     targetIndexes:e.targetDb==='web_dev'?data.webIndexes:data.gestioIndexes,
     allowEncodingChange:opts['encoding-reviewed']==='YES'
    }));
   } catch(error) {
     failed.push({source:e.from,target:e.targetDb+'.'+e.to,
      code:String(error.message||error)});
   }
 }
 return {baseline_main_sha:opts['baseline-sha'],
  source_dump_sha256:opts['source-sha256'],stage_schema:opts['stage-db'],
  target_web_schema:opts['web-dest']||'web_dev',
  target_gestio_schema:opts['gestio-dest']||'gestio_dev',
  dry_run_only:true,database_queried:false,source_rows_read:false,
  script_execution_authorized:false,category:'WEB_GESTIO_LEGACY_DATA_DELTA',
  table_sources:entries.length,compiled_tables:compiled.length,
  runtime_excluded_tables:exclusions,table_blockers:failed.length,
  approved_encoding_conversion:opts['encoding-reviewed']==='YES',
  scripts:compiled,blockers:failed};
}
function verifyStorageAndTriggers(pkg,data) {
 const issues=[];
 const byName=(rows,label)=> {
  const o=new Map();
  for(const row of rows){
   if(o.has(row.TABLE_NAME))throw Error('DUPLICATE_ENGINE_METADATA:'+label+'.'+row.TABLE_NAME);
   o.set(row.TABLE_NAME,row);
  }
  return o;
 };
 const source=byName(data.stageTables,'stage');
 const web=byName(data.webTables,'web');
 const gestio=byName(data.gestioTables,'gestio');
 const triggerKey=(rows)=>new Set(rows.map(x=>x.EVENT_OBJECT_TABLE));
 const forbiddenStage=triggerKey(data.stageTriggers);
 const forbiddenWeb=triggerKey(data.webTriggers);
 const forbiddenGestio=triggerKey(data.gestioTriggers);
 for(const item of pkg.scripts) {
  const sourceTable=item.source.split('.')[1];
  const targetTable=item.target.split('.')[1];
  const destIsWeb=item.target.startsWith(pkg.target_web_schema+'.');
  const target=destIsWeb?web:gestio;
  const targetTriggers=destIsWeb?forbiddenWeb:forbiddenGestio;
  if(source.get(sourceTable)?.ENGINE!=='InnoDB')
   issues.push({table:sourceTable,code:'SOURCE_NOT_INNODB_OR_ABSENT'});
  if(target.get(targetTable)?.ENGINE!=='InnoDB')
   issues.push({table:targetTable,code:'TARGET_NOT_INNODB_OR_ABSENT'});
  if(targetTriggers.has(targetTable))
   issues.push({table:targetTable,code:'TARGET_TRIGGER_PRESENT_REVIEW'});
  if(forbiddenStage.has(sourceTable))
   issues.push({table:sourceTable,code:'SOURCE_TRIGGER_PRESENT_REVIEW'});
 }
 return issues;
}
function run(opts) {
 const data={
  stageColumns:readExport(opts['stage-columns'],FIELDS),
  stageIndexes:readExport(opts['stage-indexes'],INDEXES),
  webColumns:readExport(opts['web-columns'],FIELDS),
  webIndexes:readExport(opts['web-indexes'],INDEXES),
  gestioColumns:readExport(opts['gestio-columns'],FIELDS),
  gestioIndexes:readExport(opts['gestio-indexes'],INDEXES),
  stageTables:readExport(opts['stage-tables'],TABLES),
  webTables:readExport(opts['web-tables'],TABLES),
  gestioTables:readExport(opts['gestio-tables'],TABLES),
  stageTriggers:readExport(opts['stage-triggers'],TRIGGERS,true),
  webTriggers:readExport(opts['web-triggers'],TRIGGERS,true),
  gestioTriggers:readExport(opts['gestio-triggers'],TRIGGERS,true),
  stageForeignKeys:readExport(opts['stage-fks'],FKS,true),
  webForeignKeys:readExport(opts['web-fks'],FKS,true),
  gestioForeignKeys:readExport(opts['gestio-fks'],FKS,true)
 };
 const destinations={web:opts['web-dest']||'web_dev',
  gestio:opts['gestio-dest']||'gestio_dev'};
 const scopes=[
  ['stage',opts['stage-db'],['stageColumns','stageIndexes','stageTables',
    'stageTriggers','stageForeignKeys']],
  ['web',destinations.web,['webColumns','webIndexes','webTables',
    'webTriggers','webForeignKeys']],
  ['gestio',destinations.gestio,['gestioColumns','gestioIndexes',
    'gestioTables','gestioTriggers','gestioForeignKeys']]
 ];
 for(const [label,schema,keys] of scopes)
  for(const key of keys)verifyExportSchema(data[key],schema,label+'.'+key);
 const manifest=JSON.parse(fs.readFileSync(legacyManifestPath,'utf8'));
 const result=compilePackage(opts,data,manifest);
 const unsafe=verifyStorageAndTriggers(result,data);
 result.blockers.push(...unsafe.map(x=>({source:x.table,code:x.code})));
 const fkPlan=fkPlanner.planForeignKeys(result,data);
 result.scripts=fkPlan.scripts;
 result.blockers.push(...fkPlan.blockers);
 result.foreign_key_edges=fkPlan.foreign_key_edges;
 result.snapshot_fk_rows=fkPlan.snapshot_fk_rows;
 result.table_blockers=result.blockers.length;
 const {scripts,...report}=result;
 report.scripts=scripts.map(({sql,...meta},i)=>({...meta,application_order:i+1}));
 report.status=result.table_blockers===0?'ALL_TABLES_COMPILED_NOT_EXECUTED':
  'BLOCKED_SCHEMA_REVIEW_REQUIRED';
 if((opts.mode||'plan')==='build'){
  if(result.blockers.length)throw Error('REFUSE_PARTIAL_BUILD_WITH_BLOCKERS:'+JSON.stringify(result.blockers));
  const output=path.resolve(opts['output-dir']);
  if(output===ROOT||output.startsWith(ROOT+path.sep))
    throw Error('NO_OUTPUT_INSIDE_REPOSITORY');
  if(fs.existsSync(output))throw Error('OUTPUT_DIR_MUST_BE_NEW_AND_EMPTY');
  fs.mkdirSync(output,{recursive:false});
  for(const item of scripts){
    fs.writeFileSync(path.join(output,item.filename),item.sql,{flag:'wx',mode:0o600});
  }
  fs.writeFileSync(path.join(output,'delta_manifest.json'),
    JSON.stringify(report,null,2)+'\n',{flag:'wx',mode:0o600});
 }
 return report;
}
if(require.main===module){
 try{
  const result=run(optionsFromArgs(process.argv.slice(2)));
  console.log(JSON.stringify(result,null,2));
  if(result.table_blockers)process.exitCode=2;
 }catch(e){
  console.error(JSON.stringify({ok:false,error:String(e.message||e)}));
  process.exitCode=2;
 }
}
module.exports={optionsFromArgs,readExport,verifyExportSchema,compilePackage,verifyStorageAndTriggers,run};
