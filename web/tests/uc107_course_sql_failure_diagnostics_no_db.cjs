'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(
  path.join(__dirname, '../public/ajax/enviarInscripcio.php'), 'utf8'
);
const stages = [
  'UC107_LOCK_AND_RECEIPT',
  'UC107_CLAIM_AND_RESERVATION',
  'IDPAG_RESERVED',
  'COURSE_ALERT_SELECT',
  'SMTP_CREDENTIALS',
  'PRECOMMIT_SMTP',
  'BUSINESS_TRANSACTION_BEGIN',
  'INSCRIPCIONS_INSERT',
  'POST_INSERT_SNAPSHOTS',
  'UC107_RECEIPT_COMPLETION',
  'BUSINESS_COMMIT',
  'UC106_POSTCOMMIT_ACK',
  'POSTCOMMIT_SMTP',
  'POSTCOMMIT_MAILING_SELECT',
  'POSTCOMMIT_POBLACIONS_SELECT',
  'POSTCOMMIT_AUTH_SELECT',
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
assert.match(source, /http_response_code\(409\)/);
console.log('UC107 CURS SQL diagnostic: source-contract PASS (no DB/HTTP/SMTP)');
