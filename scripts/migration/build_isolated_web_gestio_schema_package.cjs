'use strict';
// Generate ordered DDL SQL files for disposable WEB/GESTIO rebuild schemas.
// Pure code-generation: no MySQL access, no DB creation, no applied migration.
// Original SHA of source files is retained in the generated manifest.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {withoutComments}=require('./build_model_schema_matrix.cjs');
const ROOT=path.resolve(__dirname,'../..');
const BASE_SHA='ab65afea8a6fbf55f2415f5cb43deccd30980f7a';
const webBase='web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql';
const gestioBase='gestio/database/schema-candidates/gestio_dev_admin_historic_candidate_2026-10-11.sql';
const staging='gestio/database/migrations/2026_10_11_legacy_facts_rels_snapshot_dev_only.sql';
const uniqueCandidate='web/database/migrations/2026_10_28_000001_fact_rels_group_document_unique.sql';
const obsolete='2026_10_17_uc106_verified_campus_binding.sql';
const tick=String.fromCharCode(96);
function checkSchemas(web,gestio){
 if(!/^web_test_rebuild_[a-z0-9_]{1,32}$/.test(web)
  ||!/^gestio_test_rebuild_[a-z0-9_]{1,32}$/.test(gestio))
  throw Error('ONLY_DISPOSABLE_REBUILD_TARGETS_SUPPORTED');
}
function retarget(sql,source,target){
 if(!/^[a-z][a-z0-9_]{1,63}$/.test(target))throw Error('ILLEGAL_TARGET_SCHEMA');
 const rx=new RegExp('\\bUSE\\s+'+tick+source+tick+'\\s*;','gi');
 if([...withoutComments(sql).matchAll(rx)].length!==1)
   throw Error('BASE_SQL_USE_MISMATCH:'+source);
 const out=sql.replace(rx,'USE '+tick+target+tick+';');
 if(/\bUSE\s+(?:factures|gestio|web)\s*;/i.test(withoutComments(out)))
   throw Error('PRODUCTION_USE_REFUSED');
 return out;
}
function compile({webSchema,gestioSchema,files}){
 checkSchemas(webSchema,gestioSchema);
 const byPath=new Map(files.map(x=>[x.path,x.sql]));
 for(const p of [webBase,gestioBase,staging,uniqueCandidate])
   if(!byPath.has(p))throw Error('DDL_SOURCE_MISSING:'+p);
 const all=[{source:webBase,purpose:'WEB_EMPTY_SCHEMA_ONLY',
    sql:retarget(byPath.get(webBase),'web_dev',webSchema)}];
 const migs=files.filter(x=>x.path.startsWith('web/database/migrations/')
  &&x.path.endsWith('.sql')&&x.path!==uniqueCandidate)
  .sort((a,b)=>a.path.localeCompare(b.path));
 if(migs.length!==26)throw Error('WEB_MAIN_SQL_COUNT_DRIFT');
 for(const f of migs){
  const active=withoutComments(f.sql).trim();
  if(f.path.endsWith('/'+obsolete)&&active)throw Error('OBSOLETE_UC106_SQL_ACTIVATED');
  if(/\bUSE\s+/i.test(active))throw Error('WEB_ADDITIVE_UNEXPECTED_USE:'+f.path);
  all.push({source:f.path,purpose:active?'WEB_ADDITIVE_TEST':'COMMENT_ONLY_NO_ACTION',
    sql:active?('USE '+tick+webSchema+tick+';\n'+f.sql):f.sql});
 }
 all.push({source:gestioBase,purpose:'GESTIO_EMPTY_SCHEMA_ONLY',
    sql:retarget(byPath.get(gestioBase),'gestio_dev',gestioSchema)});
 all.push({source:staging,purpose:'GESTIO_LEGACY_FACTS_RELS_STAGING',
    sql:retarget(byPath.get(staging),'gestio_dev',gestioSchema)});
 // Last candidate DDL is a separate additional integrity constraint,
 // not part of the 26 main migrations and never assumed applied.
 all.push({source:uniqueCandidate,purpose:'WEB_FACT_RELS_PAIR_UNIQUE_REVIEW',
    sql:'USE '+tick+webSchema+tick+';\n'+byPath.get(uniqueCandidate)});
 const rows=all.map((item,i)=>({
  order:i+1,source:item.source,purpose:item.purpose,
  filename:String(i+1).padStart(3,'0')+'_'+path.basename(item.source),
  original_sha256:crypto.createHash('sha256').update(byPath.get(item.source)).digest('hex'),
  output_sha256:crypto.createHash('sha256').update(item.sql).digest('hex'),
  sql:item.sql
 }));
 return {webSchema,gestioSchema,totalFiles:rows.length,
  mainWebMigrations:26,sourceOnly:true,noSqlExecution:true,files:rows};
}
function main(args){
 const opts={};
 for(const a of args){const m=/^--(web-schema|gestio-schema|baseline-sha|output-dir)=(.+)$/.exec(a);
  if(!m||m[1] in opts)throw Error('INVALID_CLI_ARGUMENT');opts[m[1]]=m[2];}
 if(args.length!==4||opts['baseline-sha']!==BASE_SHA||!opts['output-dir'])
   throw Error('MISSING_BASELINE_OR_NEW_OUTPUT');
 checkSchemas(opts['web-schema'],opts['gestio-schema']);
 const migrations=fs.readdirSync(path.join(ROOT,'web/database/migrations'))
  .filter(x=>x.endsWith('.sql')&&x!==path.basename(uniqueCandidate))
  .map(x=>'web/database/migrations/'+x);
 const sourceFiles=[webBase,gestioBase,staging,uniqueCandidate,...migrations];
 const inputs=sourceFiles.map(p=>{
  const st=fs.lstatSync(path.join(ROOT,p));
  if(!st.isFile()||st.isSymbolicLink())throw Error('UNSAFE_SOURCE:'+p);
  return {path:p,sql:fs.readFileSync(path.join(ROOT,p),'utf8')};
 });
 const pkg=compile({webSchema:opts['web-schema'],gestioSchema:opts['gestio-schema'],
  files:inputs});
 const out=path.resolve(opts['output-dir']);
 if(out===ROOT||out.startsWith(ROOT+path.sep))throw Error('NO_GIT_OUTPUT');
 if(fs.existsSync(out))throw Error('OUTPUT_DIRECTORY_EXISTS');
 fs.mkdirSync(out,{recursive:false});
 for(const item of pkg.files)fs.writeFileSync(path.join(out,item.filename),item.sql,
  {flag:'wx',mode:0o600});
 const {files:rows,...metadata}=pkg;
 fs.writeFileSync(path.join(out,'schema_manifest.json'),
  JSON.stringify({...metadata,files:rows.map(({sql,...item})=>item)},null,2)+'\n',
  {flag:'wx',mode:0o600});
 return {status:'GENERATED_NOT_APPLIED',files:pkg.totalFiles};
}
if(require.main===module){
 try{console.log(JSON.stringify(main(process.argv.slice(2)),null,2));}
 catch(e){console.error(JSON.stringify({ok:false,error:String(e.message)}));process.exitCode=2;}
}
module.exports={compile,retarget,checkSchemas,BASE_SHA};
