'use strict';
// UC-118 parity with CURS/PACK. No real MySQL, SMTP, HTTP, PAY or PHP server.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const read = (rel) => fs.readFileSync(sourcePath(path.join(__dirname, '..', rel)), 'utf8');
const group = read('DescompteGrup.php');
const entry = read('ajax/enviaDades_DescompteGrup.php');
const credentials = read('inc/Uc118GroupSmtpCredentialsReader.php');
const smtp = read('MailSMTPComvive.php');
const begin = group.indexOf('public function enviarDades(');
const end = group.indexOf('private function __prepararMsgLlargAlumne(', begin);
assert.ok(begin >= 0 && end > begin, 'group writer exists');
const w = group.slice(begin, end);
const idpag = w.indexOf('$connexio->reserveIdPag()');
const commit = w.indexOf('$connexio->commitTransaction()');
const first = w.indexOf('new MailSMTPComvive(');
let checks = 0;
const check = (yes, reason) => { assert.ok(yes, reason); ++checks; };
check(w.indexOf('UC118_GROUP_SMTP_DEV_CONFIG_UNAVAILABLE') > 0 &&
      w.indexOf('UC118_GROUP_SMTP_DEV_CONFIG_UNAVAILABLE') < idpag,
  'DEV mail mode and test mailbox checked before IDPAG');
check(w.indexOf('Uc118GroupSmtpCredentialsReader::read(') < idpag,
  'WEB.params credentials read before IDPAG');
check(credentials.includes('SELECT TIPUS, VALOR FROM params WHERE TIPUS IN (?, ?)') &&
      credentials.includes("'autentificacioInscripcioCopiaInscripcionsFormacio'") &&
      credentials.includes("'autentificacioInscripcio'") &&
      credentials.includes('CURRENT_TIMESTAMP'),
  'current Formacio and Secretaria SMTP profiles are read from WEB.params');
check(!w.includes('WEB_SMTP_USERNAME') && !w.includes('WEB_SMTP_PASSWORD') &&
      !w.includes('SIF_SMTP_USERNAME') && !w.includes('SIF_SMTP_PASSWORD'),
  'no replacement of original DB credentials by environment variables');
check(smtp.includes('$this->mailer->Username = $username;') &&
      smtp.includes('$this->mailer->Password = $password;') &&
      smtp.includes("if ($devMode === 'redirect')"),
  'Comvive transport still uses DB credentials and safe DEV redirection');
check(w.indexOf('$completedGroupToken = $this->groupEnrollmentCommittedToken(') < idpag,
  'replay returns original committed token without a second enrollment');
check(commit > idpag && first > commit,
  'all network SMTP is post-COMMIT');
check(w.includes('Uc118Uc091GroupHandoff::stageBeforeCommit(') &&
      w.includes('$uc107GroupBatch->confirmPersisted($uc107LastGroupId);'),
  'original commercial and UC107 commit/ACK remain intact');
check(!/^[ \t]*\$stmt->fetch\(\);[ \t]*$/gm.test(w),
  'no fetch() after INSERT in enrollment or postcommit auxiliary writes');
check((w.match(/new MailSMTPComvive\(/g) || []).length === 10,
  'all 10 original static SMTP call sites preserved (6 + 4 per group member)');
check((w.match(/groupAssertCommittedBeforeSmtp\(\);\s*\$\w+\s*=\s*new MailSMTPComvive\(/g) || []).length === 10,
  'every SMTP send directly guarded by acknowledged COMMIT');
check((w.match(/groupRequireSmtpAccepted\(/g) || []).length === 10,
  'every SMTP result still verified; no fake acceptance');
check(w.includes('UC118_GROUP_POSTCOMMIT_AUX_REVIEW class=') &&
      w.includes('UC118_GROUP_POSTCOMMIT_MAILING_INSERT_FAILED') &&
      w.includes('UC118_GROUP_POSTCOMMIT_LOCATION_INSERT_FAILED'),
  'postcommit auxiliary DB failure does not suppress subsequent original notices');
for (const label of ['CONTACT_SHORT_INTERNAL','CONTACT_RESERVE','CONTACT_SECRETARIA',
  'STUDENT_RESERVE','STUDENT_SECRETARIA','CONTACT_ARCHIVE','CONTACT_RESERVE_COPY',
  'CONTACT_RECEIPT','STUDENT_RESERVE_COPY','STUDENT_RECEIPT']) {
  check(w.includes("$groupMailStage = '" + label + "'"), 'fixed SMTP stage ' + label);
}
check(w.includes('UC118_GROUP_POSTCOMMIT_REVIEW stage=') &&
      w.includes("'REVIEW_REQUIRED'") &&
      w.includes("'SMTP_ACCEPTED'"),
  'failed/accepted SMTP recorded in same durable journal without automatic resend');
check(w.includes('NOTIFICATION_JOURNAL') &&
      w.includes('NOTIFICATION_REVIEW'),
  'journal update failures distinguishable from actual SMTP failures');
check(w.includes('X-Prisma-Enrollment-Mail-Mode: ') &&
      w.includes('X-Prisma-Enrollment-Mail-Handoff: ') &&
      w.includes('NOT_SENT') && w.includes('SMTP_FAILURE_REVIEW') &&
      w.includes('TRANSPORT_ACCEPTED_NOT_DELIVERED'),
  'only DEV exposes a non-secret handoff status, never final delivery');
check(entry.includes('ob_start(static function (string $body)') &&
      entry.includes('UC118_GROUP_SMTP_DEV_CONFIG_UNAVAILABLE') &&
      entry.includes('http_response_code(503)'),
  'HTTP 503 cannot be silently converted to HTTP 200 by early whitespace');
check(entry.includes('recuperar_confirmada') &&
      entry.includes('consultarInscripcioConfirmada('),
  'read-only recovery supported, without duplicate SMTP/IDPAG');
check(w.includes('return $hashIdPag;') &&
      w.includes('catch (Throwable $postCommitError)'),
  'postcommit mail errors do not force repeated enrollment');
for (const sqlStage of ['BEGIN_TRANSACTION','INSERT_GROUP_ATTEMPT','INSERT_RESPONSIBLE',
  'INSERT_PARTICIPANT','INSERT_PARTICIPANT_LOCATION','UC091_STAGE','BUSINESS_COMMIT']) {
  check(w.includes("$groupSqlStage = '" + sqlStage + "'"), 'SQL stage ' + sqlStage);
}
check(w.includes('UC118_GROUP_SQL_FAILURE stage=') &&
      w.includes('mysqli_sql_exception') &&
      w.includes('sqlstate='),
  'bounded diagnostic logs SQL stage, errno and SQLSTATE, without statement or PII');
check(!w.includes('inscripcions@prisma.cat') && !w.includes('resguard.secretaria@prisma.cat'),
  'GRUP internal enrollment messages no longer use legacy recipients');
check(w.includes('inscripcions@formacio.prisma.cat') &&
  w.includes('resguard.secretaria@formacio.prisma.cat') && w.includes('secretaria@prisma.cat'),
  'GRUP uses Formacio internally, with separate Secretaria sender');
check(!credentials.includes("'autentificacioInscripcioCopiaInscripcions'") && credentials.includes("'autentificacioInscripcioCopiaInscripcionsFormacio'"),
  'GRUP reader never falls back to the old SMTP profile key');
check(w.includes("try { $connexio->closeStmt(); }") &&
  w.includes('UC118_GROUP_POSTCOMMIT_AUX_STMT_CLOSE_REVIEW'),
  'auxiliary mysqli failure drains pending result before notification journal');
console.log('UC118 GROUP SMTP parity: ' + checks + ' PASS / 0 FAIL (source-only)');
