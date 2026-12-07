'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Source-level deployment failure regression only. No PHP, Node CLI, DB,
// HTTP or SMTP execution is required to inspect this function in isolated V8.
function inspectPackSchemaFailure(source) {
  const checks = [];
  const check = (label, passed) => checks.push({label, passed: Boolean(passed)});
  const mainTry = source.indexOf('$requestHash = uc015PackRequestHash($request);');
  const preflight = source.indexOf('Uc087EnrollmentSchemaGuard::assertReady($connexio->connexio);');
  const initialized = source.indexOf('$uc087SchemaPreflightPending = false;');
  check('preflight state starts inactive before the request try',
    initialized >= 0 && initialized < mainTry);
  check('only the schema guard runs while the preflight state is pending',
    /\$uc087SchemaPreflightPending = true;\s*Uc087EnrollmentSchemaGuard::assertReady\(\$connexio->connexio\);\s*\$uc087SchemaPreflightPending = false;/.test(source));
  for (const [label, operation] of [
    ['request lock', '$connexio->reserveNamedLock($packRequestLockName);'],
    ['academic locks', 'Uc107EnrollmentBatchScope::begin('],
    ['receipt claims', '$uc107Batch->startReceipts('],
    ['IDPAG reservation', '$connexio->reserveIdPag('],
    ['enrollment transaction', '$connexio->beginTransaction();'],
    ['SMTP construction', 'new MailSMTPComvive(']
  ]) {
    check('schema preflight precedes ' + label,
      preflight >= 0 && source.indexOf(operation) > preflight);
  }
  const caught = source.lastIndexOf('catch(Throwable $e) {');
  const branch = source.slice(caught).match(/if \(\$uc087SchemaPreflightPending\) \{([\s\S]*?)\n\t\}\n\telse if/);
  const failure = branch ? branch[1] : '';
  check('preflight failures have a distinct catch branch before legacy rendering',
    Boolean(branch) && source.indexOf('if ($uc087SchemaPreflightPending)', caught)
      < source.indexOf('echo missatgeError($e->getCode());', caught));
  check('schema failures return 503 rather than an acknowledged enrollment',
    failure.includes('http_response_code(503);') && !/http_response_code\((?:200|409|422)\)/.test(failure));
  check('response is a safe generic error without database exception text',
    /echo "Error:/.test(failure) && !failure.includes('getMessage(')
      && !failure.includes('$_POST') && !failure.includes('$request'));
  check('preflight failure branch cannot call the SMTP legacy renderer',
    Boolean(failure) && !/missatgeError\s*\(|new\s+Mail|sendMessage\s*\(|startJournal\s*\(|reserveIdPag\s*\(/.test(failure));
  check('schema failure closes its connection before returning an error',
    failure.includes('$connexio->desconectarBD();')
      && failure.indexOf('$connexio->desconectarBD();') < failure.indexOf('http_response_code(503);'));
  check('connection-close errors cannot escape the safe response',
    /catch \(Throwable \$closeFailure\)/.test(failure));
  const cleanup = source.slice(source.lastIndexOf('\nfinally {'));
  check('existing academic-lock release remains in finally',
    cleanup.includes('$uc107Batch->release();'));
  check('existing request-lock release remains conditional in finally',
    cleanup.includes('if ($packRequestLockReserved && isset($connexio))')
      && cleanup.includes('$connexio->releaseNamedLock($packRequestLockName);'));
  return checks;
}

function runPackSchemaFailureRegression(source) {
  const results = inspectPackSchemaFailure(source);
  for (const result of results) {
    if (!result.passed) throw new Error('UC087 PACK schema invariant: ' + result.label);
  }
  const mutations = [
    ['missing initialization', source.replace('$uc087SchemaPreflightPending = false;', '')],
    ['pending state never set', source.replace('$uc087SchemaPreflightPending = true;', '')],
    ['pending state leaks past the guard', source.replace(/(assertReady\(\$connexio->connexio\);\s*)\$uc087SchemaPreflightPending = false;/, '$1')],
    ['false HTTP success', source.replace('http_response_code(503);', 'http_response_code(200);')],
    ['legacy SMTP renderer reintroduced', source.replace("error_log('UC087_PACK_SCHEMA_PREFLIGHT_REFUSED ' . get_class($e));", 'missatgeError($e->getCode());')],
    ['raw database exception exposed', source.replace("error_log('UC087_PACK_SCHEMA_PREFLIGHT_REFUSED ' . get_class($e));", 'echo $e->getMessage();')],
    ['academic cleanup removed', source.replace('$uc107Batch->release();', '')],
    ['request lock cleanup removed', source.replaceAll('$connexio->releaseNamedLock($packRequestLockName);', '')]
  ];
  for (const [label, changed] of mutations) {
    if (changed === source || inspectPackSchemaFailure(changed).every(result => result.passed)) {
      throw new Error('UC087 PACK static test did not reject mutation: ' + label);
    }
  }
  return {checks: results.length, mutations: mutations.length, passed: true};
}

if (typeof module !== 'undefined') {
  module.exports = {inspectPackSchemaFailure, runPackSchemaFailureRegression};
}
if (typeof require !== 'undefined' && require.main === module) {
  const fs = require('node:fs');
  const path = require('node:path');
  const source = fs.readFileSync(sourcePath(path.resolve(__dirname, '..', 'ajax', 'enviarInscripcioPack.php')), 'utf8');
  const result = runPackSchemaFailureRegression(source);
  console.log('UC087 PACK schema failure: ' + result.checks + ' static checks and '
    + result.mutations + ' mutation checks PASS; no PHP/DB/HTTP/SMTP execution.');
}
