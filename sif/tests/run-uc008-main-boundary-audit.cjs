#!/usr/bin/env node
'use strict';

// UC-008: read-only source-state audit, not an E2E or GO gate.
// Can run without configuration, database, network or secrets.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const assert = require('node:assert/strict');

const rules = [
  {
    id: 'DEV_DEFAULT_OFF', file: 'intranet/SifIncidentPanelRuntimeGate.php', kind: 'integrated',
    check: s => s.includes("getenv('SIF_INTRANET_INCIDENT_PANEL_ENABLED') === '1'")
      && s.includes("['dev', 'development']") && s.includes('http_response_code(503)'),
  },
  ...['intranet/sif-verifactu.php', 'intranet/ajax/sif/sifIncidents.php', 'intranet/ajax/sif/sifPanelLaunch.php'].map((file, i) => ({
    id: 'EARLY_GATE_' + (i + 1), file, kind: 'integrated',
    check: s => s.includes('::allowRequest(')
      && s.indexOf('::allowRequest(') < s.indexOf('comprovarSessio.php'),
  })),
  {
    id: 'INTRANET_READ_ONLY', file: 'intranet/ajax/sif/sifIncidents.php', kind: 'integrated',
    check: s => s.includes("['summary', 'list', 'view']") && s.includes('in_array($action'),
  },
  {
    id: 'RESTRICTED_BOOTSTRAP', file: 'intranet/inc/comprovarSessio.php', kind: 'integrated',
    check: s => s.includes("'allowed_classes' => [Usuari::class, Text::class]"),
  },
  {
    id: 'ALTERNATE_SYNC_DISABLED', file: 'intranet/scripts/sync-sif-incidents.php', kind: 'integrated',
    check: s => s.includes('exit(2);') && s.indexOf('exit(2);') < s.indexOf("require dirname(__DIR__)"),
  },
  {
    id: 'READ_AJAX_REUSE_AUTHENTICATED_USER', file: 'intranet/ajax/sif/sifIncidents.php', kind: 'candidate', owner: '#1176',
    check: s => s.includes('$sessionUser') && !s.includes("unserialize($_SESSION['usuari'])"),
  },
  {
    id: 'LAUNCH_AJAX_REUSE_AUTHENTICATED_USER', file: 'intranet/ajax/sif/sifPanelLaunch.php', kind: 'candidate', owner: '#1176',
    check: s => s.includes('$sessionUser') && !s.includes("unserialize($_SESSION['usuari'])"),
  },
  {
    id: 'RECOVERY_ROUTE', file: 'sif/public/sif/incidencies/actions.php', kind: 'candidate', owner: '#1176',
    check: s => s.includes("$action === 'recover'") && s.includes('IncidentOperationRecovery'),
  },
  {
    id: 'BYTE_EXACT_ACTOR_BOUND_RECOVERY', file: 'sif/src/Service/IncidentOperationRecovery.php', kind: 'candidate', owner: '#1176',
    check: s => s.includes("hash_equals($key, $row['IDEMPOTENCY_KEY'])") && s.includes('retry_authorized')
      && s.includes('REVIEW_REQUIRED'),
  },
  {
    id: 'PRE_POST_LOCAL_MARKER', file: 'sif/public/sif/incidencies/app.js', kind: 'candidate', owner: '#1176',
    check: s => s.includes('sessionStorage') && s.includes('pending'),
  },
];

// Historical reference objects: record provenance, do not promote or execute.
const references = [
  ['codi-drive/intranet-actual/sif-verifactu.php', 'a9c685846f6400be26d351dd24b15c20ff431ca6'],
  ['codi-drive/intranet-actual/js/sif-verifactu.js', '026de8c82f1aa47f87d9173263fa40a86d524877'],
  ['codi-drive/intranet-actual/SifInternalIncidentClient.php', '36e0a8a1fd40394de981ed776982c4a3dcd2fdde'],
  ['codi-drive/intranet-actual/SifPanelLaunchToken.php', '7222d0b8da795d1fe6608b024327f084c74d0889'],
];

function classify(kind, matched) {
  if (matched) return 'STATIC_MATCH';
  return kind === 'candidate' ? 'PENDING_IN_MAIN' : 'STATIC_FAIL';
}

function gitBlobSha(text) {
  const content = Buffer.from(text, 'utf8');
  return crypto.createHash('sha1').update('blob ' + content.length + '\0').update(content).digest('hex');
}

function main() {
  if (process.argv.includes('--self-test')) {
    assert.equal(gitBlobSha(''), 'e69de29bb2d1d6434b8b29ae775ad8c2e48c5391');
    assert.equal(classify('integrated', true), 'STATIC_MATCH');
    assert.equal(classify('integrated', false), 'STATIC_FAIL');
    assert.equal(classify('candidate', false), 'PENDING_IN_MAIN');
    assert.equal(classify('candidate', true), 'STATIC_MATCH');
    console.log('5 self-test assertions PASS; no project files read');
    return;
  }
  const root = path.resolve(__dirname, '..', '..');
  const read = (file) => {
    const filename = path.join(root, file);
    return fs.existsSync(filename) ? fs.readFileSync(filename, 'utf8') : null;
  };
  const checks = rules.map(rule => {
    const content = read(rule.file);
    const result = classify(rule.kind, content !== null && rule.check(content));
    return { id: rule.id, path: rule.file, result, owner: rule.owner || 'main' };
  });
  for (const [file, expected] of references) {
    const content = read(file);
    checks.push({
      id: 'REFERENCE_BLOB_' + path.basename(file).toUpperCase(), path: file,
      result: content !== null && gitBlobSha(content) === expected ? 'STATIC_MATCH' : 'STATIC_FAIL',
      owner: 'historical-reference',
    });
  }
  const summary = {
    static_matches: checks.filter(x => x.result === 'STATIC_MATCH').length,
    pending_in_main: checks.filter(x => x.result === 'PENDING_IN_MAIN').length,
    static_failures: checks.filter(x => x.result === 'STATIC_FAIL').length,
    runtime_tests_executed: false,
    deployment_authorized: false,
    uc_complete: false,
  };
  console.log(JSON.stringify({ scope: 'UC-008', mode: 'read-only-source-inspection', summary, checks }, null, 2));
  // Expected pending work owned by #1176 is not a false CI regression.
  // A broken already-integrated barrier or altered reference IS a failure.
  if (summary.static_failures !== 0) process.exitCode = 1;
}

main();
