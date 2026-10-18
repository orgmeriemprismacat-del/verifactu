'use strict';

// UC-016 GRUP. No DB, no HTTP, no Redsys. Tests the actual browser JS helper
// from the canonical web source; do not use codi-drive/original as an oracle.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(
    path.join(__dirname, '../js1619773569/mostrarPagamentGrupAutomatic.min.js'),
    'utf8'
);
const helper = source.match(/function tipusDocumentPagadorGrup\(label\) \{[\s\S]*?\n\}/);
assert.ok(helper, 'Missing canonical GRUP document-type helper');
const classify = vm.runInNewContext('(' + helper[0] + ')');

test('NIF/NIE del pagador declarat i etiqueta historica es mantenen interpretables', () => {
    assert.equal(classify('NIF/NIE del pagador declarat'), 'nif');
    assert.equal(classify("NIF/NIE de l'alumne/a"), 'nif');
    assert.equal(classify('  nif/nie  '), 'nif');
});
test('Document alternatiu i passaport, nou i historic, no es confonen amb NIF', () => {
    assert.equal(classify('Un altre document del pagador declarat'), 'other');
    assert.equal(classify("Una altre documentació de l'alumne/a"), 'other');
    assert.equal(classify("Una altra documentació de l'alumne/a"), 'other');
    assert.equal(classify('Número de passaport'), 'other');
});
test('Selectors absents o malformats fallen tancats sense excepcio', () => {
    for (const value of [undefined, null, '', [], {}, 123, 'DNI', 'altre', '<script>']) {
        assert.equal(classify(value), '');
    }
});
test('El text de pagador nomes es reetiqueta per al token SIF del grup', () => {
    assert.match(source, /if \(\$\('#group_checkout_token'\)\.length\) \{/);
    assert.match(source, /#doc \.element-selected'\)\.text\('NIF\/NIE del pagador declarat'\)/);
    assert.match(source, /#doc #doc-passaport a'\)\.text\('Un altre document del pagador declarat'\)/);
});
test('El nom introduit es presenta com a pagador declarat, no com a titular bancari', () => {
    const groupStart = source.indexOf("if ($('#group_checkout_token').length) {");
    const groupEnd = source.indexOf('\n\t\t\t}', groupStart);
    assert.ok(groupStart >= 0 && groupEnd > groupStart);
    assert.ok(source.slice(groupStart, groupEnd).includes(
        "$('#nom-titular').closest('.form-group').find('label .camp').text('Nom del pagador declarat')"
    ));
    assert.doesNotMatch(source.slice(groupStart, groupEnd), /titular de la targeta/);
});
test('La manca del selector no provoca TypeError ni inici del cobrament', () => {
    assert.match(source, /selectedDocument\.length === 1 \? selectedDocument\.text\(\) : ''/);
    assert.match(source, /validDoc = 'Cal seleccionar el tipus de document'/);
    assert.match(source, /if \(comprovacio != ""\) \{/);
    assert.doesNotMatch(source, /\.html\(\)\.trim\(\)\.indexOf\("NIF\/NIE"\)/);
});
test('Les etiquetes de camp NIF/CIF i document alternatiu no canvien CURS/PACK', () => {
    assert.equal(source.split("var nomCamp = $('#group_checkout_token').length").length - 1, 2);
    assert.ok(source.includes("? 'NIF/CIF o document del pagador declarat'"));
    assert.ok(source.includes("? 'Document alternatiu del pagador declarat'"));
    assert.ok(source.includes(": 'DNI amb lletra'"));
    assert.ok(source.includes(": 'Número de passaport'"));
});
test('El formulari no afirma comprovar titularitat real de la targeta', () => {
    assert.match(source, /<li>Nom del pagador declarat<\/li>/);
    assert.match(source, /<li>Document del pagador declarat<\/li>/);
    assert.doesNotMatch(source, /Nom i cognoms del titular de la targeta/);
});
