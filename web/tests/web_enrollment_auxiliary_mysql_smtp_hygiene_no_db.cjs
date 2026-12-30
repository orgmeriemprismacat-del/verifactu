'use strict';
// WEB legacy enrollment SMTP/MySQL regressions: source-only (no database or SMTP).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
let checks = 0;
const check = (value, why) => { assert.ok(value, why); ++checks; };
const list = [
  ['enviarInscripcioAfiliat.php', 7],
  ['enviarInscripcioTaller.php', 6],
  ['enviarInscripcioBescanvia.php', 6],
];
const samples = new Map();
for (const [name, count] of list) {
  const s = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'ajax', name)), 'utf8');
  samples.set(name, s);
  const copy = "'autentificacioInscripcioCopiaInscripcionsFormacio'";
  const sharedReader = name === 'enviarInscripcioAfiliat.php' ? '$readEnrollmentMail' :
    (name === 'enviarInscripcioBescanvia.php' ? '$loadMailCredentials' : null);
  if (sharedReader) {
    const start = s.indexOf(sharedReader + ' = static function');
    const end = s.indexOf(sharedReader + '(' + copy + ')', start);
    const credentials = s.slice(start, end);
    check(start >= 0 && end > start, name + ' reads the original WEB.params');
    check(credentials.includes('$stmt->store_result()') && credentials.includes('$stmt->num_rows !== 1') &&
      credentials.includes('$stmt->fetch() !== true'), name + ' validates one buffered active profile');
    check(credentials.includes('MailConfig::requireParameterProfile(') && credentials.includes('$connexio->closeStmt()'),
      name + ' validates transport centrally and closes the cursor');
    check(s.includes(sharedReader + "('autentificacioInscripcio')"), name + ' keeps the second account separate');
  } else {
    const profile = s.indexOf("$tipusParam = " + copy + ";");
    const start = s.lastIndexOf('$stmt=$connexio->prepare($cnsParam);', profile);
    const end = s.indexOf('$connexio->closeStmt();', profile);
    const credentials = s.slice(start, end);
    check(start >= 0 && profile > start && end > profile, name + ' reads WEB.params');
    check((credentials.match(/\$stmt->store_result\(\)/g) || []).length === 2 &&
      (credentials.match(/\$stmt->num_rows !== 1/g) || []).length === 2 &&
      (credentials.match(/\$stmt->fetch\(\) !== true/g) || []).length === 2, name + ' validates both active rows');
    check(credentials.includes('$stmt->free_result();') && (credentials.match(/MailConfig::parameterProfile\(/g) || []).length === 2,
      name + ' drains the cursor and validates both transports');
    check(credentials.includes("'autentificacioInscripcio'"), name + ' keeps the second account separate');
  }
  check(!s.includes("'autentificacioInscripcioCopiaInscripcions'"),
    name + ' never falls back to the superseded short-mail key');
  check((s.match(/new MailSMTPComvive\(/g) || []).length === count,
    name + ' preserves all existing PHPMailer construction sites');
}
const usoc = samples.get('enviarInscripcioAfiliat.php');
check(!/\$stmt->fetch\(\);\s*\$connexio->closeStmt\(\);\s*UsocFinancingTariff::freeze/.test(usoc),
  'USOC INSERT into inscripcions never fetches before the academic snapshot');
function noFetchAfterInsert(s, table) {
  const idx = s.indexOf('INSERT INTO ' + table);
  check(idx >= 0, table + ' INSERT exists');
  const tail = s.slice(idx, idx + 500);
  check(!/\$stmt->execute\(\);\s*\$stmt->fetch\(\);/.test(tail),
    table + ' INSERT has no invalid post-INSERT fetch');
}
noFetchAfterInsert(usoc, 'poblacions_validar');
for (const name of ['enviarInscripcioTaller.php', 'enviarInscripcioBescanvia.php']) {
  noFetchAfterInsert(samples.get(name), 'mailing');
  noFetchAfterInsert(samples.get(name), 'poblacions_validar');
}
check(!samples.get('enviarInscripcioBescanvia.php').includes('->num_rows()'),
  'BESCANVIA uses mysqli_stmt num_rows property, never an undefined method');
console.log('WEB auxiliary enrollment SMTP/MySQL hygiene: ' + checks + ' PASS / 0 FAIL (source-only)');
