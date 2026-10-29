'use strict';
// Deterministic MySQL SQL compiler for an approved, isolated 13-Oct legacy
// snapshot -> populated WEB/GESTIO. Pure: no DB, DDL, fiscal or payment writes.
const crypto=require('node:crypto');
const stagePattern=/^(?:web_snapshot_20261013_|gestio_snapshot_20261013_|legacy_links_snapshot_20261013_|sif_snapshot_20261014_|gestio_snapshot_20261028(?:_[a-z0-9_]{1,32})?|intranet_snapshot_20261028(?:_[a-z0-9_]{1,32})?)$/;
const allowedTargets=/^(?:web_dev|gestio_dev|intra_dev|web_test_rebuild_[a-z0-9_]{1,32}|gestio_test_rebuild_[a-z0-9_]{1,32}|intra_test_rebuild_[a-z0-9_]{1,32}|sif_test_rebuild_[a-z0-9_]{1,32})$/;
const typeStrings=new Set(['char','varchar','text','tinytext','mediumtext','longtext','enum','set']);
const SOURCE_POLICIES=Object.freeze({
 historical_invoice:[
  ['ESTAT_FACTURA','HISTORICAL'],['ESTAT_AEAT','NO_VERIFACTU'],['SOURCE_CHANNEL','MIGRACIO']],
 historical_payment:[['SOURCE_CHANNEL','MIGRACIO']],
 historical_commercial_operation:[['CLASSIFICATION','HISTORICAL_ARCHIVE'],['STATUS','HISTORICAL']]
});
function ident(s,table=false){
 if(typeof s!=='string'||!(table?/^[A-Za-z_][A-Za-z0-9_]{0,63}$/:/^[A-Za-z0-9_][A-Za-z0-9_ ]{0,63}$/).test(s))throw Error('INVALID_IDENTIFIER');
 return String.fromCharCode(96)+s+String.fromCharCode(96);
}
function columnsByTable(rows) {
 if(!Array.isArray(rows)||!rows.length)throw Error('COLUMN_METADATA_EMPTY');
 const out=new Map();
 for(const row of rows){
   const t=row.TABLE_NAME,c=row.COLUMN_NAME;
   ident(t,true);ident(c);
   if(!row.COLUMN_TYPE||!['YES','NO'].includes(row.IS_NULLABLE))throw Error('INVALID_COLUMN_SHAPE');
   if(!out.has(t))out.set(t,new Map());
   if(out.get(t).has(c))throw Error('DUPLICATED_COLUMN:'+t+'.'+c);
   out.get(t).set(c,row);
 }
 return out;
}
function primaryByTable(rows){
 if(!Array.isArray(rows))throw Error('MISSING_INDEX_METADATA');
 const out=new Map();
 for(const r of rows){
   ident(r.TABLE_NAME,true);
   if(r.INDEX_NAME!=='PRIMARY')continue;
   const n=Number(r.SEQ_IN_INDEX);
   if(String(r.NON_UNIQUE)!=='0'||!Number.isSafeInteger(n)||n<1||r.SUB_PART&&r.SUB_PART!=='NULL')throw Error('UNSAFE_PRIMARY');
   if(!out.has(r.TABLE_NAME))out.set(r.TABLE_NAME,[]);
   out.get(r.TABLE_NAME).push({n,name:r.COLUMN_NAME});
 }
 for(const [t,v] of out){
   v.sort((a,b)=>a.n-b.n);
   if(v.some((x,i)=>x.n!==i+1))throw Error('INVALID_PRIMARY_ORDER:'+t);
 }
 return new Map([...out].map(([t,v])=>[t,v.map(x=>x.name)]));
}
function typeOf(c){return String(c.DATA_TYPE||/^[a-z]+/i.exec(c.COLUMN_TYPE)?.[0]||'').toLowerCase();}
function validateColumns(src,dst,srcPK,dstPK,allowEncodingChange=false){
 if(!src||!dst)throw Error('TABLE_MISSING_FROM_METADATA');
 if(!srcPK?.length||!dstPK?.length||srcPK.join(',')!==dstPK.join(','))throw Error('PRIMARY_KEY_DIFFERENCE');
 const errors=[],cols=[],pks=new Set(srcPK);
 for(const key of srcPK){
   const s=src.get(key),d=dst.get(key);
   if(!s||!d||s.IS_NULLABLE!=='NO'||d.IS_NULLABLE!=='NO')errors.push('INVALID_PK:'+key);
   if(s&&d&&(s.COLLATION_NAME||'')!==(d.COLLATION_NAME||''))errors.push('PRIMARY_COLLATION_DIFF:'+key);
 }
 for(const [key,s] of src){
   const d=dst.get(key);
   if(!d){errors.push('MISSING_TARGET_FIELD:'+key);continue;}
   if(/GENERATED/i.test(s.EXTRA||'')||/GENERATED/i.test(d.EXTRA||'')){errors.push('GENERATED:'+key);continue;}
   if(s.COLUMN_TYPE.toLowerCase()!==d.COLUMN_TYPE.toLowerCase()){errors.push('TYPE_DIFF:'+key);continue;}
   if(s.IS_NULLABLE==='YES'&&d.IS_NULLABLE==='NO')errors.push('RESTRICTED_NULL:'+key);
   const text=typeStrings.has(typeOf(s));
   if(text&&((s.CHARACTER_SET_NAME||'')!==(d.CHARACTER_SET_NAME||'')||(s.COLLATION_NAME||'')!==(d.COLLATION_NAME||''))){
      if(pks.has(key)||!allowEncodingChange)errors.push('TEXT_ENCODING_REVIEW:'+key);
   }
   if(/^(?:binary|varbinary|tinyblob|blob|mediumblob|longblob)$/i.test(typeOf(s)))errors.push('BINARY_FIELD_REVIEW:'+key);
   cols.push(key);
 }
 for(const [key,d] of dst){
   if(src.has(key))continue;
   if(d.IS_NULLABLE==='NO'&&(d.COLUMN_DEFAULT===null||d.COLUMN_DEFAULT==='')&&!/GENERATED|AUTO_INCREMENT/i.test(d.EXTRA||''))errors.push('NEW_REQUIRED_WITHOUT_DEFAULT:'+key);
   if(pks.has(key))errors.push('EXTRA_PRIMARY:'+key);
 }
 return {ok:errors.length===0,errors,columns:cols};
}
function equality(field,col){
 const a='s.'+ident(field),b='d.'+ident(field);
 if(typeStrings.has(typeOf(col))){
   return '(CAST(CONVERT('+a+' USING utf8mb4) AS BINARY) <=> CAST(CONVERT('+b+' USING utf8mb4) AS BINARY))';
 }
 return '('+a+' <=> '+b+')';
}
function compile(options){
 const o=options;
 if(!stagePattern.test(o.stageDb))throw Error('SOURCE_NOT_ISOLATED_13OCT_SNAPSHOT');
 if(!allowedTargets.test(o.targetDb))throw Error('TARGET_NOT_DEV_OR_ISOLATED_TEST');
 const isSif=o.targetDb.startsWith('sif_test_rebuild_');
 if(isSif!==o.stageDb.startsWith('sif_snapshot_20261014_'))
  throw Error('SIF_SOURCE_TARGET_BOUNDARY_VIOLATION');
 if(o.sourceShaVariable
   &&!/^@PRISMA_(?:WEB|GESTIO|LEGACY|SIF|INTRANET)_SOURCE_DUMP_SHA256$/.test(o.sourceShaVariable))
  throw Error('UNAUTHORIZED_SHA_SESSION_VARIABLE');
 if(o.sourcePolicy&&!Object.hasOwn(SOURCE_POLICIES,o.sourcePolicy))
  throw Error('UNAUTHORIZED_SOURCE_ROW_POLICY');
 if(!/^[a-f0-9]{64}$/i.test(o.sourceDumpSha)||!/^[a-f0-9]{40}$/i.test(o.baselineSha))throw Error('MISSING_SHA');
 if(o.expectedSourceRows!==undefined
  &&(!Number.isSafeInteger(o.expectedSourceRows)||o.expectedSourceRows<0))
   throw Error('INVALID_FROZEN_SOURCE_ROW_COUNT');
 ident(o.from,true);ident(o.to,true);
 const src=columnsByTable(o.sourceColumns).get(o.from);
 const dst=columnsByTable(o.targetColumns).get(o.to);
 const sp=primaryByTable(o.sourceIndexes).get(o.from);
 const dp=primaryByTable(o.targetIndexes).get(o.to);
 const check=validateColumns(src,dst,sp,dp,Boolean(o.allowEncodingChange));
 if(!check.ok)throw Error('REVIEW_SCHEMA:'+o.from+':'+check.errors.join('|'));
 const policy=SOURCE_POLICIES[o.sourcePolicy]||[];
 for(const [column] of policy)if(!src.has(column))throw Error('ROW_POLICY_FIELD_NOT_IN_SNAPSHOT:'+column);
 const from=ident(o.stageDb,true)+'.'+ident(o.from,true);
 const to=ident(o.targetDb,true)+'.'+ident(o.to,true);
 const join=sp.map(k=>'s.'+ident(k)+' = d.'+ident(k)).join(' AND ');
 const equal=check.columns.map(k=>equality(k,src.get(k))).join(' AND ');
 const mismatch='NOT ('+equal+')';
 const destFields=check.columns.map(k=>ident(k)).join(', ');
 const sourceFields=check.columns.map(k=>'s.'+ident(k)).join(', ');
 const auth=isSif?'@SIF_REHEARSAL_APPROVED':
  o.targetDb.startsWith('intra_')?'@INTRA_SNAPSHOT_DELTA_APPROVED':
  o.targetDb.startsWith('web_')?'@WEB_SNAPSHOT_DELTA_APPROVED':'@GESTIO_SNAPSHOT_DELTA_APPROVED';
 const token=isSif?'APPROVE_SIF_REVIEWED_TEST_REPLAY':
  o.targetDb.startsWith('intra_')?'APPROVE_INTRA_DEV_SNAPSHOT_DELTA':
  o.targetDb.startsWith('web_')?'APPROVE_WEB_DEV_SNAPSHOT_DELTA':'APPROVE_GESTIO_DEV_SNAPSHOT_DELTA';
 const sourceShaVar=o.sourceShaVariable||'@PRISMA_SOURCE_DUMP_SHA256';
 const policyWhere=policy.length?policy.map(([column,value])=>
   'v.'+ident(column)+' <=> '+String.fromCharCode(39)+value+String.fromCharCode(39)).join(' AND '):null;
 const invalidSource=policyWhere?'FROM '+from+' AS v WHERE NOT ('+policyWhere+')':null;
 const missing='FROM '+from+' AS s LEFT JOIN '+to+' AS d ON '+join+' WHERE d.'+ident(sp[0])+' IS NULL';
 const conflict='FROM '+from+' AS s INNER JOIN '+to+' AS d ON '+join+' WHERE '+mismatch;
 const sql=[
 '-- PREPARED ONLY: '+from+' => '+to,
 '-- Source dump sha256: '+o.sourceDumpSha+'; code main: '+o.baselineSha,
 '-- The source is a frozen restored snapshot, never a live production DB.',
 '-- No SIF, invoices, monetary events, grants, DELETE, UPDATE, DROP or TRUNCATE.',
 '-- Table-specific gate: stop all writers and verify shape/backup/primary key.',
 '-- Set '+auth+' and '+sourceShaVar+' separately after review.',
 '-- Do NOT put approval SET commands into this file.',
 '-- Strict session modes are compulsory: they prevent silent coercion and',
 '-- auto-generating a new identity when the restored legacy PK is zero.',
 'SELECT DATABASE() AS selected_schema, @@SESSION.sql_mode AS sql_mode,',
 '       @@SESSION.foreign_key_checks AS foreign_key_checks,',
 '       @@SESSION.unique_checks AS unique_checks;',
 'SELECT COUNT(*) AS source_rows FROM '+from+';',
 ...(invalidSource?['SELECT COUNT(*) AS invalid_source_classification '+invalidSource+';']:[]),
 'SELECT COUNT(*) AS already_conflicting_rows '+conflict+';',
 'SELECT COUNT(*) AS rows_to_insert '+missing+';',
 'START TRANSACTION;',
 'INSERT INTO '+to+' ('+destFields+')',
 'SELECT '+sourceFields+' '+missing,
 " AND DATABASE() = '"+o.targetDb+"'",
 " AND "+auth+" = '"+token+"'",
 " AND "+sourceShaVar+" = '"+o.sourceDumpSha+"'",
 ...(invalidSource?[' AND NOT EXISTS (SELECT 1 '+invalidSource+')']:[]),
 " AND FIND_IN_SET('STRICT_ALL_TABLES', @@SESSION.sql_mode) > 0",
 " AND FIND_IN_SET('NO_AUTO_VALUE_ON_ZERO', @@SESSION.sql_mode) > 0",
 ' AND @@SESSION.foreign_key_checks = 1',
 ' AND @@SESSION.unique_checks = 1',
 ...(o.expectedSourceRows===undefined?[]:
   [' AND (SELECT COUNT(*) FROM '+from+') = '+o.expectedSourceRows]),
 ' AND NOT EXISTS (SELECT 1 '+conflict+');',
 'SELECT ROW_COUNT() AS inserted_in_this_execution;',
 'COMMIT;',
 '-- Postflight: both metrics should be zero before marking the table reconciled.',
 'SELECT COUNT(*) AS still_missing '+missing+';',
 'SELECT COUNT(*) AS still_conflicting '+conflict+';'
 ].join('\n')+'\n';
 return {filename:o.targetDb+'_'+o.to+'.sql',sql,
  sha256:crypto.createHash('sha256').update(sql).digest('hex'),
  source:o.stageDb+'.'+o.from,target:o.targetDb+'.'+o.to,
  primaryKey:sp,columns:check.columns.length,
  source_policy:o.sourcePolicy||'NO_FILTER_ALL_ROWS_FROM_REVIEWED_SNAPSHOT',
  source_sha_variable:sourceShaVar,
  expected_source_rows:o.expectedSourceRows===undefined?null:o.expectedSourceRows,
  state:'PREPARED_NOT_EXECUTED'};
}
module.exports={ident,columnsByTable,primaryByTable,validateColumns,compile};
