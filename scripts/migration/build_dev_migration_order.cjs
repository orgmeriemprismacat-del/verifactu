'use strict';
// Read-only source ordering and DDL hazard inventory. No database connection.
// Usage: node scripts/migration/build_dev_migration_order.cjs
//   --baseline-sha=40hex [--output=/private/report.json]
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const {withoutComments}=require('./build_model_schema_matrix.cjs');
const ROOT=path.resolve(__dirname,'../..');
const obsoleteWeb='2026_10_17_uc106_verified_campus_binding.sql';
function hazards(sql, filename='') {
  const code=withoutComments(sql).trim();
  if(!code)return {executable:false,operations:[],review:[]};
  const operations=[];
  for(const [tag,re] of [
    ['CREATE_TABLE',/\bCREATE\s+TABLE\b/gi],
    ['ALTER_TABLE',/\bALTER\s+TABLE\b/gi],
    ['CREATE_TRIGGER',/\bCREATE\s+(?:DEFINER\s*=\s*\S+\s+)?TRIGGER\b/gi],
    ['DROP_TRIGGER',/\bDROP\s+TRIGGER\b/gi],
    ['INSERT',/\bINSERT\s+INTO\b/gi],
    ['UPDATE',/\bUPDATE\s+\x60?\w+\x60?\s+SET\b/gi],
    ['DELETE',/\bDELETE\s+FROM\b/gi],
    ['DROP_TABLE',/\bDROP\s+TABLE\b/gi],
    ['TRUNCATE',/\bTRUNCATE\s+TABLE\b/gi],
    ['PROCEDURAL_SQL',/\b(?:PREPARE|EXECUTE|DEALLOCATE|SIGNAL|DECLARE)\b/gi],
    ['SESSION_VARIABLE',/\bSET\s+@/gi],
    ['SCHEMA_SELECTION',/\bUSE\s+\x60?\w+\x60?\s*;/gi]
  ]) {
    const matches=[...code.matchAll(re)];
    if(matches.length)operations.push({operation:tag,lexical_matches:matches.length});
  }
  const review=[];
  if(/['"]\s*ALTER\s+TABLE\b/i.test(code)||/\bSET\s+@ddl\b/i.test(code))
    review.push('DYNAMIC_SQL_POSSIBLE_STATIC_PARSER_GAP');
  if(operations.some(x=>['DROP_TRIGGER','DROP_TABLE','DELETE','TRUNCATE','UPDATE'].includes(x.operation)))
    review.push('DESTRUCTIVE_OR_MUTATING_DML_MANUAL_REVIEW');
  if(operations.some(x=>['CREATE_TRIGGER','PROCEDURAL_SQL','SESSION_VARIABLE','SCHEMA_SELECTION'].includes(x.operation)))
    review.push('PHPMYADMIN_STATEMENTS_REQUIRE_INDIVIDUAL_REVIEW');
  if(operations.some(x=>x.operation==='INSERT'))
    review.push('DATA_MIGRATION_REQUIRES_SOURCE_AND_IDEMPOTENCY_PROOF');
  if(filename===obsoleteWeb)review.push('SUPERSEDED_WEB_SQL_MUST_BE_COMMENT_ONLY');
  return {executable:true,operations,review};
}
function catalogue(db,rel,prerequisites=[]) {
  const dir=path.join(ROOT,rel);
  const files=fs.readdirSync(dir).filter(n=>n.endsWith('.sql')).sort();
  const items=[];
  for(const file of files) {
    if(!/^[A-Za-z0-9_.-]+\.sql$/.test(file))throw new Error('INVALID_FILE_NAME:'+file);
    const abs=path.join(dir,file),st=fs.lstatSync(abs);
    if(!st.isFile()||st.isSymbolicLink())throw new Error('UNSAFE_SQL_FILE:'+file);
    const bytes=fs.readFileSync(abs);
    const report=hazards(bytes.toString('utf8'),file);
    if(file===obsoleteWeb && report.executable)throw new Error('OBSOLETE_WEB_SQL_IS_EXECUTABLE');
    items.push({
      file:rel+'/'+file,sha256:crypto.createHash('sha256').update(bytes).digest('hex'),
      source_order:items.length+1,status:'NOT_VERIFIED_APPLIED',
      mode:db==='sif_dev'?'SIF_MIGRATIONRUNNER_LEDGER_GATED':'DBA_REVIEW_NO_SIF_LEDGER',
      ...report
    });
  }
  return {database:db,files:items.length,run_order:'FULL_LEXICOGRAPHIC_FILENAME',
    prerequisites,items};
}
function build(baseline) {
  if(!/^[a-f0-9]{40}$/i.test(baseline))throw new Error('INVALID_PINNED_BASELINE');
  const scopes=[
    catalogue('sif_dev','sif/database/migrations',[
      'Verify SIF physical schema and SHA ledger before deciding file-by-file',
      'UC010 safety and UC011 legacy identity preflight required',
      'Do not replay the old bootstrap over populated sif_dev']),
    catalogue('web_dev','web/database/migrations',[
      'Base WEB candidate only for empty greenfield, not populated web_dev',
      'No WEB ledger; compare all physical columns, indexes, CHECK, triggers',
      'Freeze checkout writers for DDL after verified backup']),
    catalogue('gestio_dev','gestio/database/migrations',[
      'Historic legacy staging only; preserve distinctions of facts_rels'])
  ];
  return {baseline,execution_authorized:false,physical_database_connected:false,
    source_only:true,note:'Exact source order is NOT a pending-only execution list',
    warnings:['MySQL DDL implicitly commits despite file failures',
      'Missing ledger entry is not proof DDL is absent',
      'Never auto-execute any candidate, seed, DML or DDL',
      'UC090 owner PR draft SQL is excluded until integrated'],
    totals:Object.fromEntries(scopes.map(s=>[s.database,s.files])),scopes};
}
function main(args) {
  if(args.length<1||args.length>2)
    throw new Error('Usage: --baseline-sha=40hex [--output=/private/report.json]');
  const opts=Object.fromEntries(args.map(a=>{
    const m=/^--(baseline-sha|output)=(.+)$/.exec(a);
    if(!m)throw new Error('UNSUPPORTED_ARGUMENT:'+a);
    return [m[1],m[2]];
  }));
  const report=build(opts['baseline-sha']);
  const body=JSON.stringify(report,null,2)+'\n';
  if(opts.output) {
    const out=path.resolve(opts.output);
    if(out===ROOT||out.startsWith(ROOT+path.sep))
      throw new Error('OUTPUT_INSIDE_GIT_REFUSED');
    fs.writeFileSync(out,body,{flag:'wx'});
  } else console.log(body);
}
if(require.main===module)main(process.argv.slice(2));
module.exports={hazards,build};
