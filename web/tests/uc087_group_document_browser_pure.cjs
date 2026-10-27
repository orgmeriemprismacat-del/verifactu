'use strict';
// PREPARED ONLY. Native Node/browser execution remains expressly deferred.
// Run later: node web/tests/uc087_group_document_browser_pure.cjs
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(__dirname + '/../js1619773569/mostrarDescompteGrup.min.js', 'utf8');
new vm.Script(source); // Syntax only; never execute page/network code.
const from = source.indexOf('function validarNifNieAlumne(');
const to = source.indexOf('function validarDocumentAlumneGrup()', from);
assert.ok(from >= 0 && to > from);
const context = vm.createContext({});
vm.runInContext(source.slice(from,to), context);
const countries = ['ES','FR','DE','GF','SE','IE'];
let checks = 0;
for (const [number,type,country,valid] of [
    ['12345678Z','DNI','ES',true], ['12345678A','DNI','ES',false],
    ['00000015s','DNI','es',true], ['00000015\u017f','DNI','ES',false],
    ['００００００１５S','DNI','ES',false],
    ['12\t345\n678 z','DNI','ES',true],
    ['X1234567L','NIE','ES',true], ['Y1234567X','NIE','ES',true],
    ['Z1234567R','NIE','ES',true], ['Z1234567A','NIE','ES',false],
    ['Z1234567R','DNI','ES',false], ['12345678Z','NIE','ES',false],
    ['12345678Z','DNI','FR',false], ['ABC','PASSAPORT','FR',true],
    ['ab.cd/12-34','DOC_ID_ESTRANGER','DE',true],
    ['A'.repeat(30),'ALTRE_ACREDITATIU','FR',true],
    ['A'.repeat(31),'PASSAPORT','FR',false],
    ['AB','PASSAPORT','FR',false], ['AB_CD','PASSAPORT','FR',false],
    ['ABC','PASSAPORT','GF',true], ['ABC','PASSAPORT','ZZ',false], ['ABC','PASSAPORT','',false],
    ['ABC','DNI','ES',false], ['ABC','UNKNOWN','FR',false],
    ['AB1234','PASSAPORT','\u017fe',false], ['AB1234','PASSAPORT','\u0131e',false],
    ['AB1234','PASSAPORT','e\u017f',false], ['AB\u017f1234','PASSAPORT','FR',false],
]) {
    assert.equal(context.validarDocumentGrup(number,type,country,countries) === '',valid,
        'Typed group student document format');
    checks++;
}
console.log('UC087 GRUP browser pure document: ' + checks + ' PASS / 0 FAIL');
