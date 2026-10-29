'use strict';
// Build a replay PLAN (default) from 25 private phpMyAdmin CSV exports and two
// independently hashed frozen SQL dumps. Never connects to MySQL or writes PII
// in the repository. No SIF fiscal or runtime outbox replay.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {readExport}=require('./generate_snapshot_delta_sql.cjs');
const {plan}=require('./plan_verified_four_db_20261029.cjs');
const {countRows}=require('./count_phpmyadmin_rows_20261029.cjs');
const ROOT=path.resolve(__dirname,'../..');
const COLUMN=['TABLE_SCHEMA','TABLE_NAME','COLUMN_NAME','COLUMN_TYPE','IS_NULLABLE',
 'COLUMN_DEFAULT','EXTRA','CHARACTER_SET_NAME','COLLATION_NAME','DATA_TYPE'];
const INDEX=['TABLE_SCHEMA','TABLE_NAME','INDEX_NAME','NON_UNIQUE','SEQ_IN_INDEX',
 'COLUMN_NAME','SUB_PART'];
const TABLE=['TABLE_SCHEMA','TABLE_NAME','ENGINE','TABLE_COLLATION'];
const TRIGGER=['TABLE_SCHEMA','TRIGGER_NAME','EVENT_OBJECT_TABLE',
 'EVENT_MANIPULATION','ACTION_STATEMENT'];
const FK=['TABLE_SCHEMA','TABLE_NAME','CONSTRAINT_NAME','COLUMN_NAME',
 'REFERENCED_TABLE_SCHEMA','REFERENCED_TABLE_NAME','REFERENCED_COLUMN_NAME','ORDINAL_POSITION'];
const TYPES={columns:COLUMN,indexes:INDEX,tables:TABLE,triggers:TRIGGER,fks:FK};
const SHA=/^[a-f0-9]{64}$/i,MAIN=/^[a-f0-9]{40}$/i;
function privatePath(file){
 if(typeof file!=='string'||!file.trim())throw Error('MISSING_PRIVATE_FILE_PATH');
 const p=path.resolve(file);
 if(p===ROOT||p.startsWith(ROOT+path.sep))throw Error('PRIVATE_FILE_INSIDE_GIT_REFUSED');
 if(!fs.statSync(p).isFile())throw Error('NOT_A_REGULAR_PRIVATE_FILE');
 return p;
}
async function fileSha(file){
 const h=crypto.createHash('sha256');
 for await(const chunk of fs.createReadStream(privatePath(file)))h.update(chunk);
 return h.digest('hex');
}
function options(args){
 const result={};
 for(const item of args){
  const m=/^--(input|output-dir|mode)=(.+)$/.exec(item);
  if(!m||Object.hasOwn(result,m[1]))throw Error('UNRECOGNIZED_ARGUMENT');
  result[m[1]]=m[2];
 }
 if(!result.input||!['plan','build'].includes(result.mode)
  ||(result.mode==='build'&&!result['output-dir']))
  throw Error('USAGE: --input=/private/metadata.json --mode=plan|build [--output-dir=/private/new]');
 return result;
}
function parseScope(spec,source){
 if(!spec||typeof spec.schema!=='string'||!spec.exports)
  throw Error('INVALID_CSV_SCOPE');
 const rows={schema:spec.schema};
 for(const [key,head] of Object.entries(TYPES)){
  const file=spec.exports[key];
  rows[key]=readExport(privatePath(file),head,key==='triggers'||key==='fks');
 }
 if(source){
  if(!SHA.test(spec.sha256||''))throw Error('INVALID_SOURCE_DUMP_SHA');
  rows.sha256=spec.sha256;
 }
 return rows;
}
async function load(input){
 const src=JSON.parse(fs.readFileSync(privatePath(input),'utf8'));
 if(src.format!=='PRISMA_4BD_FROZEN_20261029_V1'
  ||!MAIN.test(src.main_sha||'')
  ||typeof src.encoding_reviewed!=='boolean')
  throw Error('INVALID_METADATA_CONTRACT');
 const data={sources:{},targets:{}};
 for(const name of ['gestio','intranet']){
  const block=src.sources?.[name];
  if(!block?.dump_file)throw Error('MISSING_ORIGINAL_DUMP:'+name);
  data.sources[name]=parseScope(block,true);
  const digest=await fileSha(block.dump_file);
  if(digest.toLowerCase()!==data.sources[name].sha256.toLowerCase())
   throw Error('ORIGINAL_DUMP_SHA_MISMATCH:'+name);
  // Pin the per-table census to the same immutable dump bytes. A second
  // digest after streaming refuses a source modified during planning.
  data.sources[name].rowCounts=await countRows(privatePath(block.dump_file));
  if(await fileSha(block.dump_file)!==digest)
   throw Error('SOURCE_CHANGED_DURING_ROW_CENSUS:'+name);
 }
 for(const name of ['web','gestio','intra'])
  data.targets[name]=parseScope(src.targets?.[name],false);
 return {data,opts:{baselineSha:src.main_sha,
  encodingReviewed:src.encoding_reviewed}};
}
async function run(args){
 const cli=options(args);
 const {data,opts}=await load(cli.input);
 const pkg=plan(data,opts);
 const {scripts,...report}=pkg;
 report.status=pkg.status;
 report.no_mysql_connection=true;
 report.not_executed=true;
 report.private_snapshot_hashes_independently_checked=true;
 report.code_baseline_sha=opts.baselineSha;
 report.source_rowcounts_pinned=true;
 report.scripts=scripts.map(({sql,...meta},index)=>({...meta,application_order:index+1}));
 if(cli.mode==='build'){
  if(pkg.physical_errors.length)
   throw Error('REFUSE_PARTIAL_PACKAGE_WITH_BLOCKERS:'+JSON.stringify(pkg.physical_errors));
  const output=path.resolve(cli['output-dir']);
  if(output===ROOT||output.startsWith(ROOT+path.sep))
   throw Error('OUTPUT_INSIDE_GIT_REFUSED');
  if(fs.existsSync(output))throw Error('OUTPUT_MUST_BE_NEW');
  fs.mkdirSync(output,{mode:0o700});
  for(let index=0;index<scripts.length;index++){
   const item=scripts[index];
   const filename=String(index+1).padStart(3,'0')+'_'+item.filename;
   fs.writeFileSync(path.join(output,filename),item.sql,{flag:'wx',mode:0o600});
   report.scripts[index].filename=filename;
  }
  fs.writeFileSync(path.join(output,'verified_four_db_manifest.json'),
   JSON.stringify(report,null,2)+'\n',{flag:'wx',mode:0o600});
 }
 return report;
}
if(require.main===module){
 run(process.argv.slice(2)).then(result=>{
  console.log(JSON.stringify(result,null,2));
  if(result.physical_errors.length)process.exitCode=2;
 }).catch(err=>{
  console.error(JSON.stringify({ok:false,error:String(err.message)}));
  process.exitCode=2;
 });
}
module.exports={options,parseScope,fileSha,load,run};
