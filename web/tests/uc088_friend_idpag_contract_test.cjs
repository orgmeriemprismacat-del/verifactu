'use strict';

// UC-088 related WEB two-inscription ("descompte amic") entrypoint.
// Source contract only: never opens MySQL, sends SMTP, or posts a payment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.join(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'DescompteAmic.php'), 'utf8');
const connector = fs.readFileSync(path.join(root, 'ConnexioBBDD_PreparedStatment.php'), 'utf8');
let pass = 0;
function check(name, assertion) {
  assertion();
  pass++;
  process.stdout.write('PASS ' + name + '\n');
}

const methodStart = source.indexOf('private function __getNewIdPag()');
const methodEnd = source.indexOf('\n   }', methodStart);
check('IDPAG allocator method found', () => assert.ok(methodStart >= 0 && methodEnd > methodStart));
const method = source.slice(methodStart, methodEnd);

check('shared persistent allocator is called once', () => {
  assert.equal((method.match(/->reserveIdPag\(/g) || []).length, 1);
});
check('no MAX/last inscription IDPAG path', () => {
  assert.doesNotMatch(method, /getLastIdPag|MAX\s*\(|ORDER BY IDPAG/);
  assert.doesNotMatch(source, /"getLastIdPag"/);
});
check('no second allocator inside the operation', () => {
  assert.equal((source.match(/\$this->__getNewIdPag\(\)/g) || []).length, 1);
});
check('allocator is persistent and independent of business transaction', () => {
  assert.match(connector, /function reserveIdPag\(/);
  assert.match(connector, /UPDATE idpag_sequence SET LAST_IDPAG = LAST_INSERT_ID/);
  assert.match(connector, /SELECT RELEASE_LOCK\(\?\)/);
});

const reserve = source.indexOf('$idPag = $this->__getNewIdPag();');
const firstInternalMail = source.indexOf('new MailSMTPComvive(', reserve);
const firstInsert = source.indexOf('$idInsert1 = $this->__insertBD(', reserve);
const secondInsert = source.indexOf('$idInsert2 = $this->__insertBD(', reserve);
check('reservation precedes both internal mail and inserts', () => {
  assert.ok(reserve >= 0 && firstInternalMail > reserve && firstInsert > firstInternalMail);
});
check('both inscriptions reuse the same IDPAG', () => {
  assert.ok(secondInsert > firstInsert);
  assert.match(source.slice(firstInsert, firstInsert + 160), /__insertBD\([^;]*\$idPag, \$urlIdPag/);
  assert.match(source.slice(secondInsert, secondInsert + 160), /__insertBD\([^;]*\$idPag, \$urlIdPag/);
});
check('group payer also reuses the same IDPAG', () => {
  const payerInsert = source.indexOf('$this->__insertRespGrupBD($idPag', secondInsert);
  assert.ok(payerInsert > secondInsert);
});
process.stdout.write('UC-088 friend IDPAG source contract: ' + pass + ' PASS, 0 FAIL (static only)\n');
