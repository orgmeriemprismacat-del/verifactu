'use strict';

/**
 * Offline code-vs-phpMyAdmin COLUMN metadata comparison.
 * NEVER opens a database or executes SQL. CSV is exported privately by DBA:
 * SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,
 *        CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS
 * WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION;
 *
 * node scripts/migration/compare_model_to_physical.cjs
 *   --schema=sif_dev --model=/private/sif_model_fields.csv
 *   --physical=/private/sif_columns.csv
 *
 * Output to stdout is technical metadata only. Do not add raw file exports
 * to version control. A pass here is not equivalent to a migration ledger
 * SHA verification or FK/index/trigger conformance.
 */
const fs = require('node:fs');
function parseCSVWithHeader(text) {
  text=String(text).replace(/^\uFEFF/,''); // phpMyAdmin/Excel UTF-8 BOM
  const out=[],row=[];let value='',quoted=false;
  for (let i=0;i<text.length;i++) {
    const c=text[i],n=text[i+1];
    if (quoted) {
      if (c==='"' && n==='"') {value+='"';i++;continue;}
      if (c==='"') quoted=false; else value+=c;
    } else if (c==='"') {quoted=true;}
    else if (c===',') {row.push(value);value='';}
    else if (c==='\n') {
      row.push(value);out.push(row.splice(0));value='';
    } else if (c!=='\r') {value+=c;}
  }
  if (quoted) throw new Error('INVALID_CSV_UNCLOSED_QUOTE');
  if (value || row.length) {row.push(value);out.push(row);}
  if (!out.length) throw new Error('EMPTY_CSV');
  const header=out.shift(),seen=new Set();
  for (const key of header) {if(seen.has(key))throw new Error('DUPLICATE_CSV_COLUMN:'+key);seen.add(key);}
  const rows=out.filter(r=>r.length&&r.some(x=>x!=='')).map((cells,i)=>{
    if (cells.length!==header.length)throw new Error('CSV_COLUMN_COUNT_ROW:'+(i+2));
    return Object.fromEntries(header.map((key,j)=>[key,cells[j]]));
  });
  return {header,rows};
}
function parseCSV(text) { return parseCSVWithHeader(text).rows; }
const normType=s=>String(s||'').trim().toLowerCase()
  .replace(/\b(integer)\b/g,'int').replace(/\bint\(\d+\)(?!\s*unsigned)/g,'int')
  .replace(/\bbigint\(\d+\)(?!\s*unsigned)/g,'bigint')
  .replace(/\s+/g,' ');
const normDefault=s=>String(s??'').trim().replace(/^'(.*)'$/,'$1').replace(/^\((.*)\)$/,'$1').toLowerCase();
function compare(modelRows, physicalRows, schema) {
  if (!/^(?:sif_dev|web_dev|gestio_dev|sif_test_rebuild_[a-z0-9_]+)$/.test(schema))
    throw new Error('UNAUTHORIZED_SCHEMA_NAME');
  const diffs=[], seen=new Map(),wanted=new Map();
  for (const row of physicalRows) {
    const key=row.TABLE_NAME+'\0'+row.COLUMN_NAME;
    if (!row.TABLE_NAME||!row.COLUMN_NAME)throw new Error('INVALID_PHYSICAL_CSV');
    if (seen.has(key))throw new Error('DUPLICATE_PHYSICAL_COLUMN:'+key);
    seen.set(key,row);
  }
  const perTable=new Map();
  for (const row of modelRows) {
    if (row.dest_db!==schema && !(schema.startsWith('sif_test_rebuild_')&&row.dest_db==='sif_dev'))
      throw new Error('MODEL_SCHEMA_MISMATCH:'+row.dest_db);
    const key=row.table_name+'\0'+row.column_name;
    if (wanted.has(key))throw new Error('DUPLICATE_MODEL_COLUMN:'+key);
    wanted.set(key,row);
    perTable.set(row.table_name,(perTable.get(row.table_name)||0)+1);
  }
  const physicalTables=new Set(physicalRows.map(r=>r.TABLE_NAME));
  for (const [table,fieldCount] of perTable) if(!physicalTables.has(table))
    diffs.push({code:'TABLE_NOT_PRESENT_IN_PHYSICAL_EXPORT',table,fields:fieldCount});
  for (const [key,row] of wanted) {
    const physical=seen.get(key);
    if (!physical) {
      if (physicalTables.has(row.table_name)) diffs.push({
        code:'COLUMN_MISSING',table:row.table_name,column:row.column_name,ddl:row.latest_ddl_file
      });
      continue;
    }
    if (normType(row.model_type)!==normType(physical.COLUMN_TYPE))
      diffs.push({code:'REVIEW_TYPE',table:row.table_name,column:row.column_name,
        expected:row.model_type,physical:physical.COLUMN_TYPE,ddl:row.latest_ddl_file});
    if (row.model_nullability==='NO' && physical.IS_NULLABLE!=='NO')
      diffs.push({code:'REVIEW_NOT_NULL',table:row.table_name,column:row.column_name});
    if (row.model_default && row.model_default!=='NOT_DECLARED'
      && normDefault(row.model_default)!==normDefault(physical.COLUMN_DEFAULT))
      diffs.push({code:'REVIEW_DEFAULT',table:row.table_name,column:row.column_name,
        expected:row.model_default,physical:physical.COLUMN_DEFAULT});
    if (row.explicit_charset && row.explicit_charset!==physical.CHARACTER_SET_NAME)
      diffs.push({code:'REVIEW_EXPLICIT_CHARSET',table:row.table_name,column:row.column_name});
    if (row.explicit_collation && row.explicit_collation!==physical.COLLATION_NAME)
      diffs.push({code:'REVIEW_EXPLICIT_COLLATION',table:row.table_name,column:row.column_name});
  }
  const unexpected=[...seen.keys()].filter(k=>!wanted.has(k))
    .map(k=>{let i=k.indexOf('\0');return {table:k.slice(0,i),column:k.slice(i+1)};});
  return {schema,model_fields:wanted.size,physical_columns:seen.size,
    verified_at:null, // client does not know freshness/authoritativeness of CSV
    differences:diffs,unexpected_physical_columns:unexpected,
    warnings:[
      'CODE MODEL PARSER IS CONSERVATIVE; REVIEW ALTER/DUPLICATE_CREATE WARNINGS',
      'NO VERIFIED SHA256 LEDGER, INDEX, FK, CHECK OR TRIGGER COMPARISON',
      'NULLABILITY INFERRED BY PARSER IS NOT AN AUTHORITATIVE PHYSICAL VALUE',
      'UNEXPECTED PHYSICAL COLUMNS MAY BE LEGITIMATE LATER/LOCAL CHANGES',
      'DO NOT AUTO-GENERATE ALTER/DROP FROM THIS REPORT'
    ]};
}
function main(args) {
  const config=Object.fromEntries(args.map(x=>{
    let m=/^--([a-z-]+)=(.*)$/.exec(x);
    if(!m)throw new Error('USAGE_SCHEMA_MODEL_PHYSICAL');
    return [m[1],m[2]];
  }));
  if (args.length!==3 || !config.schema||!config.model||!config.physical)
    throw new Error('Usage: --schema=sif_dev --model=/private/sif_model_fields.csv --physical=/private/sif_columns.csv');
  const modelExport=parseCSVWithHeader(fs.readFileSync(config.model,'utf8'));
  const physicalExport=parseCSVWithHeader(fs.readFileSync(config.physical,'utf8'));
  for (const name of ['dest_db','table_name','column_name','model_type'])
    if (!modelExport.header.includes(name))throw new Error('INVALID_MODEL_HEADER:'+name);
  for (const name of ['TABLE_NAME','COLUMN_NAME','COLUMN_TYPE','IS_NULLABLE',
    'COLUMN_DEFAULT','CHARACTER_SET_NAME','COLLATION_NAME'])
    if (!physicalExport.header.includes(name))throw new Error('INVALID_PHYSICAL_HEADER:'+name);
  if(modelExport.rows.length===0)throw new Error('EMPTY_MODEL_NOT_A_VALID_AUDIT');
  // Header-only exports are valid for an empty, isolated test schema: the
  // comparator must classify missing tables rather than silently reporting PASS.
  console.log(JSON.stringify(compare(modelExport.rows,physicalExport.rows,config.schema),null,2));
}
if (require.main===module) main(process.argv.slice(2));
module.exports={parseCSV,parseCSVWithHeader,compare,normType,normDefault};
