'use strict';
// Safe diagnostics for UC107 PACK 409. No HTTP, SQL, credentials or student data.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');

const php = fs.readFileSync(sourcePath(
  path.join(__dirname, '..', 'ajax', 'enviarInscripcioPack.php')), 'utf8');
const diagnostic = fs.readFileSync(path.join(
  __dirname, '..', 'database', 'diagnostics',
  'WEB_DEV_PACK_UC107_RECURRENCE_409_READ_ONLY_20261105.sql'), 'utf8');

let passed = 0;
function check(ok, label) {assert.ok(ok, label);++passed;}

check(php.includes('UC107_PACK_REVIEW_REQUIRED class='), 'original 409 marker retained');
check(php.includes(". ' stage=' . $uc107PackStage"),
  'allowlisted stage categorizes an unclassified 409 without any student data');
check(php.indexOf("$uc107PackStage = 'ACADEMIC_LOCKS';") <
  php.indexOf("$uc107PackStage = 'ALLOCATE_IDPAG';") &&
  php.indexOf("$uc107PackStage = 'ALLOCATE_IDPAG';") <
  php.indexOf("$uc107PackStage = 'PRE_INSERT_SMTP';") &&
  php.indexOf("$uc107PackStage = 'PRE_INSERT_SMTP';") <
  php.indexOf("$uc107PackStage = 'COMMIT';"),
  'diagnostic stages retain academic, fiscal allocation, SMTP and COMMIT order');
check(php.includes("http_response_code(409);\n\t\techo \"Error: no s'ha pogut confirmar la inscripció."),
  '409 HTTP semantics and user-facing text unchanged');
const catchAt = php.indexOf('catch(Throwable $e) {');
const cleanupAt = php.indexOf('if ($uc107Batch !== null)', catchAt);
const classAt = php.indexOf('$uc107FailureClass = get_class($e);', catchAt);
const codeAt = php.indexOf('$uc107FailureCode = (int) $e->getCode();', catchAt);
const tagAt = php.indexOf('$uc107FailureTag = $e->getMessage();', catchAt);
check(catchAt > 0 && classAt > catchAt && codeAt > classAt && tagAt > codeAt
  && cleanupAt > tagAt, 'logs classify the original Throwable before cleanup');
check(php.includes("preg_match('/^(?:UC087|UC106|UC107|PACK|WEB_DEV_SMTP)_[A-Z0-9_]{1,90}$/D'"),
  'only allowlisted uppercase technical codes may be logged');
check(php.includes("$uc107FailureTag = 'UNCLASSIFIED';"),
  'arbitrary SQL/PHPMailer messages not logged');
const logStart = php.indexOf("error_log('UC107_PACK_REVIEW_REQUIRED class='");
const logEnd = php.indexOf(');', logStart);
const actualLog = php.slice(logStart, logEnd + 2);
check(!actualLog.includes('$e->getMessage()') && !actualLog.includes('$requestId')
  && !actualLog.includes('$idPag') && !actualLog.includes('$email')
  && !actualLog.includes('$documentacio'), 'specific error log has no PII or tokens');
check(/\bSELECT\b/i.test(diagnostic) && !/^(?:\s*)(?:INSERT|UPDATE|DELETE|ALTER|DROP|TRUNCATE|REPLACE|CREATE)\s+/im.test(diagnostic),
  'diagnostic SQL contains only reads');
check(diagnostic.includes('web_dev.uc107_enrollment_receipt')
  && diagnostic.includes('web_dev.course_enrollment_attempt_journal'),
  'queries inspect both recovery journals');
check(diagnostic.includes('IDPAG=2000001'), 'previous known PACK can be reconciled without PII');
console.log('WEB PACK UC107 409 safe diagnostics: ' + passed + ' PASS / 0 FAIL (no DB/HTTP)');
