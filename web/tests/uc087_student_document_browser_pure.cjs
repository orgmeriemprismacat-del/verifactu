'use strict';
// Pure browser DNI/NIE regression across CURS, USOC and PACK.
// No PHP, browser UI, SQL, Redsys, AEAT or manual authenticity check.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..', '..');
const scripts = [
  'web/js1619773569/mostrarInscripcions.min.js',
  'web/js1619773569/mostrarInscripcionsAfiliats.min.js',
  'web/js1619773569/mostrarInscripcioPack.min.js'
];
const cases = [
  ['DNI valid','12345678Z','DNI',true],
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
let count = 0;
for (const filename of scripts) {
  const script = fs.readFileSync(path.join(root, filename), 'utf8');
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
  assert.ok(script.includes('function validarPass() {'));
  assert.ok(script.includes('number.length > 30'));
  assert.ok(script.includes("const issuer = ($('#pais_emissor_document').val()"));
}
console.log('UC087 student document browser regression: '+count+'/36 PASS (isolated pure JS, no PHP/MySQL/browser).');
