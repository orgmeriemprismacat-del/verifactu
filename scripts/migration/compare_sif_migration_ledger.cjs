'use strict';

/**
 * Offline SIF migration ledger verifier: never connects to a database,
 * writes to GitHub, or generates an executable migration batch.
 *
 * Input is a comma-delimited, UTF-8 CSV exported from phpMyAdmin:
 * SELECT MIGRATION_FILE, SHA256, APPLIED_AT
 * FROM sif_schema_migration ORDER BY MIGRATION_FILE;
 *
 * node scripts/migration/compare_sif_migration_ledger.cjs \
 *   --schema=sif_dev --ledger=/private/export_sif_schema_migration.csv
 *
 * Requires the selected repository checkout to be pinned to the SHA
 * recorded with the export. A valid ledger hash does NOT certify DDL;
 * a missing entry does NOT certify that a migration's DDL is absent.
 */
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {parseCSVWithHeader} = require('./compare_model_to_physical.cjs');

const migrationsDir = path.resolve(__dirname,'../../sif/database/migrations');
function audit(namesAndHash, ledger, schema, expectedMainSha) {
  if (!/^(sif_dev|sif_test_rebuild_[a-z0-9_]+)$/.test(schema))
    throw new Error('UNAUTHORIZED_SCHEMA');
  if (expectedMainSha !== undefined && !/^[a-f0-9]{40}$/i.test(expectedMainSha))
    throw new Error('INVALID_BASELINE_SHA');
  if (!Array.isArray(namesAndHash) || namesAndHash.length === 0 || !Array.isArray(ledger))
    throw new Error('INVALID_CATALOG_OR_LEDGER');
  const catalogue = new Map(), applied = new Map();
  for (const row of namesAndHash) {
    if (!/^[A-Za-z0-9_.-]+\.sql$/.test(row.file)
      || !/^[a-f0-9]{64}$/i.test(row.sha256))
      throw new Error('INVALID_CATALOG_ROW');
    if (catalogue.has(row.file)) throw new Error('DUPLICATE_CATALOG_FILE:'+row.file);
    catalogue.set(row.file,row.sha256.toLowerCase());
  }
  for (const row of ledger) {
    const file = String(row.MIGRATION_FILE||'').trim();
    const hash = String(row.SHA256||'').trim().toLowerCase();
    if (!file || !/^[a-f0-9]{64}$/.test(hash))
      throw new Error('INVALID_LEDGER_ROW');
    if (applied.has(file)) throw new Error('DUPLICATE_LEDGER_ROW:'+file);
    applied.set(file,hash);
  }
  const appliedVerified=[], unappliedFileNames=[], hashMismatches=[], ledgerUnknownFiles=[];
  for (const [file,sha] of catalogue) {
    if (!applied.has(file)) unappliedFileNames.push(file);
    else if (applied.get(file)!==sha) hashMismatches.push({
      file, expected:sha,actual:applied.get(file)
    });
    else appliedVerified.push(file);
  }
  for (const [file,sha] of applied) if(!catalogue.has(file))
    ledgerUnknownFiles.push({file,actual_sha256:sha});
  const sorted=s=>s.sort((a,b)=>String(typeof a==='string'?a:a.file)
    .localeCompare(String(typeof b==='string'?b:b.file)));
  [appliedVerified,unappliedFileNames,hashMismatches,ledgerUnknownFiles].forEach(sorted);
  const blocked = hashMismatches.length>0 || ledgerUnknownFiles.length>0;
  return {
    schema, code_baseline_sha:expectedMainSha||'NOT_PINNED_BY_OPERATOR',
    code_only:true, database_connection:false,
    catalogue_count:catalogue.size, ledger_rows:applied.size,
    applied_hash_valid_count:appliedVerified.length,
    missing_from_ledger_count:unappliedFileNames.length,
    hash_mismatch_count:hashMismatches.length,
    unknown_ledger_count:ledgerUnknownFiles.length,
    blocked_by_ledger:blocked,
    applied_hash_valid:appliedVerified, missing_from_ledger:unappliedFileNames,
    hash_mismatches:hashMismatches, unknown_ledger_files:ledgerUnknownFiles,
    next_step:blocked?'STOP: do not run DDL or repair ledger by hand':
      'Physical DDL/CHECK/TRIGGER/FK inspection is still required per file before any DDL',
    warning:'Ledger record checks only filenames/hashes, not DB structure, data, privacy, runtime or execution authorization'
  };
}
function catalogFromFiles(directory) {
  const files=fs.readdirSync(directory).filter(name=>name.endsWith('.sql')).sort();
  return files.map(file=>{
    const full=path.join(directory,file),st=fs.lstatSync(full);
    if(!st.isFile()||st.isSymbolicLink())throw new Error('UNSAFE_MIGRATION_FILE:'+file);
    return {file,sha256:crypto.createHash('sha256').update(fs.readFileSync(full)).digest('hex')};
  });
}
function main(argv) {
  const flags=Object.fromEntries(argv.map(arg=>{
    const m=/^--(schema|ledger|baseline-sha)=(.+)$/.exec(arg);
    if(!m)throw new Error('UNKNOWN_ARGUMENT:'+arg);
    return [m[1],m[2]];
  }));
  if(argv.length!==3||!flags.schema||!flags.ledger||!flags['baseline-sha'])
    throw new Error('Usage: --schema=sif_dev --ledger=/private/ledger.csv --baseline-sha=40hex');
  const csv=parseCSVWithHeader(fs.readFileSync(flags.ledger,'utf8'));
  if (!['MIGRATION_FILE','SHA256'].every(key=>csv.header.includes(key)))
    throw new Error('LEDGER_EXPORT_HEADER_MISMATCH');
  // A header-only export is valid for an empty isolated rebuild schema.
  // Do not misclassify it as a failed import: all catalog files are pending
  // and must be reconciled with physical DDL before execution.
  const report=audit(catalogFromFiles(migrationsDir),csv.rows,flags.schema,flags['baseline-sha']);
  console.log(JSON.stringify(report,null,2));
  if(report.blocked_by_ledger)process.exitCode=2;
}
if(require.main===module)main(process.argv.slice(2));
module.exports={audit,catalogFromFiles,main};
