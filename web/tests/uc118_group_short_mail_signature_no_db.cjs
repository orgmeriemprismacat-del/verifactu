'use strict';
// Contracte estàtic de la capçalera del correu curt GRUP i el peu legal unificat.
// Sense BD, SMTP, xarxa ni dades personals.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = (relative) => fs.readFileSync(relative.startsWith('web/')
  ? sourcePath(path.join(root, relative))
  : path.join(root, relative), 'utf8');
let checks = 0;
const check = (truth, message) => { assert.ok(truth, message); checks++; };
const headings = {
  'dadesContacteCentre.php': 'Dades de contacte',
  'dadesCursCentre.php': 'Dades del curs',
  'dadesAlumnesCentre.php': 'Dades dels alumnes',
  'dadesAlumneCentre.php': 'Alumne [NUM]'
};
for (const [name, heading] of Object.entries(headings)) {
  const web = read('web/app/templates/dades/' + name);
  const pay = read('sif/private/checkout-release/templates/dades/' + name);
  check(web === pay, name + ': mateixa plantilla WEB/PAY');
  check(!/<h[1-6]\b/i.test(web), name + ': sense capçaleres HTML grans');
  check(web.includes('<strong>' + heading + '</strong></p>'), name + ': etiqueta discreta');
  check(web.includes('font-size:13px'), name + ': mida coherent amb el correu curt');
  check((name === 'dadesAlumnesCentre.php' || web.includes('<div style=')) && web.includes('['), name + ': es conserven blocs i placeholders');
}
const transports = [
  'Mail.php', 'MailSMTP.php', 'MailSMTPComvive.php', 'MailSMTPFile.php'
];
const privacy = 'atencio.usuari@formacio.prisma.cat';
const oldPrivacy = 'atencio.usuari@prisma.cat';
for (const name of transports) {
  const web = read('web/app/' + name);
  const pay = read('sif/private/checkout-release/' + name);
  for (const [channel, text] of [['WEB',web], ['PAY',pay]]) {
    check(text.includes(privacy) && !text.includes(oldPrivacy), channel + '/' + name + ': nou peu legal');
    check(text.includes('$priv'), channel + '/' + name + ': manté el bloc de privacitat');
  }
}
for (const name of ['MailSMTPComvive.php', 'MailSMTPComviveBBCC.php']) {
  const text = read('intranet/app/' + name);
  check(text.includes(privacy) && !text.includes(oldPrivacy), 'INTRANET/' + name + ': nou peu legal');
}
const discount = read('sif/templates/mail/discount-validation/enrollment.php');
check(discount.includes(privacy) && !discount.includes(oldPrivacy), 'SIF: plantilla documental amb nou contacte');
const writer = read('web/app/DescompteGrup.php');
check(writer.includes('$msgPersonaContactCurt = $msgPersContInsc.$msgCursInsc.$msgPersAlumnInsc;'), 'GRUP conserva les tres seccions del correu curt');
check(writer.includes("$correuFromHead = 'inscripcions@formacio.prisma.cat';"), 'GRUP conserva el From de la còpia curta');
check(writer.includes('resguard.secretaria@formacio.prisma.cat'), 'GRUP conserva la còpia de resguard');
console.log('UC118 correu curt + firma: ' + checks + ' PASS / 0 FAIL (sense BD/SMTP)');
