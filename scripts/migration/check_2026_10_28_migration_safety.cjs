'use strict';

/**
 * Offline contract gate for only the additive migration/audit package.
 * node scripts/migration/check_2026_10_28_migration_safety.cjs
 * Checks syntax/scope properties, NOT MySQL parsing, application or hashes.
 */
const fs=require('node:fs');
const path=require('node:path');
const {withoutComments}=require('./build_model_schema_matrix.cjs');
const root=path.resolve(__dirname,'../..');
const diagnosticPaths=[
  'sif/database/diagnostics/2026_10_28_migration_schema_preflight_readonly.sql',
  'sif/database/diagnostics/2026_10_28_migration_data_pre_postflight_readonly.sql',
  'sif/database/diagnostics/2026_10_28_redsys_receipt_integrity_readonly.sql',
  'web/database/diagnostics/2026_10_28_migration_schema_preflight_readonly.sql',
  'web/database/diagnostics/2026_10_28_migration_data_pre_postflight_readonly.sql',
  'gestio/database/diagnostics/2026_10_28_legacy_staging_schema_readonly.sql',
  'gestio/database/diagnostics/2026_10_28_legacy_staging_data_readonly.sql',
  'scripts/migration/2026_10_28_cross_schema_reconciliation_readonly.sql',
  'scripts/migration/2026_10_28_snapshot_delta_metadata_readonly.sql'
];
const unsafe=/\b(?:INSERT|UPDATE|DELETE|DROP|TRUNCATE|ALTER|CREATE|REPLACE|SET|CALL|EXECUTE|GRANT|REVOKE)\b/i;
const errors=[];
let passed=0;
function check(condition,label) {
  if(!condition) errors.push(label);
  else passed++;
}
function read(name) {
  const file=path.join(root,name);
  if (!fs.existsSync(file)) {errors.push('FILE_MISSING:'+name);return '';}
  return withoutComments(fs.readFileSync(file,'utf8'));
}
for(const file of diagnosticPaths){
  const sql=read(file);
  check(!unsafe.test(sql),'NOT_READ_ONLY:'+file);
  check(/\bSELECT\b/i.test(sql),'MISSING_SELECT:'+file);
}
const webDdl='web/database/migrations/2026_10_28_000001_fact_rels_group_document_unique.sql';
const ddl=read(webDdl);
check(/ALTER\s+TABLE\s+fact_rels\s+ADD\s+UNIQUE\s+KEY/i.test(ddl),'UNEXPECTED_WEB_DDL');
check(!/\b(?:DROP|TRUNCATE|DELETE|UPDATE)\b/i.test(ddl),'WEB_DDL_NOT_ADDITIVE');
const historyPath='sif/database/backfills/2026_10_28_uc011_post_snapshot_claims_guarded.sql';
const history=read(historyPath);
check(/DATABASE\(\)\s*=\s*'sif_dev'/i.test(history),'UC011_MISSING_SCHEMA_GUARD');
check(/@UC011_CLAIMS_REPAIR_APPROVED\s*=\s*'APPROVE_ONLY_HISTORICAL_CLAIMS_DEV'/i.test(history),'UC011_MISSING_APPROVAL');
check(/ESTAT_FACTURA\s*=\s*'HISTORICAL'/i.test(history)
  && /ESTAT_AEAT\s*=\s*'NO_VERIFACTU'/i.test(history),'UC011_MISSING_HISTORICAL_GATE');
check(!/\b(?:DROP|TRUNCATE|DELETE|UPDATE)\b/i.test(history),'UC011_DESTRUCTIVE_SQL');
check(/FIND_IN_SET\('STRICT_ALL_TABLES',\s*@@SESSION\.sql_mode\)\s*>\s*0/i.test(history),
  'UC011_STRICT_MODE_NOT_REQUIRED');
check(/@@SESSION\.foreign_key_checks\s*=\s*1/i.test(history),
  'UC011_FK_CHECKS_NOT_REQUIRED');
check(/NOT\s*\(rf\.ESTAT_FACTURA\s*<=>\s*'HISTORICAL'\)/i.test(history)
  && /NOT\s*\(rf\.ESTAT_AEAT\s*<=>\s*'NO_VERIFACTU'\)/i.test(history)
  && /NOT\s*\(rf\.SOURCE_CHANNEL\s*<=>\s*'MIGRACIO'\)/i.test(history),
  'UC011_NULL_FISCAL_CLASSIFICATION_NOT_BLOCKED');
check(/rf\.IDEMPOTENCY_KEY\s+IS\s+NULL/i.test(history)
  && /c\.IDEMPOTENCY_KEY\s+IS\s+NULL/i.test(history)
  && /NOT\s*\(cf\.IDEMPOTENCY_KEY\s*<=>\s*c\.IDEMPOTENCY_KEY\)/i.test(history),
  'UC011_NULL_LEGACY_IDENTITY_NOT_BLOCKED');
const seqPath='web/database/backfills/2026_10_28_idpag_sequence_postcopy_guarded.sql';
const seq=read(seqPath);
check(/DATABASE\(\)\s*=\s*'web_dev'/i.test(seq),'IDPAG_MISSING_SCHEMA_GUARD');
check(/@IDPAG_POSTCOPY_APPROVED\s*=\s*'APPROVE_IDPAG_SEQUENCE_DEV_ONLY'/i.test(seq),'IDPAG_MISSING_APPROVAL');
check(/GREATEST\(\s*idpag_sequence\.LAST_IDPAG\s*,\s*VALUES\(LAST_IDPAG\)\s*\)/i.test(seq),'IDPAG_NON_MONOTONE');
check(!/\b(?:DROP|TRUNCATE|DELETE)\b/i.test(seq),'IDPAG_DESTRUCTIVE_SQL');
check(/FIND_IN_SET\('STRICT_ALL_TABLES',\s*@@SESSION\.sql_mode\)\s*>\s*0/i.test(seq),
  'IDPAG_STRICT_MODE_NOT_REQUIRED');
check(/@@SESSION\.foreign_key_checks\s*=\s*1/i.test(seq),
  'IDPAG_FK_CHECKS_NOT_REQUIRED');
check(/@@SESSION\.unique_checks\s*=\s*1/i.test(seq),
  'IDPAG_UNIQUE_CHECKS_NOT_REQUIRED');

check(!/^\s*SET\s+@IDPAG_POSTCOPY_APPROVED/im.test(seq),'IDPAG_SELF_AUTHORIZATION');
check(/FROM\s*\(\s*SELECT\s+COALESCE\(MAX\(/i.test(seq),'IDPAG_OUTER_AGGREGATE_SCOPE');
check(/AS\s+src\s+WHERE\s+DATABASE\(\)\s*=\s*'web_dev'/i.test(seq),
      'IDPAG_APPROVAL_MUST_FILTER_AGGREGATE_RESULT');
const webPostflight = read('web/database/diagnostics/2026_10_28_migration_data_pre_postflight_readonly.sql');
const idpagSources=[
  'inscripcions','respGrups','group_enrollment_attempts',
  'course_enrollment_attempt_journal','uc107_enrollment_receipt',
  'uc091_group_quote_snapshot','course_enrollment_pricing_snapshot',
  'course_enrollment_temporal_snapshot',
  'course_enrollment_stacked_coupon_snapshot',
  'usoc_enrollment_contract_quote','usoc_secretary_denial_offer',
  'discount_documentary_projection','discount_documentary_acceptance',
  'usoc_affiliate_enrollment_price_snapshot'
];
for (const table of idpagSources) {
  check(new RegExp('\\bFROM\\s+'+table+'\\b','i').test(seq),
    'IDPAG_SOURCE_ABSENT_FROM_BACKFILL:'+table);
  check(new RegExp('\\bFROM\\s+'+table+'\\b','i').test(webPostflight),
    'IDPAG_SOURCE_ABSENT_FROM_POSTFLIGHT:'+table);
}

const result={checks:passed+errors.length,passed,failed:errors.length,errors,read_only_sql_files:diagnosticPaths.length,
  noDatabaseConnection:true};
console.log(JSON.stringify(result,null,2));
if(errors.length)process.exitCode=1;
module.exports={check,read,diagnosticPaths};
