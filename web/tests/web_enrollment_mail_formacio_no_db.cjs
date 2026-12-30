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
  check(s.includes("'autentificacioInscripcioCopiaInscripcionsFormacio'"),
    file + ': use CURS-aligned SMTP profile from WEB.params');
  check(s.includes('$usernameInsc') && s.includes('$passwordInsc'),
    file + ': preserve original enrollment SMTP variables');
  check(s.includes("'autentificacioInscripcio'"),
    file + ': keep separate Secretaria credentials for other messages');
  check(/new MailSMTPComvive\(\s*\$usernameInsc\s*,\s*\$passwordInsc/.test(s),
    file + ': short mail still uses original enrollment credential');
  check(s.includes('secretaria@prisma.cat'), file + ': existing Secretariat identity retained');
}
// GRUP preserves its transaction and separate participant notifications.
const groupWriter = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'DescompteGrup.php')), 'utf8');
const groupReader = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'inc', 'Uc118GroupSmtpCredentialsReader.php')), 'utf8');
check(groupReader.includes("'autentificacioInscripcioCopiaInscripcionsFormacio'") && groupReader.includes("'autentificacioInscripcio'"),
  'GRUP reads Formacio copy account and the separate Secretaria account from WEB.params');
check(!groupReader.includes("'autentificacioInscripcioCopiaInscripcions'"), 'GRUP rejects obsolete SMTP copy profile');
check(groupWriter.includes("['autentificacioInscripcioCopiaInscripcionsFormacio']"), 'GRUP reads the same key as CURS and PACK');
check(groupWriter.includes('inscripcions@formacio.prisma.cat') &&
  groupWriter.includes('resguard.secretaria@formacio.prisma.cat'), 'GRUP internal addresses match CURS');
check(!groupWriter.includes('inscripcions@prisma.cat') &&
  !groupWriter.includes('resguard.secretaria@prisma.cat'), 'GRUP has no obsolete internal addresses');
check((groupWriter.match(/new MailSMTPComvive\(/g) || []).length === 10,
  'GRUP original ten SMTP call sites remain unchanged');
for (const writer of writers) {
  const src = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'ajax', writer)), 'utf8');
  check(!src.includes("'autentificacioInscripcioCopiaInscripcions'"), writer + ': obsolete params key not used');
}
// Keep the later approved environment-specific PACK signed token contract.
const pack = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'ajax', 'enviarInscripcioPack.php')), 'utf8'
);
check(pack.includes("PrismaPayUrls::url('/pagaments/#')") &&
  pack.includes("GroupedPaymentAccessToken::enrollmentSigner('PACK'"),
  'PACK signed DEV/PRE links use the governed fragment');
check(pack.includes("($packPayBase ?? PrismaPayUrls::url('/pagaments/')) . $hashIdPag"),
  'PACK preserves the historical production path and the explicit environment selection');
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
