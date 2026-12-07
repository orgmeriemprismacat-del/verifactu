'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Pure browser DNI/NIE regression across CURS, USOC, PACK and TALLER.
// No PHP, browser UI, SQL, Redsys, AEAT or manual authenticity check.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..', '..');
const scripts = [
  'web/js1619773569/mostrarInscripcions.min.js',
  'web/js1619773569/mostrarInscripcionsAfiliats.min.js',
  'web/js1619773569/mostrarInscripcioPack.min.js',
  'web/js1619773569/mostrarInscripcioTaller.min.js'
];
const cases = [
  ['DNI valid','12345678Z','DNI',true],
  ['DNI lowercase ASCII checksum','00000015s','DNI',true],
  ['DNI Unicode long s must not become S','00000015\u017f','DNI',false],
  ['DNI fullwidth digits are not ASCII','００００００１５S','DNI',false],
  ['DNI ASCII whitespace separators','12\t345\n678 z','DNI',true],
  ['DNI bad checksum','12345678A','DNI',false],
  ['DNI with spaces and dots','12 345.678 z','DNI',true],
  ['NIE X valid','X1234567L','NIE',true],
  ['NIE Y valid','Y1234567X','NIE',true],
  ['NIE Z valid','Z1234567R','NIE',true],
  ['NIE X bad checksum','X1234567A','NIE',false],
  ['NIE Z bad checksum','Z1234567A','NIE',false],
  ['NIE must not parse as DNI','X1234567L','DNI',false],
  ['DNI must not parse as NIE','12345678Z','NIE',false],
  ['Bad NIE prefix','W1234567R','NIE',false],
  ['No type selected','12345678Z','',false]
];
const catalog = fs.readFileSync(sourcePath(path.join(root, 'web/inc/uc087/AeatRecipientCountryCatalog.php')), 'utf8');
const academic = fs.readFileSync(sourcePath(path.join(root, 'web/inc/Uc087StudentDocument.php')), 'utf8');
const excludedIssuers = ['QU','XB','XU','XN','XG'];
const supplement = academic.match(/private const ADDITIONAL_ISSUER_COUNTRIES = \[([^\]]*)\];/);
assert.ok(supplement, 'academic-only ISO issuer supplement must be explicit');
const supplementalIssuers = Array.from(supplement[1].matchAll(/'([A-Z]{2})'/g), match => match[1]);
assert.deepEqual(supplementalIssuers, ['AX','BL','EH','GF','GP','MF','MQ','SJ']);
const issuerCodes = Array.from(new Set([
  ...Array.from(catalog.matchAll(/'([A-Z]{2})' => true/g), match => match[1])
    .filter(code => !excludedIssuers.includes(code)),
  ...supplementalIssuers
]));
assert.equal(issuerCodes.length, 249, 'effective academic ISO issuer list');
assert.ok(issuerCodes.includes('FR') && !issuerCodes.includes('ZZ'));
const issuers = issuerCodes.join(' ');
const forms = ['web/InscripcioCurs.php','web/InscripcioCursAfiliat.php','web/InscripcioPack.php','web/InscripcioTaller.php'];
const loaders = ['web/pagina_inscripcions.php','web/pagina_inscripcio_afiliats.php','web/pagina_inscripcio_pack.php','web/pagina_inscripcio_taller.php'];
for (const form of forms) {
  const source = fs.readFileSync(sourcePath(path.join(root, form)), 'utf8');
  assert.ok(source.includes('Uc087StudentDocument::issuerCountries()'), form + ': issuer catalog must come from PHP validator');
  assert.ok(source.includes('data-uc087-issuer-countries='), form + ': issuer metadata required');
}
for (const loader of loaders) {
  assert.ok(fs.readFileSync(sourcePath(path.join(root, loader)), 'utf8').includes('?ver=pay-9-uc087-confirmation-ack'), loader + ': typed JS cache version required');
}
let count = 0;
let expectedCount = 0;
for (const filename of scripts) {
  const script = fs.readFileSync(sourcePath(path.join(root, filename)), 'utf8');
  expectedCount += cases.length;
  const start = script.indexOf('function validarNifNieAlumne(numero, tipus) {');
  const end = script.indexOf('\nfunction validarNif() {', start);
  assert.ok(start >= 0 && end > start, filename + ': pure validator missing');
  const body = script.slice(start,end);
  assert.ok(body.includes("'Z':'2'"), filename+': Z prefix required');
  assert.ok(body.includes("tipus === 'DNI'") && body.includes("tipus === 'NIE'"));
  const validate = vm.runInNewContext(body+'\nvalidarNifNieAlumne;', Object.create(null));
  for(const [name,number,type,expected] of cases) {
    assert.equal(validate(number,type)==='',expected,filename+': '+name);
    count++;
  }
  const passStart = script.indexOf('function validarPass() {');
  const passEnd = script.indexOf('\nfunction validarPerfils() {',passStart);
  assert.ok(passStart >= 0 && passEnd > passStart, filename+': passport validation missing');
  const foreign = script.slice(passStart,passEnd);
  const passportCases = [
    ['valid passport','AA1234567','FR',true],
    ['valid lowercase issuer','AB-1234','fr',true],
    ['Unicode long s must not become SE issuer','AB1234','\u017fe',false],
    ['Unicode dotless i must not become IE issuer','AB1234','\u0131e',false],
    ['Unicode long s must not become ES issuer','AB1234','e\u017f',false],
    ['Unicode document must stay invalid','AB\u017f1234','FR',false],
    ...supplementalIssuers.map(country => ['academic-only ISO issuer '+country,'AA1234567',country,true]),
    ['minimum length','A1B','FR',true],
    ['maximum length','A'.repeat(30),'FR',true],
    ['too short','AB','FR',false],
    ['too long','A'.repeat(31),'FR',false],
    ['control character','AB\u000B123','FR',false],
    ['invalid country','AA1234567','F1',false],
    ['unknown two-letter country','AA1234567','ZZ',false],
    ['unknown XX country','AA1234567','XX',false],
    ...excludedIssuers.map(country => ['non-country AEAT issuer '+country,'AA1234567',country,false]),
    ['missing catalog metadata','AA1234567','FR',false,''],
    ['empty country','AA1234567','',false],
    ['underscore','AA_12345','FR',false]
  ];
  expectedCount += passportCases.length;
  for (const [label,number,country,valid,allowedIssuers = issuers] of passportCases) {
    let lastError = '';
    const context = {
      $: selector => ({
        val:()=>selector === '#pass' ? number : country,
        attr: name => selector === '#pais_emissor_document' && name === 'data-uc087-issuer-countries' ? allowedIssuers : undefined
      }),
      validacioCampBuit: () => number === '' ? 'Camp obligatori' : '',
      mostrarError: (_,error) => { lastError=error; },
      eliminarError: () => { lastError=''; }
    };
    const validatePassport=vm.runInNewContext(foreign+'\nvalidarPass;',context);
    assert.equal(validatePassport()==='',valid,filename+': '+label);
    count++;
  }
}
console.log('UC087 student document browser regression: '+count+'/'+expectedCount+' PASS (isolated pure JS, no PHP/MySQL/browser).');
