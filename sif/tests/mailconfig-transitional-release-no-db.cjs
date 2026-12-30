'use strict';
// Private release copies must remain independently deployable and identical
// for the provider policy. No runtime configuration or network access.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p));
const canonical = read('web/app/MailConfig.php');
for (const p of ['sif/src/Service/MailConfig.php','sif/private/checkout-release/MailConfig.php']) {
  assert.deepEqual(read(p), canonical, p + ' policy must match WEB');
}
const intra = read('intranet/app/MailConfig.php').toString();
for (const value of ['smtp-relay.gmail.com','formacio.prisma.cat']) {
  assert.ok(intra.includes(value) && canonical.toString().includes(value), 'INTRA transport parity');
}
const release = 'sif/private/checkout-release/';
const files = JSON.parse(read(release+'release-manifest.json')).files;
for (const p of ['MailConfig.php','MailSMTPComvive.php','DescompteAmic.php','DescompteGrup.php',
  'RegalCurs.php','inc/Uc118GroupSmtpCredentialsReader.php','ajax/enviarInscripcio.php',
  'ajax/enviarInscripcioAfiliat.php','ajax/enviarInscripcioBescanvia.php','ajax/enviarInscripcioPack.php',
  'ajax/enviarInscripcioTaller.php','realitzaPagamentAutomatic.php','realitzaPagamentRegalAutomatic.php']) {
  assert.equal(files.find(x=>x.path===p)?.sha256, crypto.createHash('sha256').update(read(release+p)).digest('hex'), p);
}
assert.ok(JSON.parse(read('sif/config/pay-web-dependencies.json')).includes('MailConfig.php'), 'private dependency closure');
for (const p of ['CoursePaymentLegacySmtpProfile.php','DiscountSecretaryLegacySmtpProfile.php','NotificationPhpMailerTransport.php']) {
  assert.ok(read('sif/src/Service/'+p).toString().includes("require_once __DIR__ . '/MailConfig.php'"), p);
}
assert.ok(read('sif/scripts/process-course-notification-outbox.php').toString().includes('MailConfig::applyTransport'));
console.log('PASS MailConfig WEB/PAY provider parity, 13 private manifest hashes and PAY dependency closure (source-only)');
