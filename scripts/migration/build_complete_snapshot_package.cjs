'use strict';
// Offline all-table WEB/GESTIO restoration plan. Requires two separate frozen
// snapshot SQL dumps and separate metadata exports. The source of historical
// facts_rels MUST be proven independently. No database connection/execution.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {readExport}=require('./generate_snapshot_delta_sql.cjs');
const {plan}=require('./complete_snapshot_planner.cjs');
const ROOT=path.resolve(__dirname,'../..');
const LEGACY=require('./web_prod_to_dev_tables_2026-10-11.json');
const FIELDS={
 columns:['TABLE_SCHEMA','TABLE_NAME','COLUMN_NAME','COLUMN_TYPE','IS_NULLABLE',
  'COLUMN_DEFAULT','EXTRA','CHARACTER_SET_NAME','COLLATION_NAME','DATA_TYPE'],
 indexes:['TABLE_SCHEMA','TABLE_NAME','INDEX_NAME','NON_UNIQUE','SEQ_IN_INDEX',
  'COLUMN_NAME','SUB_PART'],
 tables:['TABLE_SCHEMA','TABLE_NAME','ENGINE','TABLE_COLLATION'],
 triggers:['TABLE_SCHEMA','TRIGGER_NAME','EVENT_OBJECT_TABLE','EVENT_MANIPULATION','ACTION_STATEMENT'],
 fks:['TABLE_SCHEMA','TABLE_NAME','CONSTRAINT_NAME','COLUMN_NAME','REFERENCED_TABLE_SCHEMA',
  'REFERENCED_TABLE_NAME','REFERENCED_COLUMN_NAME','ORDINAL_POSITION']
};
const RX_SHA=/^[a-f0-9]{64}$/i;
function outsideGit(file){
 const p=path.resolve(file);
 if(p===ROOT||p.startsWith(ROOT+path.sep))
  throw Error('PRIVATE_FILE_INSIDE_REPOSITORY:'+p);
 return p;
}
function args(argv) {
 const opts={};
 for(const item of argv){
  const match=/^--(input|mode|output-dir)=(.+)$/.exec(item);
  if(!match||Object.hasOwn(opts,match[1]))throw Error('UNKNOWN_OR_REPEATED_OPTION');
  opts[match[1]]=match[2];
 }
 if(!opts.input||!['plan','build'].includes(opts.mode)||argv.length!==(opts.mode==='build'?3:2))
  throw Error('USAGE: --input=/private/reviewed-inputs.json --mode=plan|build [--output-dir=/private/new-dir]');
 if(opts.mode==='build'&&!opts['output-dir'])throw Error('OUTPUT_REQUIRED');
 return opts;
}
async function digest(file) {
 const h=crypto.createHash('sha256');
 const src=fs.createReadStream(file);
 for await(const chunk of src)h.update(chunk);
 return h.digest('hex');
}
function loadMetadata(spec,label) {
 if(!spec||typeof spec.schema!=='string'||!spec.exports)
  throw Error('INVALID_METADATA_SPEC:'+label);
 const output={schema:spec.schema};
 for(const [kind,cols] of Object.entries(FIELDS)){
  const f=spec.exports[kind];
  if(typeof f!=='string'||!f)throw Error('MISSING_EXPORT:'+label+'.'+kind);
  output[kind]=readExport(outsideGit(f),cols,kind==='triggers'||kind==='fks');
 }
 return output;
}
async function load(input){
 const opts=JSON.parse(fs.readFileSync(outsideGit(input),'utf8'));
 if(opts.format!=='PRISMA_FROZEN_MULTI_SOURCE_20261028_V1'
  ||typeof opts.baselineSha!=='string'
  ||typeof opts.allowEncodingChange!=='boolean')
  throw Error('INVALID_INPUT_CONTRACT');
 const data={sources:{},targets:{}};
 for(const kind of ['web','gestio','links']){
  const spec=opts.sources?.[kind];
  if(!spec){
   if(kind!=='links')throw Error('MISSING_REQUIRED_SNAPSHOT:'+kind);
   data.sources[kind]=null;continue;
  }
  if(!RX_SHA.test(spec.sha)||typeof spec.dump_file!=='string'
   ||!spec.dump_file)throw Error('MISSING_SOURCE_DUMP_PROOF:'+kind);
  const file=outsideGit(spec.dump_file);
  const actual=await digest(file);
  if(actual.toLowerCase()!==spec.sha.toLowerCase())
   throw Error('SOURCE_DUMP_BYTES_DIFFER_FROM_REVIEWED_SHA:'+kind);
  data.sources[kind]={...loadMetadata(spec,kind),sha:actual};
 }
 for(const kind of ['web','gestio'])
  data.targets[kind]=loadMetadata(opts.targets?.[kind],kind+'-destination');
 return {options:{baselineSha:opts.baselineSha,
   allowEncodingChange:opts.allowEncodingChange},data};
}
async function run(argv){
 const opt=args(argv);
 const {options,data}=await load(opt.input);
 const result=plan(options,data,LEGACY);
 const {sql,...report}=result;
 const filteredReport={...report,script_execution_authorized:false,
  database_queried:false,data_rows_materialized_in_git:false,
  source_dump_hash_verified_locally:true,all_tables_data_verified:false,
  status:result.blockers.length?'BLOCKED_NO_COMPLETE_BUILD':'PACKAGE_READY_FOR_PHYSICAL_REVIEW'};
 if(opt.mode==='build'){
  if(result.blockers.length)throw Error('REFUSE_INCOMPLETE_PACKAGE:'+JSON.stringify(result.blockers));
  const destination=outsideGit(opt['output-dir']);
  if(fs.existsSync(destination))throw Error('OUTPUT_DIRECTORY_ALREADY_EXISTS');
  fs.mkdirSync(destination,{mode:0o700});
  for(let i=0;i<sql.length;i++){
   const file=String(i+1).padStart(3,'0')+'_'+sql[i].filename;
   fs.writeFileSync(path.join(destination,file),sql[i].content,{flag:'wx',mode:0o600});
   if(filteredReport.scripts[i].sha256!==crypto.createHash('sha256').update(sql[i].content).digest('hex'))
    throw Error('SCRIPT_SHA_MISMATCH:'+file);
   filteredReport.scripts[i].output_file=file;
  }
  const output=path.join(destination,'complete_snapshot_manifest.json');
  fs.writeFileSync(output,JSON.stringify(filteredReport,null,2)+'\n',{flag:'wx',mode:0o600});
 }
 return filteredReport;
}
if(require.main===module){
 run(process.argv.slice(2)).then(r=>{console.log(JSON.stringify(r,null,2));
  if(r.blockers?.length)process.exitCode=2;
 }).catch(e=>{console.error(JSON.stringify({ok:false,error:String(e.message)}));process.exitCode=2;});
}
module.exports={args,digest,loadMetadata,load,run,FIELDS};
