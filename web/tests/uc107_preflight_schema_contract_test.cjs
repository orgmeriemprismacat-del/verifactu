'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC107 · PENDENT FINAL. Static contract only; NO PHP or DB execution.
// Run in the final integration package with the approved MYSQL 8 test env.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const source = fs.readFileSync(sourcePath(path.join(__dirname, '../scripts/preflight-uc107-readonly.php')), 'utf8');
let checks = 0;
function has(label, value) {
    assert.ok(source.includes(value), label + ': ' + value);
    checks += 1;
}
function ordered(label, ...steps) {
    let position = -1;
    for (const step of steps) {
        const at = source.indexOf(step, position + 1);
        assert.ok(at > position, label + ': ' + step);
        position = at;
    }
    checks += 1;
}
has('CLI-only entry', "PHP_SAPI !== 'cli'");
has('only approved development schema', "'development' => 'web_dev'");
has('only approved preproduction schema', "'preproduction' => 'web_pre'");
has('no production mapping', "$expected[$environment] ?? null");
has('no persistent database handle', "!str_starts_with($host, 'p:')");
has('WEB database configured centrally', 'WebDatabaseConfig::read()');
has('physical schema read on same connection', 'SELECT DATABASE() AS selected_schema');
has('checks MySQL session autocommit', '@@autocommit AS autocommit_flag');
has('metadata only table engine check', 'information_schema.TABLES');
has('metadata only columns check', 'information_schema.COLUMNS');
has('metadata only primary key check', 'information_schema.STATISTICS');
has('enrollment table required', "'inscripcions'");
has('UC107 receipt journal required', "'uc107_enrollment_receipt'");
has('UC106 independent journal required', "'course_enrollment_attempt_journal'");
has('shared IDPAG sequence required', "'idpag_sequence'");
has('recovery audit migration inspectable', "'uc107_confirmation_reissue_audit'");
assert.doesNotMatch(source,/uc106_campus_enrollment_binding/, 'UC106 manual mapping table cannot gate V2');checks++;
has('all four core tables must be InnoDB', "required_tables_innodb");
has('required academic and receipt columns are inspected', "'INSC CURS','IDPAG'");
has('request hash must be a single-column PRIMARY', "=== ['REQUEST_HASH']");
has('UC106 attempt id must be single-column PRIMARY', "=== ['ATTEMPT_ID']");
has('recovery audit request hash is unique alone',
    "in_array(['REQUEST_HASH'], $auditIndexes, true)");
has('original academic WEB owner column required', "'INSC CURS','IDPAG','USUARI'");
has('V2 audit columns checked',
    "'REQUEST_HASH', 'CHANNEL', 'ENROLLMENT_ID', 'TOKEN_SHA256'");
has('no manual verification field is necessary', "'recovery_columns_present' => false");
has('required future recovery columns checked',
    "'recovery_columns_present' => false");
has('recovery fingerprint must be unique',
    "'recovery_audit_request_hash_unique' => false");
assert.doesNotMatch(source,/campus_binding_enrollment_id_unique|campus_binding_innodb/, 'no obsolete binding checks');checks++;

has('checks initialization without reading counter number', "SELECT EXISTS(SELECT 1 FROM idpag_sequence WHERE ID=1)");
has('unknown schema metadata fails closed', 'PREFLIGHT_TABLE_RESULT_INVALID');
has('non-ASCII database contents are never printed', "'checks' => $checks");
has('recovery preflight requires real metadata even if flag off', "'recovery_metadata_compatible_for_future_activation'");
has('recovery flag is an observation, not an activation', "'recovery_flag_currently_enabled' => $recoveryEnabled");
has('never authorizes E2E', "'execute_final_tests' => false");
has('never activates recovery', "'activate_recovery_flag' => false");
has('never applies migrations', "'apply_migrations' => false");
has('never authorizes deploy', "'deploy_or_merge' => false");
has('never authorizes payments or tax', "'real_payment_or_fiscal_operations' => false");
has('recovery enabled requires audit and enrollment metadata, not a binding engine', '(!$recoveryEnabled || $recoveryMetadataCompatible)');
ordered('schema identity before reading UC107 metadata',
    'WebDatabaseConfig::read()',
    'SELECT DATABASE() AS selected_schema',
    'information_schema.TABLES',
    'information_schema.COLUMNS',
    'information_schema.STATISTICS',
    'idpag_sequence WHERE ID=1',
    "'schema_compatible_for_deferred_core_tests'");
const phpCode = source.split('\n').filter(line =>
    !/^\s*(?:\/\/|\/\*|\*|\*\/)/.test(line)).join('\n');
assert.doesNotMatch(phpCode,
    /\b(?:INSERT\s+INTO|UPDATE\s+[a-z_]+\s+SET|DELETE\s+FROM|ALTER\s+TABLE|CREATE\s+TABLE|DROP\s+TABLE|TRUNCATE\s+TABLE|REPLACE\s+INTO)\b|\b(?:GET_LOCK|RELEASE_LOCK)\s*\(/i,
    'preflight must not modify the database or acquire business mutexes');
checks += 1;
assert.doesNotMatch(phpCode, /\b(?:mail|curl_exec|issueInvoice|registerPayment)\s*\(/i,
    'preflight has no external messaging or payment side effects');
checks += 1;
console.log('UC107 metadata preflight contract: '+checks+
    ' structural checks PASS (NO PHP/MySQL/E2E execution)');
