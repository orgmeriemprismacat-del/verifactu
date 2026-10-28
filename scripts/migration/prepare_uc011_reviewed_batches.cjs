'use strict';
// UC-011 source-evidence batch preparation for existing
// sif/scripts/uc011-historical-dev-trial.php (max 10 invoices/call).
// No connection to MySQL. No automatic extraction of persons/invoices.
// Accepts ONLY independently reviewed input in a private local file.
// Output bundles contain personal billing data and MUST NOT be in Git/HTTP.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const ROOT=path.resolve(__dirname,'../..');
const CONFIRMED_FLAGS=['original_invoice_verified','non_verifactu_verified',
 'fiscal_details_verified','issuer_mapping_verified'];
function stable(value){
 if(Array.isArray(value))return value.map(stable);
 if(value!==null&&typeof value==='object'){
   return Object.fromEntries(Object.keys(value).sort().map(k=>[k,stable(value[k])]));
 }
 return value;
}
function jsonStable(v){return JSON.stringify(stable(v),null,2)+'\n';}
function sha(v){return crypto.createHash('sha256').update(v).digest('hex');}
function validate(data,sourceSha) {
 if(!/^[a-f0-9]{64}$/i.test(sourceSha))throw Error('INVALID_PINNED_SOURCE_SHA');
 if(!data||!Array.isArray(data.items)||data.items.length<1||data.items.length>10000)
   throw Error('INVALID_REVIEWED_ITEMS');
 if(data.source_dump_sha256!==sourceSha)
   throw Error('REVIEWED_SOURCE_SHA_MISMATCH');
 const result=[],seen=new Set();
 for(const item of data.items) {
   if(!item||!Number.isSafeInteger(item.legacy_id)||item.legacy_id<1)
     throw Error('INVALID_LEGACY_ID');
   if(seen.has(item.legacy_id))throw Error('DUPLICATE_HISTORICAL_SOURCE_ID');
   seen.add(item.legacy_id);
   if(item.source_series==='R')throw Error('HISTORICAL_RECTIFICATION_WITHOUT_APPROVED_LINKAGE');
   const e=item.evidence;
   if(!e||typeof e!=='object'||Array.isArray(e))
     throw Error('MISSING_PER_INVOICE_EVIDENCE');
   if(!CONFIRMED_FLAGS.every(flag=>e[flag]===true))
     throw Error('MISSING_REVIEWED_FISCAL_EVIDENCE');
   if(!['0','1',0,1].includes(e.emesa_abans_cobrament))
     throw Error('BEFORE_PAYMENT_MUST_BE_EVIDENCED_SEPARATELY_FROM_E_FACT');
   if(!['issuer','billing','totals','lines'].every(k=>e[k]&&typeof e[k]==='object'
      &&!Array.isArray(e[k])&&Object.keys(e[k]).length>0 || k==='lines' && Array.isArray(e.lines)&&e.lines.length>0))
     throw Error('MISSING_REVIEWED_INVOICE_FIELDS');
   for(const field of ['reviewer_id','review_reference','issuer_legacy_entity']){
     if(typeof e[field]!=='string'||!e[field].trim())
       throw Error('MISSING_REVIEW_REFERENCE:'+field);
   }
   if(!Array.isArray(e.verified_inscription_ids||[]))
     throw Error('INVALID_INSCRIPTION_EVIDENCE');
   if((e.verified_inscription_ids||[]).length>0
      &&e.per_document_inscriptions_verified!==true)
     throw Error('UNVERIFIED_PERSONAL_INVOICE_BINDING');
   result.push({legacy_id:item.legacy_id,evidence:e});
 }
 return result.sort((a,b)=>a.legacy_id-b.legacy_id);
}
function makeBatches(data,sourceSha) {
 const items=validate(data,sourceSha),chunks=[];
 for(let i=0;i<items.length;i+=10){
  const source=items.slice(i,i+10);
  const payload=jsonStable({
    source_dump_sha256:sourceSha,source_reviewed:true,
    items:source
  });
  chunks.push({
    filename:'uc011_reviewed_batch_'+String(chunks.length+1).padStart(4,'0')+'.json',
    content:payload,
    sha256:sha(payload),count:source.length,
    first_source_id:source[0].legacy_id,last_source_id:source[source.length-1].legacy_id
  });
 }
 return chunks;
}
function build(opts){
 const input=fs.readFileSync(opts.input,'utf8');
 if(opts.expectedInputSha!==sha(input))throw Error('PRIVATE_REVIEW_INPUT_SHA_MISMATCH');
 const data=JSON.parse(input),batches=makeBatches(data,opts.sourceSha);
 const output=path.resolve(opts.out);
 if(output===ROOT||output.startsWith(ROOT+path.sep))
   throw Error('PRIVATE_REVIEW_OUTPUT_MUST_BE_OUTSIDE_GIT');
 if(fs.existsSync(output))throw Error('OUTPUT_DIRECTORY_ALREADY_EXISTS');
 fs.mkdirSync(output,{recursive:false,mode:0o700});
 for(const batch of batches)
   fs.writeFileSync(path.join(output,batch.filename),batch.content,{flag:'wx',mode:0o600});
 const index={source_dump_sha256:opts.sourceSha,
  reviewed_input_sha256:opts.expectedInputSha,
  total_invoices:batches.reduce((a,x)=>a+x.count,0),
  status:'PREPARED_REQUIRES_EXISTING_UC011_IMPORTER_NOT_EXECUTED',
  no_sif_or_aeat_contact:true,
  batches:batches.map(({filename,sha256,count,first_source_id,last_source_id})=>({
    filename,sha256,count,first_source_id,last_source_id
  }))};
 fs.writeFileSync(path.join(output,'uc011_private_index.json'),jsonStable(index),
   {flag:'wx',mode:0o600});
 return {total_invoices:index.total_invoices,number_of_batches:batches.length,
  no_database_connection:true,execution:false};
}
function argsParser(args){
 const o={};
 for(const arg of args){
   const m=/^--(input|output-dir|input-sha256|source-sha256)=(.+)$/.exec(arg);
   if(!m||m[1] in o)throw Error('UNSUPPORTED_ARGUMENT');
   o[m[1]]=m[2];
 }
 if(args.length!==4||!o.input||!o['output-dir']||!o['input-sha256']||!o['source-sha256'])
   throw Error('USAGE_REVIEWED_SOURCE_SHA_INPUT_SHA_OUTPUT');
 return {input:o.input,out:o['output-dir'],expectedInputSha:o['input-sha256'],
  sourceSha:o['source-sha256']};
}
if(require.main===module){
 try { console.log(JSON.stringify(build(argsParser(process.argv.slice(2))),null,2)); }
 catch(e){console.error(JSON.stringify({ok:false,error:String(e.message)}));process.exitCode=2;}
}
module.exports={stable,jsonStable,validate,makeBatches,argsParser};
