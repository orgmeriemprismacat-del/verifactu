'use strict';

/**
 * UC-015: one recipient / whole PACK offline regression gate.
 * No database bootstrap, bank request, SMTP, migration, deployment or AEAT.
 * This gate does not certify HTTP, MySQL or Redsys end-to-end behavior.
 * Run: node sif/tests/run-uc015-single-recipient-offline.cjs
 * Plan only: node sif/tests/run-uc015-single-recipient-offline.cjs --list
 */
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const php = process.env.PHP_BINARY || 'php';
const cases = Object.freeze([
  ['node', 'web/tests/uc015_pack_enrollment_writer_contract.cjs'],
  ['node', 'web/tests/uc015_pack_canonical_seam_static_test.cjs'],
  ['node', 'sif/tests/run-uc015-pack-release-no-db.cjs'],
  ['node', 'sif/scripts/check-uc015-pack-release.cjs', '--strict'],
  ['php', 'web/tests/uc015_pack_enrollment_money_no_db.php'],
  ['php', 'web/tests/uc015_pack_enrollment_money_property_no_db.php'],
  ['php', 'web/tests/uc015_pack_fraction_checkout_test.php'],
  ['php', 'web/tests/uc015_pack_billing_confirmation_test.php'],
  ['php', 'web/tests/uc015_gp2_cookie_denial_no_db_test.php'],
  ['php', 'sif/tests/run-uc015-historical-pack-worker-denial-no-db.php'],
  ['php', 'sif/tests/run-uc015-pack-evidence-decimals-no-db.php'],
  ['php', 'sif/tests/run-uc015-pack-sif-input-shape-no-db.php'],
]);

let failed = 0;
for (const [runtime, relative, ...args] of cases) {
  const absolute = path.join(root, relative);
  const command = runtime === 'node' ? process.execPath : php;
  if (process.argv.includes('--list')) {
    console.log(`${runtime} ${relative}${args.length ? ' ' + args.join(' ') : ''}`);
    continue;
  }
  if (!fs.existsSync(absolute)) {
    console.error(`FAIL missing test: ${relative}`);
    failed++;
    continue;
  }
  const result = spawnSync(command, [absolute, ...args], {
    cwd: root,
    env: {
      ...process.env,
      SIF_ENV: 'test',
      SIF_SHARED_RECEIPT_ATOMIC_ENABLED: '0',
      SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED: '0',
      SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED: '0',
    },
    encoding: 'utf8',
    timeout: 120000,
    maxBuffer: 2 * 1024 * 1024,
  });
  const ok = result.status === 0 && !result.error && !result.signal;
  console.log(`${ok ? 'PASS' : 'FAIL'} ${runtime} ${relative}`);
  if (!ok) {
    failed++;
    if (result.error) console.error(result.error.message);
    if (result.stderr) console.error(result.stderr.slice(-2000));
    if (result.stdout) console.error(result.stdout.slice(-2000));
  }
}
if (!process.argv.includes('--list')) {
  console.log(`UC-015 whole PACK / one recipient offline: ${cases.length - failed}/${cases.length} suites PASS`);
  if (failed) process.exitCode = 1;
  console.log('No MySQL/Redsys/SMTP/AEAT execution or production approval is implied.');
}
