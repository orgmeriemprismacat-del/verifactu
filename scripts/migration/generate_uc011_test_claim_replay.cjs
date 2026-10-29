'use strict';
// Clone the reviewed UC011 claims-repair SQL into a throwaway SIF schema.
// Does not contact MySQL or execute the generated SQL. Original hashed file
// remains immutable; operator must compare postflight after SIF replay.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const ROOT=path.resolve(__dirname,'../..');
const TEMPLATE='sif/database/backfills/2026_10_28_uc011_post_snapshot_claims_guarded.sql';
const TEST=/^sif_test_rebuild_[a-z0-9_]{1,32}$/;
function transform(sql,schema){
 if(!TEST.test(schema))throw Error('SIF_SCHEMA_NOT_ISOLATED_TEST');
 const old="DATABASE() = 'sif_dev'";
 const matches=sql.split(old).length-1;
 if(matches!==1)throw Error('TEMPLATE_SOURCE_SCHEMA_GUARD_CHANGED');
 const output=sql.replace(old,"DATABASE() = '"+schema+"'");
 const devToken='APPROVE_ONLY_HISTORICAL_CLAIMS_DEV';
 const tokenCount=output.split(devToken).length-1;
 if(tokenCount<2)throw Error('TEMPLATE_APPROVAL_GUARD_CHANGED');
 const newToken='APPROVE_ONLY_HISTORICAL_CLAIMS_IN_TEST';
 return output.replaceAll(devToken,newToken)
  .replace('UC-011 · Post-snapshot repair',
   'UC-011 · THROWAWAY TEST ONLY · Post-snapshot repair');
}
function build(args){
 const opts={};
 for(const arg of args){
   const m=/^--(schema|output)=(.+)$/.exec(arg);
   if(!m||m[1] in opts)throw Error('UNKNOWN_OR_DUPLICATE_OPTION');
   opts[m[1]]=m[2];
 }
 if(args.length!==2||!opts.schema||!opts.output)throw Error('USAGE_SCHEMA_AND_OUTPUT');
 const output=path.resolve(opts.output);
 if(output===ROOT||output.startsWith(ROOT+path.sep))
   throw Error('TEST_SQL_OUTPUT_INSIDE_GIT_REFUSED');
 if(fs.existsSync(output))throw Error('TEST_SQL_OUTPUT_MUST_BE_NEW');
 const original=fs.readFileSync(path.join(ROOT,TEMPLATE),'utf8');
 const sql=transform(original,opts.schema);
 fs.writeFileSync(output,sql,{flag:'wx',mode:0o600});
 return {source_template:TEMPLATE,destination_schema:opts.schema,
  source_sha256:crypto.createHash('sha256').update(original).digest('hex'),
  output_sha256:crypto.createHash('sha256').update(sql).digest('hex'),
  status:'TEST_SQL_PREPARED_NOT_EXECUTED',
  no_fiscal_effects:true};
}
if(require.main===module){
 try {console.log(JSON.stringify(build(process.argv.slice(2)),null,2));}
 catch(e){console.error(JSON.stringify({ok:false,error:String(e.message)}));process.exitCode=2;}
}
module.exports={transform,build};
