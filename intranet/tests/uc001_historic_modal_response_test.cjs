'use strict';
/**
 * UC-001: test the actual Boolean expression in both staged history modals.
 * This is NOT a browser, API, session or invoice integration test.
 * Only the checked repository expression is executed, never network content.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.resolve(__dirname, '../js/alumnes-factura.js'), 'utf8');
const historicRoot = '<section class="uc001-historical-readonly" aria-label="Detall">';

function predicateFrom(functionName) {
    const anchor = 'function ' + functionName + '( id ) {';
    const start = source.indexOf(anchor);
    assert.notEqual(start, -1, 'missing UI handler ' + functionName);
    const block = source.slice(start, start + 700);
    const result = block.match(/request\.done\(function\( res \) \{\s*if \((.*)\) \{/);
    assert.ok(result, 'missing read-only success condition ' + functionName);
    assert.equal(result[1],
        "typeof res === 'string' && res.includes('class=\"uc001-historical-readonly\"')",
        'only the reviewed exact response predicate is allowed');
    return new Function('res', 'return (' + result[1] + ');');
}

let passed = 0;
for (const name of ['mostrarModalConsultaInformacio', 'mostrarModalPrevisualitzaFactura']) {
    const accepts = predicateFrom(name);
    const cases = [
        [historicRoot + '<p>Curs Error de Mostreig</p></section>', true],
        [historicRoot + '<p>Factura ordinària</p></section>', true],
        ['Error: consulta no disponible', false],
        ['<div>Error al servidor</div>', false],
        ['<section class="other-class">Error no autoritzat</section>', false],
        ['', false],
        [null, false],
    ];
    for (const [response, expected] of cases) {
        assert.equal(accepts(response), expected, name + ': ' + String(response).slice(0, 65));
        ++passed;
    }
}
console.log('UC-001 historic modal response predicates: ' + passed + ' PASS, 0 FAIL');
