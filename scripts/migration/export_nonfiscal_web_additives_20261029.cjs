'use strict';
// Exports the exact 26 canonical WEB migration SQL files from a checkout.
// Does NOT apply them or interpret an incomplete/partially executed DDL.
// A new path + explicit --mode=build is required for any local file copy.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const ROOT=path.resolve(__dirname,'../..');
const PLAN=require('./2026_10_29_nonfiscal_web_canonical_additive_manifest.json');
function gitBlob(buffer){
 return crypto.createHash('sha1')
  .update('blob '+buffer.byteLength+'\0').update(buffer).digest('hex');
}
function validDestination(output){
 const dest=path.resolve(output);
 if(dest===ROOT||dest.startsWith(ROOT+path.sep))
  throw Error('OUTPUT_INSIDE_REPOSITORY_FORBIDDEN');
 if(fs.existsSync(dest))throw Error('OUTPUT_PATH_MUST_NOT_EXIST');
 return dest;
}
function verifiedFiles(){
 if(PLAN.format!=='PRISMA_WEB_SCHEMA_PINNED_20261029'
  ||PLAN.entries?.length!==26||PLAN.missing_web_tables_at_dump?.length!==21)
   throw Error('CANONICAL_SQL_MANIFEST_UNEXPECTED');
 const names=new Set();
 return PLAN.entries.map((x,i)=>{
  if(names.has(x.filename)||x.order!==i+1
   ||!/^2026_10_\d\d_[A-Za-z0-9_]+\.sql$/.test(x.filename)
   ||!/^[a-f0-9]{40}$/.test(x.git_blob_sha))
   throw Error('INVALID_CANONICAL_SQL_REFERENCE');
  names.add(x.filename);
  const file=path.join(ROOT,PLAN.migration_directory,x.filename);
  const st=fs.lstatSync(file);
  if(!st.isFile()||st.isSymbolicLink())
   throw Error('NONREGULAR_SQL_SOURCE:'+x.filename);
  const data=fs.readFileSync(file);
  if(gitBlob(data)!==x.git_blob_sha)
   throw Error('SOURCE_BLOB_SHA_CHANGED:'+x.filename);
  return {order:x.order,name:x.filename,source:file,
   git_blob_sha:x.git_blob_sha,sha256:crypto.createHash('sha256')
    .update(data).digest('hex'),review_class:x.review_class,bytes:data.byteLength};
 });
}
function parse(args){
 const opts={};
 for(const arg of args){
  const m=/^--(mode|output-dir)=(.+)$/.exec(arg);
  if(!m||Object.hasOwn(opts,m[1]))throw Error('INVALID_OR_DUPLICATE_OPTION');
  opts[m[1]]=m[2];
 }
 if(!['plan','build'].includes(opts.mode)||args.length!==(opts.mode==='plan'?1:2))
  throw Error('USAGE: --mode=plan OR --mode=build --output-dir=/private/new');
 return opts;
}
function run(args){
 const options=parse(args);
 const verified=verifiedFiles();
 if(options.mode==='build'){
  const dest=validDestination(options['output-dir']);
  fs.mkdirSync(dest,{mode:0o700});
  for(const x of verified){
   const contents=fs.readFileSync(x.source);
   const file=path.join(dest,String(x.order).padStart(3,'0')+'_'+x.name);
   fs.writeFileSync(file,contents,{flag:'wx',mode:0o600});
  }
  fs.writeFileSync(path.join(dest,'CANONICAL_DDL_NOT_EXECUTED.json'),
   JSON.stringify({source_main_sha:PLAN.source_main_sha,
    status:'ONLY_EXPORTED_NOT_APPLIED',files:verified.map(x=>({
     filename:x.name,sha256:x.sha256,review_class:x.review_class,
     order:x.order}))},null,2)+'\n',{flag:'wx',mode:0o600});
 }
 return {status:'CANONICAL_SOURCES_VERIFIED_NOT_EXECUTED',
  verified:verified.length,requires_mysql_ddl_preflight:true,
  file_list:verified.map(({source,...metadata})=>metadata)};
}
if(require.main===module){
 try{console.log(JSON.stringify(run(process.argv.slice(2)),null,2));}
 catch(e){console.error(JSON.stringify({ok:false,error:String(e.message)}));process.exitCode=2;}
}
module.exports={run,parse,verifiedFiles,gitBlob};
