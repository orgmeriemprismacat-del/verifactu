'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// UC-107: narrow, driver-free regression for legacy enrollment confirmations.
// It does not execute SQL, use secrets, call HTTP or run final E2E tests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..', 'ajax');
const variants = [
  ['mostrar_confirmacio_inscripcio_automatic.php', 'PagamentCursAutomatic'],
  ['mostrar_confirmacio_taller_automatic.php', 'PagamentTallerAutomatic'],
];
let assertions = 0;
for (const [file, consumer] of variants) {
  const source = fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
  assert.match(source, /Uc107ConfirmationTokenV2::decode\(/); assertions++;
  assert.match(source, /Uc107ConfirmationTokenV2\.php/); assertions++;
  assert.doesNotMatch(source, /LegacyPaymentToken::decode\(/); assertions++;
  assert.match(source, /PayBrowserAccess::token\(/); assertions++;
  assert.match(source, /SELECT IDPAG FROM inscripcions WHERE ID=\?/); assertions++;
  assert.match(source, /\$stmt->bind_param\(["']i["'],\s*\$original_?[Ii]d\)/); assertions++;
  assert.match(source, /\$stmt->store_result\(\)/); assertions++;
  // PHP mysqli_stmt exposes both the num_rows property and method alias.
  // Check the cardinality decision, not an unsupported API distinction.
  assert.match(source, /\$stmt->num_rows(?:\(\))?\s*!==\s*1/); assertions++;
  assert.match(source, new RegExp('new ' + consumer + '\\(\\$idPag,\\s*\\$original_?[Ii]d\\)'));
  assertions++;
  assert.match(source, new RegExp('new ' + consumer + '\\(')); assertions++;
}
console.log('UC107 confirmation mysqli contract: PASS ' + assertions + '/' + assertions);
