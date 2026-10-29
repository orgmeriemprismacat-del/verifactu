'use strict';
// UC-001 staged historical search and list response contracts.
// Only reviewed expressions extracted from local JS may execute here.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const script = fs.readFileSync(path.resolve(__dirname, '../js/alumnes-factura.js'), 'utf8');

function guardAfter(marker, expression, max) {
    const start = script.indexOf(marker);
    assert.ok(start >= 0, 'missing guarded handler: ' + marker);
    const body = script.slice(start, start + max);
    assert.ok(body.includes('if (' + expression + ') {'),
        'reviewed guard not found in handler ' + marker);
    return new Function('data', 'return (function (x) { return ' +
        expression.replace(/\bres\b/g, 'x').replace(/\bdnies\b/g, 'x') + '; })(data);');
}

const list = guardAfter(
    'function cercarUSuari(dniUser) {',
    'typeof res === \'string\' && res.includes(\'id="totes-factures" class="regCursos"\')',
    600
);
const searchError = guardAfter(
    'function cercarFacturesLlegat(',
    'typeof dnies !== \'string\' || dnies.startsWith("Error:")',
    950
);
const searchHandler = script.slice(script.indexOf('function cercarFacturesLlegat('),
    script.indexOf('function cercarFacturesLlegat(') + 950);
assert.ok(searchHandler.includes("let vectDnies = typeof dnies === 'string' ? dnies.split('#') : [];"),
    'type checked before parsing search response');

let passed = 0;
for (const [html, expected] of [
    ['<div id="totes-factures" class="regCursos">Error de Mostreig</div>', true],
    ['<div id="totes-factures" class="regCursos">Factura normal</div>', true],
    ['Error: consulta no disponible', false],
    ['<div>Error de sessió</div>', false],
    ['', false],
    [null, false]
]) {
    assert.equal(list(html), expected, 'historic list HTML envelope');
    ++passed;
}
for (const [response, expected] of [
    ['Error: consulta denegada', true],
    ['#ERROR123', false],
    ['#A1234567B', false],
    ["No s'han trobat resultats", false],
    ['', false],
    [null, true]
]) {
    assert.equal(searchError(response), expected, 'search error prefix');
    ++passed;
}
console.log('UC001 historical list and search response guards: ' + passed + ' PASS, 0 FAIL');
