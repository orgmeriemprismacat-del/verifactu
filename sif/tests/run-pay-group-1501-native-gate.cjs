'use strict';
/**
 * PAY-DEV / UC-016: native, read-only release gate for the 1501 render path.
 *
 * Runs ONLY syntax and source-contract tests; it never contacts WEB/PAY,
 * opens MySQL, consumes an access cookie, or initiates a bank operation.
 * Requires PHP 8.4+ and Node.js 22+ on the machine running this gate.
 *
 * node sif/tests/run-pay-group-1501-native-gate.cjs
 */
const {spawnSync} = require('node:child_process');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');

const phpFiles = [
  'web/app/Curs.php',
  'sif/private/checkout-release/Curs.php',
  'web/app/EdicioPack.php',
  'sif/private/checkout-release/EdicioPack.php',
  'web/app/ConnexioBBDD_PreparedStatment.php',
  'sif/private/checkout-release/ConnexioBBDD_PreparedStatment.php',
  'web/public/pagina_pagament_grup_automatic.php',
  'sif/private/checkout-release/pagina_pagament_grup_automatic.php',
  'web/public/ajax/mostrar_pagina_pagament_grup_automatic.php',
  'sif/private/checkout-release/ajax/mostrar_pagina_pagament_grup_automatic.php',
];
const contractTests = [
  'sif/tests/run-pay-curs-double-close-no-db.cjs',
  'sif/tests/run-pay-group-1501-diagnostics-no-db.cjs',
  'sif/tests/run-pay-group-page-mirror-no-db.cjs',
]; 
const phpTests = [
  'sif/tests/run-pay-group-readonly-duplicate-close-no-db.php',
  'sif/tests/run-pay-pack-info-render-no-db.php',
];

function run(command, args, name) {
  const result = spawnSync(command, args, {
    cwd: root,
    encoding: 'utf8',
    windowsHide: true,
    timeout: 30000,
    maxBuffer: 1024 * 1024,
    env: process.env,
  });
  if (result.stdout) process.stdout.write(result.stdout);
  if (result.stderr) process.stderr.write(result.stderr);
  if (result.error || result.signal || result.status !== 0) {
    // Failure is a build/test failure, never a reason to reattempt payment.
    const reason = result.error ? result.error.code || result.error.name
      : result.signal || `exit=${result.status}`;
    throw new Error(`${name} failed (${reason})`);
  }
}

try {
  for (const file of phpFiles) {
    run(process.env.PHP_BINARY || 'php', ['-l', file], `PHP lint: ${file}`);
  }
  for (const file of phpTests) {
    run(process.env.PHP_BINARY || 'php', [file], `PHP native no-DB regression: ${file}`);
  }
  for (const file of contractTests) {
    run(process.execPath, [file], `Source contract: ${file}`);
  }
  console.log(`PAY GRUP/PACK 1501 native gate: ${phpFiles.length} PHP lint + ${phpTests.length} PHP regressions + ${contractTests.length} contract suites PASS (no DB/HTTP/FTP)`);
} catch (e) {
  console.error(`PAY GRUP 1501 native gate: FAIL (${e.message})`);
  process.exitCode = 1;
}
