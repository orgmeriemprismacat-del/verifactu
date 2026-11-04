'use strict';
// WEB enrollment SMTP identity migration. No DB, SMTP, HTTP or secret access.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');

let checks = 0;
function check(value, message) {
  assert.ok(value, message);
  checks++;
}
const writers = [
  'enviarInscripcio.php', 'enviarInscripcioAfiliat.php',
  'enviarInscripcioPack.php', 'enviarInscripcioTaller.php',
  'enviarInscripcioBescanvia.php'
];
for (const file of writers) {
  const s = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'ajax', file)), 'utf8');
  check(!s.includes('inscripcions@prisma.cat'), file + ': no legacy enrollment from/to');
  check(!s.includes('resguard.secretaria@prisma.cat'), file + ': no legacy archive destination');
  check(s.includes('inscripcions@formacio.prisma.cat'), file + ': new enrollment identity');
  check(s.includes('resguard.secretaria@formacio.prisma.cat'), file + ': new resguard destination');
  check(!s.includes('autentificacioInscripcioCopiaInscripcions'), file + ': no obsolete SMTP credential parameter');
  check(!/\$usernameInsc\b|\$passwordInsc\b/.test(s), file + ': no obsolete SMTP credentials');
  check(s.includes("'autentificacioInscripcio'"), file + ': uses existing Secretaria credentials');
  check(/new MailSMTPComvive\(\s*\$username\s*,\s*\$password/.test(s),
    file + ': sends with Secretaria credentials');
  check(s.includes('secretaria@prisma.cat'), file + ': existing Secretariat identity retained');
}
const transport = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'MailSMTPComvive.php')), 'utf8'
);
check(transport.includes("$this->mailer->Subject = '[DEV · ' . $subject . ']'"),
  'redirect prefix is transport-only, original subject preserved');
check(transport.includes("$this->mailer->setFrom($correuFrom, $nomFrom)"),
  'visible From remains independently selected, not overridden by SMTP credentials');
check(transport.includes("$this->mailer->addAddress($devRecipient"),
  'redirect uses configured test recipient, not the original external recipient');
console.log('WEB enrollment mail domain/credentials: ' + checks + ' PASS / 0 FAIL (no DB/SMTP)');
