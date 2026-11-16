'use strict';
// PAY group payment read-only Error 1501 diagnostic contract.
// This test never uses a real bearer, checkout browser, DB or SMTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {createHash} = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const file = 'ajax/mostrar_pagina_pagament_grup_automatic.php';
const canonical = fs.readFileSync(path.join(root, 'web/public', file), 'utf8');
const privateCopy = fs.readFileSync(path.join(root, 'sif/private/checkout-release', file), 'utf8');
const release = JSON.parse(fs.readFileSync(
  path.join(root, 'sif/private/checkout-release/release-manifest.json'), 'utf8'));
let checks = 0;
const check=(v,msg)=>{assert.ok(v,msg);++checks;};
check(canonical === privateCopy,
  'WEB/PAY private reader is identical byte-for-byte');
const match = release.files.filter(x=>x.path===file);
check(match.length === 1, 'one canonical entry in private release manifest');
check(match[0].sha256 === createHash('sha256').update(privateCopy, 'utf8').digest('hex'),
  'private release SHA-256 identifies the exact PHP source bytes');
for(const phase of [
  'ACCESS_TOKEN', 'WEB_DB_CONNECT', 'ENCRYPTION_KEY_READ',
  'TOKEN_DECODE', 'ENROLLMENT_SCOPE', 'VIEW_RENDER'
]) check(canonical.includes("'"+phase+"'"), 'private diagnostic phase '+phase);
check(canonical.includes('PAY_GROUP_VIEW_1501 trace='),
  'exception logs an opaque correlation ID');
check(canonical.includes("header('X-Prisma-Pay-Group-Trace: '"),
  'client receives an opaque header reference, not backend internals');
check(canonical.includes("'GROUPED_PAYMENT_KEY_UNAVAILABLE' => 'KEY_NOT_UNIQUE_OR_MISSING'"),
  'missing or conflicting active key classified without secret');
check(canonical.includes("'GROUPED_PAYMENT_LEGACY_LINK_REVIEW_REQUIRED' => 'LEGACY_LINK_DISABLED'"),
  'cutover legacy V1 link restriction classified');
check(canonical.includes("'Token de pagament no vàlid.' => 'TOKEN_INVALID'"),
  'invalid MAC/ciphertext classified');
check(canonical.includes("'GROUP_VIEW_SCOPE_NOT_FOUND' => 'GROUP_SCOPE_NOT_FOUND'"),
  'no matching group is a distinguishable internal reason');
check(canonical.includes("'PACK_VIEW_SCOPE_NOT_FOUND' => 'PACK_SCOPE_NOT_FOUND'"),
  'no matching pack is a distinguishable internal reason');
check(canonical.includes("'GROUPED_VIEW_BALANCE_UNAVAILABLE' => 'GROUP_BALANCE_INVALID'"),
  'bad financial read is a distinguishable internal reason');
check(canonical.includes("http_response_code(400)") &&
  canonical.includes("http_response_code($e->getCode() === 404 ? 404 : 503)"),
  'invalid token is an HTTP denial; other failures are not HTTP 200');
check(canonical.includes("else echo missatgeError('1501');"),
  'existing private 1501 error UI remains unchanged');
check(!/error_log\([^;]*\$_GET|error_log\([^;]*\$_POST|error_log\([^;]*\$encr/.test(canonical),
  'no URL bearer, POST body or token is logged');
check(!/error_log\([^;]*\$e->getMessage\(\)/.test(canonical),
  'untrusted exception message and SQL text are never logged');
check(canonical.includes("' site=' . $origin . ' line=' . $originLine"),
  'private failure log includes allowlisted source basename and line');
check(canonical.includes("basename((string) $e->getFile())") &&
      canonical.includes("in_array($originName, $safeFiles, true)"),
  'private source location is basename-only and allowlisted');
check(canonical.includes("if ($e instanceof Error)") &&
      canonical.includes("'LEGACY_PREPARE_FALSE'"),
  'a legacy false mysqli prepare is diagnosed without raw SQL');
check(canonical.includes("'UNDEFINED_FUNCTION'") &&
      canonical.includes("'MISSING_CLASS'") &&
      canonical.includes("'UNDEFINED_METHOD'"),
  'PHP Error classification uses only fixed reason codes');
check(!canonical.includes("error_log($e->getFile()") &&
      !canonical.includes("error_log($e->getMessage()"),
  'private absolute source paths and untrusted messages remain unlogged');

const courseSource = fs.readFileSync(path.join(root, 'web/app/Curs.php'), 'utf8');
const coursePrivate = fs.readFileSync(
  path.join(root, 'sif/private/checkout-release/Curs.php'), 'utf8');
check(courseSource === coursePrivate,
  'Curs PAY private and WEB canonical copies are byte-for-byte identical');
const courseFallback = courseSource.indexOf("else $dates = '0=1';");
const initialQuery = courseSource.indexOf('$consultaHoresPreu = "SELECT HORES, CURS_ESCOLAR');
check(courseFallback > 0 && initialQuery > courseFallback,
  'empty enrollment-days config becomes a false SQL predicate before original query');
check(courseSource.includes("if ( $stmtHoresPreu->num_rows > 0 )") &&
      courseSource.includes('else {\n            $cnsHoresLastEd'),
  'original next-edition fallback still handles the no-open-offer path');
check(release.files.filter(x=>x.path==='Curs.php').length===1,
  'one Curs entry in private PAY manifest');
check(release.files.find(x=>x.path==='Curs.php').sha256 ===
      createHash('sha256').update(coursePrivate, 'utf8').digest('hex'),
  'Curs private source matches SHA256 in release manifest');
check(canonical.includes("if (!$stmt)") &&
  canonical.includes("'GROUPED_PAYMENT_KEY_QUERY_UNAVAILABLE'"),
  'failed key mysqli prepare is safely classified');
check(canonical.includes("'MYSQLI_STMT_ALREADY_CLOSED'") &&
  canonical.includes("'mysqli_stmt object is already closed'"),
  'already-closed mysqli statement has a fixed non-sensitive reason');
check(canonical.includes("($frame['class'] ?? '') !== 'ConnexioBBDDSTMT'") &&
  canonical.includes("($frame['function'] ?? '') !== 'closeStmt'"),
  'source trace selects only legacy closeStmt frames');
check(canonical.includes("in_array($callerName, $safeFiles, true)") &&
  canonical.includes("callsite=") &&
  canonical.includes("$callerName . ':' . $callerLine"),
  'the failing closeStmt caller and its line are logged only if allowlisted');
check(!canonical.includes("json_encode($e->getTrace()") &&
  !canonical.includes("$frame['args']") &&
  !canonical.includes('traceToString()'),
  'diagnostic never logs stack arguments, stack dumps or raw exception text');
const closeWrapper = fs.readFileSync(path.join(
  root, 'web/app/ConnexioBBDD_PreparedStatment.php'), 'utf8');
const privateCloseWrapper = fs.readFileSync(path.join(
  root, 'sif/private/checkout-release/ConnexioBBDD_PreparedStatment.php'), 'utf8');
check(closeWrapper === privateCloseWrapper,
  'legacy stmt wrapper WEB and PAY private sources are identical');
const closeEntries = release.files.filter(x => x.path === 'ConnexioBBDD_PreparedStatment.php');
check(closeEntries.length === 1 &&
  closeEntries[0].sha256 === createHash('sha256').update(privateCloseWrapper, 'utf8').digest('hex'),
  'legacy stmt wrapper has exactly one matching PAY manifest SHA-256');
check(canonical.includes('setGroupedReadOnlyDuplicateCloseRecovery(true)') &&
  canonical.includes('setGroupedReadOnlyDuplicateCloseRecovery(false)') &&
  canonical.includes('} finally {'),
  'group payment GET alone enables the narrowly scoped compatibility in finally');
check(closeWrapper.includes('private static bool $groupedReadOnlyDuplicateCloseRecovery = false') &&
  closeWrapper.includes('catch (Error $error)') &&
  closeWrapper.includes("str_contains($error->getMessage(), 'mysqli_stmt object is already closed')") &&
  closeWrapper.includes('throw $error;'),
  'duplicate close is only tolerated when grouped read-only scope is enabled');
check(closeWrapper.includes('debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)') &&
  closeWrapper.includes('PAY_GROUP_VIEW_ALREADY_CLOSED_STMT_RECOVERED caller=') &&
  !closeWrapper.includes('debug_print_backtrace('),
  'read-only compatibility logs one allowlisted argument-free caller');
console.log('PAY GRUP 1501 private diagnostic: '+checks+' PASS / 0 FAIL (no DB/HTTP)');
