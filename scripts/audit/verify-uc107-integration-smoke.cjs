#!/usr/bin/env node
'use strict';
// Tests only the read-only auditor with SYNTHETIC files; never a UC107 runtime test.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const { entries, inspect } = require('./verify-uc107-integration.cjs');

const root = fs.mkdtempSync(path.join(os.tmpdir(), 'uc107-static-gate-'));
let asserted = 0;
try {
  const grouped = new Map();
  for (const entry of entries) {
    if (!grouped.has(entry.path)) grouped.set(entry.path, []);
    grouped.get(entry.path).push(...entry.all);
  }
  for (const [relative, needles] of grouped) {
    const file = path.join(root, relative);
    fs.mkdirSync(path.dirname(file), { recursive: true });
    fs.writeFileSync(file, [...new Set(needles)].join('\n') + '\n');
  }
  const complete = inspect(root);
  assert.equal(complete.static_gate, 'NO_STATIC_BLOCKERS_OBSERVED'); asserted++;
  assert.equal(complete.counts.matched, entries.length); asserted++;
  assert.equal(complete.environment_verified, false); asserted++;
  assert.equal(complete.final_tests_executed, false); asserted++;
  assert.equal(complete.deployment_authorized, false); asserted++;
  const successfulCli = spawnSync(process.execPath, [path.join(__dirname, 'verify-uc107-integration.cjs'), root], { encoding: 'utf8' });
  assert.equal(successfulCli.status, 0); asserted++;
  assert.equal(JSON.parse(successfulCli.stdout).counts.matched, entries.length); asserted++;

  // The old Moodle username equality must be a post-merge dependency regression.
  const portal = path.join(root, 'intranet-alumne/pagaments-cursos.php');
  fs.appendFileSync(portal, "\n&& (string)($course['USUARI'] ?? '') === $principal['username'];\n");
  const obsolete = inspect(root);
  assert.equal(obsolete.static_gate, 'BLOCKED'); asserted++;
  assert.deepEqual(obsolete.checks.filter(c => c.status !== 'STATIC_MATCH').map(c => c.id),
    ['UC107-OWNER-1054-MOODLE-BUTTON']); asserted++;
  assert.equal(obsolete.counts.dependency_regression, 1); asserted++;
  const blockedCli = spawnSync(process.execPath, [path.join(__dirname, 'verify-uc107-integration.cjs'), root], { encoding: 'utf8' });
  assert.equal(blockedCli.status, 2); asserted++;

  // A missing core guard is a STATIC_FAIL, distinct from merged dependency regressions.
  const token = path.join(root, 'web/inc/Uc107ConfirmationTokenV2.php');
  fs.writeFileSync(token, 'legacy decoder\n');
  const broken = inspect(root);
  assert.equal(broken.counts.static_fail, 1); asserted++;
  assert.equal(broken.counts.dependency_regression, 1); asserted++;
  assert.equal(broken.environment_verified, false); asserted++;
  assert.equal(broken.final_tests_executed, false); asserted++;
  // Missing/unreadable files are NOT evidence that an owner's fix is absent.
  fs.unlinkSync(token);
  const unavailable = inspect(root);
  assert.equal(unavailable.counts.unavailable, 1); asserted++;
  assert.equal(unavailable.checks.find(c => c.id === 'UC107-BASE-V2-AUTHENTICATED').status,
    'SOURCE_UNAVAILABLE'); asserted++;
  console.log('PASS ' + asserted + ' synthetic auditor assertions; UC107-FIN-01..17 not run');
} finally {
  fs.rmSync(root, { recursive: true, force: true });
}
