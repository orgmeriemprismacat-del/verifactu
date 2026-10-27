'use strict';

// Test-only source contract. Checks the *actual* unified QA gate against the
// unchanged owner workflow (#1288); no DB, network, migration or process spawn.
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const gate = read('sif/tests/run-uc078-uc080-composition-gate.sh');
const owner = read('.github/workflows/uc078-composed-offline.yml');
const runnerPattern = /sif\/tests\/run-[a-z0-9-]+\.php/g;
const ownerPaths = [...owner.matchAll(
  /^\s*(?:run:\s*)?php(?:\s+-n)?\s+(sif\/tests\/run-[a-z0-9-]+\.php)\s*$/gm
)].map(m => m[1]);

const blockStart = gate.indexOf('# FULL CHECKOUT ONLY:');
const blockEnd = gate.indexOf('# Exact, unmodified owner QA scripts', blockStart);
const phpOnlyEnd = gate.indexOf("if [[ \"${1:-}\" == '--php-only' ]]");
const fullGate = blockStart >= 0 && blockEnd > blockStart
  ? gate.slice(blockStart, blockEnd) : '';
const composed = [...fullGate.matchAll(runnerPattern)].map(m => m[0]);
const nativeNode = [
  'sif/tests/uc078-composed-runtime-preflight.test.cjs',
  'sif/tests/uc078-composed-preflight-mutations.test.cjs',
  'sif/tests/uc036-manifest-coverage.test.cjs',
];
const assert = (condition, label) => {
  if (!condition) throw new Error('UC078 composed gate: ' + label);
  console.log('[PASS] ' + label);
};
const hasSameSet = (a,b) => a.length === b.length
  && new Set(a).size === a.length
  && new Set(b).size === b.length
  && a.every(x => b.includes(x));

assert(blockStart >= 0 && blockEnd > blockStart, 'owner test phase exists');
assert(phpOnlyEnd >= 0 && phpOnlyEnd < blockStart, 'partial checkout explicitly skips full gate');
assert(ownerPaths.length === 18 && hasSameSet(composed, ownerPaths),
  'all 18 original #1288 PHP runners remain scheduled exactly once');
assert(fullGate.includes('php -n sif/tests/run-uc078-download-composed-no-db.php'),
  'strict ID and private custody run without PHP extensions');
assert(fullGate.includes('php -l "$test"') && fullGate.includes('php "$test"'),
  'every remaining owner runner gets syntax check and execution');
assert(nativeNode.every(x => gate.includes('node --check ' + x)
  && gate.includes('node ' + x)), 'all three owner Node scripts are checked and run');
assert(nativeNode.every(x => fs.statSync(path.join(root, x)).isFile()),
  'the three owner Node scripts are present in checkout');
assert(gate.includes('run-uc080-signed-denial-http-no-db.php')
  && gate.includes('run-uc078-uc080-real-hmac-http-no-db.php'),
  'both independent signed HTTP paths remain in local gate');
const uc078OwnerRunners = [
  'run-uc078-recipient-pdf-only-no-db.php',
  'run-uc078-document-invoice-binding-no-db.php',
  'run-uc078-invoice-scope-aliases-no-db.php',
  'run-uc078-scope-projection-types-no-db.php',
  'run-uc078-download-scope-no-db.php'
];
assert(uc078OwnerRunners.every(x => gate.includes('sif/tests/' + x)),
  'all five UC078 format, UUID and typed-scope regressions are scheduled');
const uc080OwnerRunners = [
  'run-uc080-document-access-no-db.php',
  'run-uc080-hmac-claim-no-db.php',
  'run-uc080-real-hmac-no-db.php',
  'run-uc080-signed-denial-http-no-db.php',
  'run-uc080-http-errors-no-db.php',
  'run-uc080-unresolved-attempt-http-no-db.php',
  'run-uc080-sif-audit-writer-no-db.php'
];
assert(uc080OwnerRunners.every(x => gate.includes('sif/tests/' + x)),
  'all seven UC080 durable-audit and real-HMAC regression owners are scheduled');
assert(!/(^|\n)\s*(?:php|bash|sh)\s+[^\n]*--apply\b/m.test(gate)
  && !/(^|\n)\s*(?:mysql|mysqldump|migrate|ftp)\b/m.test(gate),
  'no destructive or data-mutating commands in executable gate');
assert(gate.includes('set -euo pipefail'), 'gate stops on first failing test');
console.log('UC-078 combined owner QA gate contract: 12 PASS, 0 FAIL');
