'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const view = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'alumnes-factura.js'), 'utf8');
const query = fs.readFileSync(path.join(__dirname, '..', 'app', 'ajax', 'alumnes', 'sifFactures.php'), 'utf8');
const count = (source, token) => source.split(token).length - 1;

assert.match(query, /'resolution'\s*=>\s*'MULTIPLE'/);
assert.match(query, /\['source_ids'\s*=>\s*\[\$idInsc\],\s*'source_type'\s*=>\s*'INSCRIPCIO'\]/);
assert.match(view, /res\.resolution === 'MULTIPLE'[\s\S]*?uc007RenderResultatsSif\(res\.results, 'Factures de la inscripció ' \+ id, false, generation, true\)/);
assert.match(view, /sameEnrollment === true && resultats\.length > 1/);
assert.match(view, /Cada fracció facturada té un número propi/);
assert.match(view, /<th>Data emissió<\/th><th>Data operació<\/th>/);
assert.equal(count(view, "uc007EscapeHtml(invoice.data_operacio || 'No consta')"), 1);
assert.equal(count(view, "uc007Dl('Data operació', invoice.data_operacio || 'No consta')"), 1);
assert.match(view, /uc007EscapeHtml\(invoice\.data_operacio \|\| 'No consta'\)/);
new Function(view);
console.log('PASS UC023 intranet family/date rendering static contract (no HTTP/DB)');
