'use strict';
// Audits the authenticated DEV-only read-only PACK/GRUP preflight.
// No network, mail, database, enrollment, payment or filesystem writes.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const script = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'scripts', 'preflight-course-dev.php')), 'utf8');
const access = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'ajax', 'dev-course-preflight.php')), 'utf8');
const pack = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'ajax', 'enviarInscripcioPack.php')), 'utf8');
const group = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'DescompteGrup.php')), 'utf8');
const reader = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'inc', 'Uc118GroupSmtpCredentialsReader.php')), 'utf8');
let pass=0;
function check(x,why){assert.ok(x,why);++pass;}
check(access.includes('WEB_DEV_PREFLIGHT_TOKEN') && access.includes('hash_equals('),
  'existing HTTP preflight still requires the private bearer in POST');
check(access.includes("getenv('SIF_ENV') !== 'development'") &&
  access.includes("web-dev.prisma.cat"),
  'HTTP entrypoint is restricted to WEB-DEV');
check(access.includes("($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'"),
  'only POST executes the DB preflight');
check(access.includes('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED'),
  'the preflight cannot be reached by direct unauthenticated include');
check(script.includes("PHP_SAPI !== 'cli' && !defined('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED')"),
  'the script itself rejects arbitrary web invocation');
for(const name of ['params','group_enrollment_attempts','respGrups','inscripcions','idpag_sequence','packs','info_pack']){
  check(script.includes("'"+name+"'"),'checks required WEB table: '+name);
}
for(const gate of ['GO_PACK_GROUP_READONLY_PREREQUISITES_DEV',
 'GO_PACK_GROUP_SMTP_QA_CONFIGURATION_ONLY']){
  check(script.includes("'"+gate+"'"),'gate exists '+gate);
}
for(const key of ['pack_group_smtp_profile_formacio_unique',
 'pack_group_smtp_profile_secretaria_unique',
 'pack_group_smtp_profiles_readonly_checked',
 'pack_group_dev_mail_redirect_qa',
 'pack_group_enrollments_innodb',
 'group_attempt_journal_innodb',
 'group_responsible_innodb',
 'idpag_counter_not_behind_legacy']){
  check(script.includes("'"+key+"'"),'fixed status key '+key);
}
const block=script.slice(script.indexOf('// UC-015/UC-118 read-only acceptance'),
                             script.indexOf("if ($db instanceof mysqli) {\n    $db->close();"));
check(block.includes('SELECT TIPUS, COUNT(*) AS n FROM params'),
  'profile count query returns no secrets');
check(!block.includes('SELECT VALOR') && !block.includes('SELECT *'),
  'never returns SMTP passwords or all columns');
check(!/\\b(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|TRUNCATE)\\s+(?:INTO|TABLE|FROM|[a-z_])/i.test(block),
  'preflight has no mutating SQL statements');
check(block.includes("'autentificacioInscripcioCopiaInscripcionsFormacio'") &&
  block.includes("'autentificacioInscripcio'"),
  'uses exact current CURS-equivalent SMTP profile keys');
check(!block.includes("'autentificacioInscripcioCopiaInscripcions'"),
  'no fallback to the old profile');
check(block.includes("($profileCounts['autentificacioInscripcioCopiaInscripcionsFormacio'] ?? 0) === 1")
  && block.includes("($profileCounts['autentificacioInscripcio'] ?? 0) === 1"),
  'both profiles require exactly one currently active row');
check(script.includes("&& $checks['pack_group_dev_mail_redirect_qa']"),
  'live QA readiness requires safe SMTP redirect');
check(!block.includes('send()') && !block.includes('reserveIdPag('),
  'preflight never sends SMTP or creates IDPAG');
check(pack.includes("$tipusParam = 'autentificacioInscripcioCopiaInscripcionsFormacio'"),
  'PACK writer chooses the Formacio copy credential');
check(group.includes("['autentificacioInscripcioCopiaInscripcionsFormacio']"),
  'GRUP writer chooses the same credential');
check(reader.includes("SELECT TIPUS, VALOR FROM params WHERE TIPUS IN (?, ?)"),
  'actual group sender continues reading WEB.params credentials');
check(script.includes("'GO_PRODUCTION' => false"),
  'no preflight can authorize production');
// Mirror all eight tables that the GRUP writer actually checks before IDPAG.
for(const table of [
  'respGrups', 'inscripcions', 'poblacions_validar',
  'group_enrollment_attempts', 'curs', 'preu',
  'descomptes_grup', 'uc091_group_quote_snapshot'
]){
  check(script.includes("'"+table+"'"), 'preflight metadata query includes '+table);
  check(script.includes("'group_required_' . $groupTable . '_innodb'"),
    'each GRUP dependency has an explicit boolean engine verdict');
}
check(script.includes("'group_attempt_journal_present'"),
  'distinguishes an absent journal from a non-InnoDB one');
check(script.includes("'group_all_required_tables_innodb'"),
  'reports one combined engine gate for the complete writer dependency set');
check(script.includes("'pack_group_enrollments_innodb', 'group_all_required_tables_innodb'"),
  'PACK/GRUP readiness cannot pass when a required GRUP dependency is not InnoDB');
check(script.includes("if (!$ready) {") &&
      script.includes("$checks['group_all_required_tables_innodb'] = false;"),
  'all-eight engine gate fails closed on any missing or wrong-engine table');
console.log('UC015 UC118 authenticated read-only DEV preflight: '+pass+' PASS / 0 FAIL (source-only)');
