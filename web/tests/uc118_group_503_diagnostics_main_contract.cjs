'use strict';
// UC118 · GRUP POST 503 safe observability on the mainline that already handles 409.
// Static contract only; no PHP, MySQL, SMTP or HTTP is exercised.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const php = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'public', 'ajax',
  'enviaDades_DescompteGrup.php')), 'utf8');

function has(re, message) { assert.match(php, re, message); }
has(/UC118_GROUP_POST_REJECTED trace=/, '409 existing diagnostics preserved');
has(/UC118_GROUP_SUBMIT_REJECTED trace=/, '503 private diagnostic log');
has(/\$groupRequiresReconciliation = \$groupSubmitStage === 'ENROLLMENT'/, 'pending classification scoped to enrollment');
has(/\$groupReason === 'UC107_ATTEMPT_REVIEW_REQUIRED'/, 'pending classification requires UC107 root');
has(/X-Prisma-Group-Error: UC107_GROUP_PENDING_RECONCILIATION/, 'typed public error without PII');
has(/http_response_code\(503\)/, 'unsafe pending attempt retains 503 and no automatic 409 replay');
has(/X-Prisma-Group-Trace:/, 'opaque trace header');
has(/getenv\('SIF_ENV'\) === 'development'/, 'stage and reason only in DEV');
has(/\$groupKnownReasons = array_fill_keys\(array\(/, 'reason allowlist');
has(/'UNCLASSIFIED'/, 'unknown errors are not rendered raw');
has(/\$groupCause->getPrevious\(\)/, 'bounded traversal of nested exceptions');
has(/basename\(str_replace\(/, 'origin file basename only');
has(/http_response_code\(503\);/, 'status remains unavailable');
has(/Error: no es pot confirmar la inscripcio; revisa el seu estat abans de repetir-la/, '503 response kept');
has(/recuperar_confirmada/, 'no re-post automatic recovery kept');
has(/consultarInscripcioConfirmada\(/, 'read-only recovery remains available');
has(/Uc118GroupPresentedQuoteGate::verify\(/, 'UC118 offer acceptance intact');
has(/Uc118Uc091GroupHandoff::verifyPost\(/, 'UC091 signed quote check intact');
has(/\$groupSubmitStage = 'GROUP_SESSION'/, 'group session checkpoint');
has(/\$groupSubmitStage = 'READ_ONLY_RECOVERY'/, 'recovery checkpoint');
has(/\$groupSubmitStage = 'SESSION_SAVE'/, 'session persistence checkpoint');
const p503 = php.indexOf("error_log('UC118_GROUP_SUBMIT_REJECTED trace='");
const pGeneric = php.lastIndexOf("// No exposar detalls SMTP", p503);
const pStatus = php.indexOf("http_response_code(503)", p503);
assert.ok(pGeneric > 0 && pGeneric < p503 && p503 < pStatus,
  'bounded diagnostics execute only in generic 503 catch branch');
console.log('UC118 group 503 diagnostics: 21 static checks PASS; no HTTP/DB/SMTP test');
