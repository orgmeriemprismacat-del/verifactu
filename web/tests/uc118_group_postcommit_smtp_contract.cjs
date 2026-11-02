'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC118: The legacy WEB writer must never send SMTP before the commercial
// COMMIT, even if the price changes, UC091 staging fails, or a rollback runs.
// This is a source-level regression; MySQL/SMTP E2E tests remain separate.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'DescompteGrup.php')), 'utf8');
const batch = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'inc', 'Uc107EnrollmentBatchScope.php')), 'utf8');
const begin = source.indexOf('public function enviarDades(');
const end = source.indexOf('private function __prepararMsgLlargAlumne(', begin);
assert.ok(begin >= 0 && end > begin, 'real group writer found');
const writer = source.slice(begin, end);
const commit = writer.indexOf('$connexio->commitTransaction();');
const insert = writer.indexOf('INSERT INTO group_enrollment_attempts');
const quote = writer.indexOf('Uc118Uc091GroupHandoff::stageBeforeCommit(');
const email = writer.indexOf('new MailSMTPComvive(');
let checks = 0;
function check(v, label) {assert.ok(v,label); ++checks;}
check(commit > 0 && insert > 0 && quote > insert && commit > quote,
    'immutable WEB quote and enrollment committed atomically');
check(email > commit, 'first SMTP only after COMMIT');
const confirm = writer.indexOf('$uc107GroupBatch->confirmPersisted($uc107LastGroupId);');
check(confirm > commit && confirm < email, 'UC107 receipt confirmation precedes SMTP');
const release = batch.slice(batch.indexOf('public function confirmPersisted('),
  batch.indexOf('public function startReceipts(', batch.indexOf('public function confirmPersisted(')));
check(release.includes('$this->assertOwned();') && release.includes('$this->release();'),
  'UC107 locks are released before potentially slow postcommit SMTP');
const before = writer.slice(0, commit);
const after = writer.slice(commit);
check(!before.includes('new MailSMTPComvive('), 'no irreversible SMTP before COMMIT');
check(!before.includes('groupRequireSmtpAccepted('), 'no mail acceptance required before COMMIT');
check((after.match(/new MailSMTPComvive\(/g)||[]).length === 10,
    'legacy ten SMTP copies and confirmations preserved after COMMIT');
check((after.match(/groupAssertCommittedBeforeSmtp\(\);/g)||[]).length === 10,
    'runtime commit guard invoked before all ten emails');
check((after.match(/groupAssertCommittedBeforeSmtp\(\);\s*\$\w+\s*=\s*new MailSMTPComvive\(/g)||[]).length === 10,
    'runtime commit guard directly precedes each SMTP construction');
check(source.includes('private function groupAssertCommittedBeforeSmtp(): void') &&
    source.includes("throw new LogicException('UC118_GROUP_SMTP_BEFORE_COMMIT_FORBIDDEN')"),
    'guard fails closed until WEB COMMIT acknowledged');
check((after.match(/groupRequireSmtpAccepted\(/g)||[]).length === 10,
    'all ten SMTP results are checked');
check(after.includes("groupEnrollmentNotificationStatus($connexio, $groupRequestKey, 'SMTP_ACCEPTED')"),
    'all postcommit mail accepted -> durable accepted status');
check(after.includes("groupEnrollmentNotificationStatus($connexio, $groupRequestKey, 'REVIEW_REQUIRED')"),
    'failure of postcommit mail -> durable review status');
check(after.includes('catch (Throwable $postCommitError)') &&
    after.includes('return $hashIdPag;'), 'postcommit SMTP failure never repeats enrollment');
check(before.includes('UC118_GROUP_LOCKED_RECHECK_PRE_NOTIFICATION') &&
    before.includes('UC091_GROUP_STAGE_REVIEW_REQUIRED'),
    'pre-notification locked price/staging errors remain reviewable');
check(writer.indexOf('$completedGroupToken = $this->groupEnrollmentCommittedToken(') <
    writer.indexOf('$connexio->reserveIdPag()'),
    'confirmed replay returns before allocating IDPAG');
check(after.includes('$this->groupEnrollmentCommitted = true;'),
    'committed enrollment marker remains before external SMTP');
console.log('UC118 postcommit SMTP contract: ' + checks +
    ' PASS / 0 FAIL; no real SMTP/DB/HTTP');
