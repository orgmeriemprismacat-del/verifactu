'use strict';
// UC-015 regression contract: source-only. Does not connect to DB, SMTP or PAY.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const source = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'ajax', 'enviarInscripcioPack.php')), 'utf8');
const transport = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'MailSMTPComvive.php')), 'utf8');
let count = 0;
function check(value, reason) { assert.ok(value, reason); ++count; }

const short = source.indexOf("$tipusParam = 'autentificacioInscripcioCopiaInscripcions';");
const main = source.indexOf("$tipusParam = 'autentificacioInscripcio';", short + 1);
const done = source.indexOf('$connexio->closeStmt();', main);
const credentials = source.slice(short, done);
check(short > 0 && main > short && done > main, 'original SMTP credentials preserved and ordered');
check((credentials.match(/\$stmt->store_result\(\)/g) || []).length === 2,
  'each SMTP params SELECT buffers its result');
check(credentials.indexOf('$stmt->free_result();') > short - short
  && credentials.indexOf('$stmt->free_result();') < credentials.indexOf("$tipusParam = 'autentificacioInscripcio';"),
  'drain first SELECT before second execute');
check((credentials.match(/\$stmt->fetch\(\) !== true/g) || []).length === 2,
  'absent or unavailable SMTP credential row is rejected');
check(credentials.includes('PACK_SMTP_CREDENTIALS_UNAVAILABLE') &&
  credentials.includes('SMTP_CREDENTIALS_COPY') && credentials.includes('SMTP_CREDENTIALS_PRIMARY'),
  'fixed-stage and typed missing-credentials diagnostic');

const insert = source.indexOf('$insertBD =');
const commit = source.indexOf('$connexio->commitTransaction()');
const postcommit = source.indexOf('PackEnrollmentPostCommitMailer::deliver(');
check(insert > done && commit > insert && postcommit > commit,
  'three recovery notices stay before academic INSERT, later notices after COMMIT');
check((source.slice(0, insert).match(/new MailSMTPComvive\(/g) || []).length === 3,
  'three pre-INSERT recovery notices preserved');
check((source.slice(commit).match(/new MailSMTPComvive\(/g) || []).length === 1,
  'postcommit batch uses existing mailer, not new unguarded send paths');
check((source.match(/UC015_PACK_PREINSERT_MAIL_REVIEW slot=/g) || []).length === 3,
  'every internal pre-INSERT SMTP result now audited without recipient data');
for (const slot of ['SHORT','RESGUARD','SECRETARIA']) {
  check(source.includes('UC015_PACK_PREINSERT_MAIL_REVIEW slot=' + slot),
    'pre-INSERT mail slot ' + slot);
}
check(source.includes('UC015_PACK_POSTCOMMIT_MAIL_REVIEW') &&
  source.includes('UC015_PACK_MAIL_STATUS pre_failed=') &&
  source.includes("post_mocked=' . $packMailResult['mocked']"),
  'legacy postcommit failure tag and distinct accepted/mock/failed counters retained');
check(source.includes('UC015_PACK_SQL_FAILURE stage=') &&
  source.includes('UC015_PACK_PREINSERT_SMTP_EXCEPTION class='),
  'safe error class, SQL stage and numeric errno diagnostic');
check(!source.includes('obtenirError()') && !source.includes('error_log($e->getMessage())'),
  'no raw PHPMailer/SQL exception strings in new diagnostics');
check(source.includes('X-Prisma-Enrollment-Mail-Mode: ') &&
  source.includes('X-Prisma-Enrollment-Mail-Handoff: ') &&
  source.includes('TRANSPORT_ACCEPTED_NOT_DELIVERED') &&
  source.includes('SMTP_FAILURE_REVIEW') && source.includes('NOT_SENT'),
  'DEV-only handoff states do not promise mailbox delivery');
check(source.includes('ob_start(static function (string $body)'),
  'headers stay mutable after the academic token is echoed');

check(source.includes("'inscripcions@formacio.prisma.cat'") &&
  source.includes("'resguard.secretaria@formacio.prisma.cat'") &&
  source.includes("'inscripcions.prisma@gmail.com'"),
  'originally approved email identities and archive retained');
check(source.includes('$templates->getTemplate_Inscripcions_EnviamentPack(') &&
  source.includes('$templates->getTemplate_Inscripcions_EnviamentPackShort('),
  'original pack mail templates retained');
check(transport.includes("if ($devMode === 'mock')") &&
  transport.includes("if ($devMode === 'redirect')") &&
  transport.includes('$this->mailer->addAddress($devRecipient'),
  'DEV isolation redirects originals to configured QA mailbox');
console.log('UC015 PACK SMTP regression: ' + count + ' PASS / 0 FAIL (source-only, no DB/SMTP)');
