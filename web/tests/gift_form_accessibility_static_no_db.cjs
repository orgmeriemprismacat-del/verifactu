'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const read = p => fs.readFileSync(path.join(__dirname, '..', p), 'utf8');
for (const [file,count] of [['app/RegalCurs.php',13],['app/BescanviaRegal.php',12],['app/InscripcioCurs.php',1]]) {
  const source = read(file);
  assert.equal(source.split('PrismaFormFields::control(').length-1,count,file);
  assert.ok(source.includes("require_once __DIR__ . '/PrismaFormFields.php';"),file);
}
for (const [file,count] of [['public/js1619773569/mostrarRegal.min.js',1],['public/js1619773569/mostrarBescanvia.min.js',4]]) {
  const source = read(file);
  assert.equal(source.split('PrismaDynamicFields.input(').length-1,count+1,file);
  assert.ok(source.includes('PrismaDynamicFields.input(name, inputId, "dni_erroni", {legacy: true, maxlength: 30})'), file + ': shared typed document generator');
}
assert.equal(read('app/InscripcioCurs.php').split('PrismaFormFields::selector(').length-1,1);
assert.equal(read('app/BescanviaRegal.php').split('PrismaFormFields::selector(').length-1,3);
const deployment = JSON.parse(fs.readFileSync(path.join(__dirname, '../../sif/config/pay-domain-deployment.json'), 'utf8'));
assert.ok(deployment.webRuntimeFiles.includes('PrismaFormFields.php'), 'renderer packaged');
console.log('REGAL static form renderer wiring PASS');
