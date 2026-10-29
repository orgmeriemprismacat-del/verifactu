'use strict';
/**
 * Generate WEB/GESTIO/INTRA non-fiscal INSERT-only SQL DIRECTLY from
 * independent, hash-verified legacy snapshots and 25 information_schema CSVs.
 * No intermediate V3 ZIP, DB connection, DDL, or SIF writes.
 */
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {load}=require('./build_verified_four_db_package_20261029.cjs');
const {plan}=require('./plan_verified_four_db_20261029.cjs');
const POLICY=require('./2026_10_29_nonfiscal_partition_manifest.json');
const ROOT=path.resolve(__dirname,'../..');
const CATEGORIES=['nonfiscal_core','business_review','access_review','engine_review','excluded_uc011'];
const SPECIAL={
 business_review:['@PRISMA_COMMERCIAL_SNAPSHOT_REVIEW_APPROVED','APPROVE_LEGACY_COMMERCIAL_SNAPSHOT_ONLY'],
 access_review:['@PRISMA_ACL_OR_CREDENTIAL_REVIEW_APPROVED','APPROVE_REVIEWED_IDENTITY_COPY_ONLY'],
 engine_review:['@PRISMA_ENGINE_CONVERSION_REVIEW_APPROVED','APPROVE_GESTIO_DEV_ESTAT_INNODB']
};
function classify(target){
 if(POLICY.excluded_uc011.includes(target))return 'excluded_uc011';
 for(const kind of ['business_review','access_review','engine_review']){
  if(POLICY[kind].includes(target))return kind;
 }
 return 'nonfiscal_core';
}
function guardedSql(script,category){
 if(category==='excluded_uc011')throw Error('UC011_DATA_EXCLUDED');
 if(!['nonfiscal_core','business_review','access_review','engine_review'].includes(category))
  throw Error('UNKNOWN_MIGRATION_CATEGORY');
 const source=script.sql;
 const marker=" AND FIND_IN_SET('STRICT_ALL_TABLES', @@SESSION.sql_mode) > 0";
 if(source.split(marker).length!==2)throw Error('SQL_STRICT_SESSION_MARKER_NOT_UNIQUE');
 for(const forbidden of [/^\s*(?:DELETE|UPDATE|DROP|TRUNCATE|GRANT|REPLACE)\s/mi,
  /^\s*(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM)\s+\x60?(?:sif_dev|factures|sif_pre)\x60?\s*\./mi])
  if(forbidden.test(source))throw Error('UNSAFE_FISCAL_OR_DESTRUCTIVE_SQL');
 const additional=[
  " AND @PRISMA_NONFISCAL_SCOPE_APPROVED = 'APPROVE_REVIEWED_NONFISCAL_DEV_ONLY'"
 ];
 if(SPECIAL[category]){
  const [name,token]=SPECIAL[category];
  additional.push(" AND "+name+" = '"+token+"'");
 }
 const sql="-- NONFISCAL_REVIEW_CATEGORY: "+category+"; PREPARED, NOT APPLIED\n"+
  source.replace(marker,additional.join('\n')+'\n'+marker);
 if(sql.split('@PRISMA_NONFISCAL_SCOPE_APPROVED').length!==2)
  throw Error('NONFISCAL_GUARD_NOT_UNIQUE');
 return sql;
}
function checkPath(destination){
 const out=path.resolve(destination||'');
 if(!destination||out===ROOT||out.startsWith(ROOT+path.sep))
  throw Error('OUTPUT_DIRECTORY_MUST_BE_NEW_OUTSIDE_GIT');
 if(fs.existsSync(out))throw Error('OUTPUT_ALREADY_EXISTS');
 return out;
}
function parse(argv){
 const opts={};
 for(const a of argv){
  const m=/^--(input|mode|output-dir)=(.+)$/.exec(a);
  if(!m||Object.hasOwn(opts,m[1]))throw Error('INVALID_OR_DUPLICATE_ARGUMENT');
  opts[m[1]]=m[2];
 }
 if(!opts.input||!['plan','build'].includes(opts.mode)||
  argv.length!==(opts.mode==='plan'?2:3))
  throw Error('USAGE_INPUT_MODE_OUTPUT_DIR');
 if(opts.mode==='build')checkPath(opts['output-dir']);
 return opts;
}
function analyze(full){
 const scripts=full.scripts||[];
 const categories=Object.fromEntries(CATEGORIES.map(k=>[k,0]));
 const seen=new Set(),rows=[],outputs=[];
 for(const script of scripts){
  const target=script.target;
  if(typeof target!=='string'||seen.has(target))throw Error('DUPLICATE_OR_UNKNOWN_TARGET');
  seen.add(target);
  const category=classify(target);
  categories[category]++;
  if(category==='excluded_uc011'){
   rows.push({target,category,reason:'UC011_INDEPENDENT_NO_DATA_REPLAY'});
   continue;
  }
  const sql=guardedSql(script,category);
  const filename=String(outputs.length+1).padStart(3,'0')+'_'+script.filename;
  if(!/^[0-9]{3}_(web_dev|gestio_dev|intra_dev)_[A-Za-z_][A-Za-z0-9_]*\.sql$/.test(filename))
   throw Error('INVALID_GENERATED_SQL_FILENAME');
  const sha256=crypto.createHash('sha256').update(sql).digest('hex');
  rows.push({target,category,filename,sha256,source:script.source,
   expected_source_rows:script.expected_source_rows,needs_mysql8_review:true});
  outputs.push({filename,category,sql,sha256});
 }
 return {categories,rows,outputs};
}
async function run(argv){
 const cli=parse(argv);
 const {data,opts}=await load(cli.input);
 const complete=plan(data,opts);
 const prepared=analyze(complete);
 // A physical blocker forbids a partial output package.
 const missing=complete.physical_errors||[];
 const expected=POLICY.allowed_categories;
 const countsConform=Object.entries(expected).every(([k,n])=>prepared.categories[k]===n);
 const state=missing.length===0&&countsConform&&prepared.outputs.length===84
  ?'READY_FOR_PRIVATE_MYSQL_REVIEW_NOT_APPLIED':'BLOCKED_NO_PARTIAL_PACKAGE';
 const report={status:state,source_main_sha:opts.baselineSha,
  source_verified_from_original_dumps:true,physical_blockers:missing,
  expected_sources:88,compiled_sources:complete.compiled,
  categories:prepared.categories,outputs:prepared.rows,
  no_mysql_connections:true,no_uc011_sql:true,no_automatic_permissions:true,
  approved_for_execution:false,assertion:'NOT A MYSQL INTEGRATION TEST'};
 if(cli.mode==='build'){
  if(state!=='READY_FOR_PRIVATE_MYSQL_REVIEW_NOT_APPLIED')
   throw Error('NO_PARTIAL_NONFISCAL_BUILD:'+JSON.stringify(missing));
  const out=checkPath(cli['output-dir']);
  fs.mkdirSync(out,{mode:0o700});
  for(const item of prepared.outputs){
   const categoryDir=path.join(out,item.category);
   fs.mkdirSync(categoryDir,{recursive:true,mode:0o700});
   fs.writeFileSync(path.join(categoryDir,item.filename),item.sql,
    {flag:'wx',mode:0o600});
  }
  fs.writeFileSync(path.join(out,'manifest.json'),
   JSON.stringify(report,null,2)+'\n',{flag:'wx',mode:0o600});
 }
 return report;
}
if(require.main===module){
 run(process.argv.slice(2)).then(out=>{console.log(JSON.stringify(out,null,2));
  if(out.physical_blockers.length)process.exitCode=2;
 }).catch(e=>{console.error(JSON.stringify({ok:false,error:String(e.message)}));process.exitCode=2;});
}
module.exports={classify,guardedSql,analyze,parse,run};
