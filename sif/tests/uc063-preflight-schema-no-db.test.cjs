'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const sifRoot = path.resolve(__dirname, '..');
const read = (relative) => fs.readFileSync(path.join(sifRoot, relative), 'utf8');
const preflight = read('scripts/preflight-redsys-course.php');

const dependencies = [
  {
    table: 'redsys_signed_callback_evidence',
    owner: 'src/Service/RedsysCoursePaymentStatusService.php',
    migration: 'database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql',
  },
  {
    table: 'redsys_verified_intent_retirement',
    owner: 'src/Repository/RedsysPaymentIntentRepository.php',
    migration: 'database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql',
  },
];

let passed = 0;
function check(label, test) {
  try {
    test();
    console.log('[PASS] ' + label);
    passed += 1;
  } catch (error) {
    console.error('[FAIL] ' + label + ': ' + error.message);
    process.exitCode = 1;
  }
}

for (const { table, owner, migration } of dependencies) {
  const gate = table + '_table';
  check(table + ' registered as initially unavailable', () => {
    assert.ok(preflight.includes("'" + gate + "' => false,"));
  });
  check(table + ' checked on the SIF connection', () => {
    assert.ok(preflight.includes("$checks['" + gate + "'] = tableExists($sifDb, '" + table + "');"));
  });
  check(table + ' consumed by the canonical code', () => {
    assert.ok(read(owner).includes(table));
  });
  check(table + ' has its additive migration in the source tree', () => {
    assert.ok(read(migration).includes('CREATE TABLE IF NOT EXISTS ' + table));
  });
}

check('preflight fails closed for missing prerequisites', () => {
  assert.ok(preflight.includes('$failed = array_keys(array_filter($checks'));
  assert.ok(preflight.includes("'ok' => count($failed) === 0"));
  assert.ok(preflight.includes('exit(count($failed) === 0 ? 0 : 1);'));
});

check('preflight requires mbstring for internal HMAC authentication', () => {
  assert.ok(preflight.includes("'internal_api_mbstring_available' => function_exists('mb_strlen')"));
});
check('canonical authenticator actually uses mb_strlen', () => {
  assert.ok(read('src/Service/InternalApiAuthenticator.php').includes('mb_strlen('));
});
check('preflight requires OpenSSL for Redsys signatures', () => {
  assert.ok(preflight.includes("'redsys_openssl_available' => function_exists('openssl_encrypt')"));
});
check('canonical Redsys validator uses OpenSSL', () => {
  assert.ok(read('src/Service/RedsysSignatureValidator.php').includes('openssl_encrypt('));
});

console.log(passed + '/13 static no-DB contract checks passed');
