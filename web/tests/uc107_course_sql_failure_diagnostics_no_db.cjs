'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(
  path.join(__dirname, '../public/ajax/enviarInscripcio.php'), 'utf8'
);
const stages = [
  'UC107_LOCK_AND_RECEIPT',
  'UC107_START_RECEIPT',
  'UC106_JOURNAL_START',
  'IDPAG_ALLOCATION',
  'UC106_JOURNAL_IDPAG',
  'UC107_RECEIPT_IDPAG',
  'IDPAG_RESERVED',
  'COURSE_ALERT_SELECT',
  'SMTP_CREDENTIALS',
  'PRECOMMIT_SMTP_COPY',
  'PRECOMMIT_SMTP_SECRETARIA',
  'PRECOMMIT_SMTP_NOTIFICATION',
  'BUSINESS_TRANSACTION_BEGIN',
  'INSCRIPCIONS_INSERT',
  'INSCRIPCIONS_INSERT_EXECUTE',
  'POST_INSERT_SNAPSHOTS',
  'UC107_RECEIPT_COMPLETION',
  'BUSINESS_COMMIT',
  'UC106_POSTCOMMIT_ACK',
  'POSTCOMMIT_SMTP',
  'POSTCOMMIT_MAILING_SELECT',
  'POSTCOMMIT_POBLACIONS_SELECT',
  'POSTCOMMIT_AUTH_SELECT',
  'POSTCOMMIT_AUTH_FEUSOC',
  'POSTCOMMIT_SMTP_FEUSOC',
  'POSTCOMMIT_SMTP_SECRETARIA',
  'POSTCOMMIT_SMTP_STUDENT',
  'CLOSE_AFTER_COMMIT'
];
for (const stage of stages) {
  assert.ok(source.includes("$uc107SqlStage = '" + stage + "';"), stage);
}
const catchBlock = source.slice(source.indexOf('catch(Throwable $e) {'));
assert.match(catchBlock, /\$e instanceof mysqli_sql_exception/);
assert.match(catchBlock, /UC107_SQL_FAILURE stage=/);
assert.match(catchBlock, /\$e->getCode\(\)/);
assert.match(catchBlock, /getSqlState/);
assert.doesNotMatch(
  catchBlock.split('UC107_SQL_FAILURE stage=')[1].split(');')[0],
  /getMessage|\$_POST|\$keyEncr|\$documentacio/
);
assert.match(source, /\$uc107Attempt->recordIdpag\(\(int\) \$idPag\)/);
assert.match(source, /\$uc107Attempt->complete\(\(int\) \$idPag/);
assert.match(source, /\$connexio->commitTransaction\(\)/);
assert.match(source, /Uc107CourseFailureDiagnostic::respond\(\$uc107Diagnostic\)/);
assert.match(source, /\$enrollmentTransactionCommitted = true/);
assert.match(source, /bind_param\("dssssssssssssssssdsssdssdds"/);
console.log('UC107 CURS SQL diagnostic: source-contract PASS (no DB/HTTP/SMTP)');
