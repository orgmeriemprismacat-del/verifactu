'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');

function runGiftDocumentCases(source, assert) {
  const start = source.indexOf('function tipusDocumentRegal()');
  const end = source.indexOf('function mostrarDocumentacio(id)', start);
  assert(start >= 0 && end > start, 'UC087 helper available');
  // Execute the actual browser helpers against a small jQuery DOM double.
  const cases = [
    ['DNI / NIF','12345678Z','ES',true,'12345678Z'],
    ['DNI / NIF','12.345.678-z','ES',true,'12345678Z'],
    ['DNI / NIF','12345678A','ES',false],
    ['DNI / NIF','12345678Z','FR',false],
    ['DNI / NIF','X1234567L','ES',false],
    ['NIE','X1234567L','ES',true,'X1234567L'],
    ['NIE','Y1234567X','ES',true,'Y1234567X'],
    ['NIE','Z1234567R','ES',true,'Z1234567R'],
    ['NIE','X1234567L','FR',false],
    ['NIE','12345678Z','ES',false],
    ['Passaport','ab/123','fr',true,'AB/123'],
    ['Passaport','abc','ES',true,'ABC'],
    ['Passaport','AB','FR',false],
    ['Passaport','A'.repeat(30),'FR',true,'A'.repeat(30)],
    ['Passaport','A'.repeat(31),'FR',false],
    ['Passaport','AB123','',false],
    ['Passaport','AB123','ZZ',false],
    ['Passaport','AB123','QU',false],
    ["Document d'identitat estranger",'ab-12','DE',true,'AB-12'],
    ['Altre document acreditatiu','ab 12','GB',true,'AB 12'],
    ['Altre document acreditatiu','é123','FR',false],
    ['Altre document acreditatiu','-123','FR',false],
    ['Altres','AB123','FR',false],
    ['Passaport','AB123','FR',false,undefined,''],
  ];
  let count = 0;
  for (const [label, raw, country, valid, expected, customCatalog] of cases) {
    const $ = sel => ({
      text(value) { return arguments.length ? this : label; },
      toggleClass() { return this; },
      val: () => sel === '#pais_emissor_document' ? country : raw,
      attr(key, value) { return arguments.length > 1 ? this : (customCatalog === undefined ? 'ES FR DE GB' : customCatalog); },
    });
    const check = new Function('$', 'mostrarError', 'eliminarError', 'let documentacio = "stale";\n' + source.slice(start,end) + '\nreturn {error:validarDocumentRegal(), number:documentacio, data:dadesDocumentRegal()};');
    const result = check($, () => {}, () => {});
    assert((result.error === '') === valid, label + ' / ' + raw + ' / ' + country + ' validity: ' + result.error);
    assert(result.number === (valid ? expected : ''), 'canonical number or cleared stale value');
    if (valid) assert(result.data.pais_emissor_document === country.toUpperCase(), 'issuer case');
    count++;
  }
  return count;
}

const manifest = JSON.parse(fs.readFileSync(path.join(root, 'sif/private/checkout-release/release-manifest.json'), 'utf8'));
const pairs = [
  [
    "web/app/RegalCurs.php",
    "RegalCurs.php"
  ],
  [
    "web/app/BescanviaRegal.php",
    "BescanviaRegal.php"
  ],
  [
    "web/public/js1619773569/mostrarRegal.min.js",
    "js1619773569/mostrarRegal.min.js"
  ],
  [
    "web/public/js1619773569/mostrarBescanvia.min.js",
    "js1619773569/mostrarBescanvia.min.js"
  ],
  [
    "web/public/ajax/enviarInscripcioRegal.php",
    "ajax/enviarInscripcioRegal.php"
  ],
  [
    "web/public/ajax/enviarInscripcioBescanvia.php",
    "ajax/enviarInscripcioBescanvia.php"
  ],
  ["web/public/pagina_regal.php", "pagina_regal.php"],
  ["web/public/pagina_bescanvia.php", "pagina_bescanvia.php"],
  ["web/public/css1619773569/regal.min.css", "css1619773569/regal.min.css"],
  ["web/public/css1619773569/bescanvia.min.css", "css1619773569/bescanvia.min.css"]
];
let total = 0;
for (const [web, mirror] of pairs) {
  const content = fs.readFileSync(path.join(root,web));
  const pay = fs.readFileSync(path.join(root,'sif/private/checkout-release',mirror));
  assert.deepEqual(content,pay,'WEB/PAY mirror');
  const entry = manifest.files.filter(row => row.path === mirror);
  assert.equal(entry.length,1);
  assert.equal(entry[0].sha256,crypto.createHash('sha256').update(pay).digest('hex'));
  if (web.endsWith('.js')) { new Function(content.toString()); total += runGiftDocumentCases(content.toString(),assert); }
}
const read = p => fs.readFileSync(path.join(root,p),'utf8');
for(const p of pairs.slice(0,2).map(p=>p[0])) { const s = read(p); for (const id of ['doc-dni','doc-nie','doc-passaport','doc-estranger','doc-altre','pais_emissor_document','data-uc087-issuer-countries']) assert(s.includes(id),p+' '+id); }
const buy = read('web/app/RegalCurs.php');
assert(buy.includes('Uc087StudentDocument::fromRequest'));
assert(buy.includes('TIPUS_DOCUMENT_COMPRADOR, PAIS_EMISSOR_DOCUMENT_COMPRADOR'));
assert(buy.includes('$existingDocumentType === $buyerType'));
assert(buy.includes('$existingDocumentIssuer === $buyerIssuer'));
const redeem = read('web/public/ajax/enviarInscripcioBescanvia.php');
assert(redeem.includes('Uc087EnrollmentDocumentInput::fromRequest($_POST)'));
assert(redeem.includes('Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($giftDocument)'));
assert(redeem.includes('DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT'));
assert(redeem.includes('$storedDocumentType !== $studentDocumentType'));
assert(redeem.includes('$storedDocumentIssuer !== $studentDocumentIssuer'));
assert(redeem.includes('new Uc107MysqliEnrollmentMutexStore($connexio->connexio, $giftDocument, [], true)'));
assert(redeem.indexOf('Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($giftDocument)') < redeem.indexOf('->isDestinationAvailable('));
assert(redeem.includes('hasMatchingEnrollment($giftIdentity)'));
assert(redeem.includes('UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION'));
const bescanvia = read('web/public/js1619773569/mostrarBescanvia.min.js');
assert(bescanvia.includes("'nif','pass','pais_emissor_document','telf'"));
assert(bescanvia.includes("id === 'pais_emissor_document' && field.prop('readOnly')"));
assert(!bescanvia.includes('ajax/inscripcioDuplicada.php'));
console.log(total+' browser fixture cases passed; mirror hashes and PHP source boundaries checked. No DB/HTTP/PHP execution.');
