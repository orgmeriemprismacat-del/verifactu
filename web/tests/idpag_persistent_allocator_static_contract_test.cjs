'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..', '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');

const web = read('web/ConnexioBBDD_PreparedStatment.php');
const intranet = read('intranet/legacy-idpag/ConnexioWeb.php');
const sql = read('web/database/migrations/2026_10_14_idpag_sequence.sql');

for (const [name, body] of [['WEB', web], ['INTRANET legacy', intranet]]) {
    assert.match(body, /UPDATE idpag_sequence SET LAST_IDPAG = LAST_INSERT_ID\(/, name + ': durable update absent');
    assert.match(body, /LAST_IDPAG \+ 1/, name + ': monotonic counter absent');
    assert.match(body, /SELECT GET_LOCK\(/, name + ': shared lock absent');
    assert.match(body, /SELECT RELEASE_LOCK\(/, name + ': shared lock release absent');
    assert.doesNotMatch(body, /COALESCE\(MAX\(IDPAG\), 0\) \+ 1/, name + ': legacy MAX allocator remains');
}
assert.match(intranet, /\$db = new mysqli\(/, 'INTRANET must reserve outside any enrollment transaction');
assert.match(sql, /MAX\(IDPAG\).*FROM inscripcions/);
assert.match(sql, /MAX\(IDPAG\).*FROM respGrups/);

const callers = [
    'web/DescompteGrup.php',
    'web/ajax/enviarInscripcio.php',
    'web/ajax/enviarInscripcioPack.php',
    'web/ajax/enviarInscripcioAfiliat.php',
    'web/ajax/enviarInscripcioTaller.php',
    'web/ajax/enviarInscripcioBescanvia.php',
];
for (const file of callers) {
    const source = read(file);
    assert.match(source, /reserveIdPag\(/, file + ': reservation absent');
    assert.doesNotMatch(source, /->releaseIdPag\(/, file + ': obsolete release after allocator returned');
}
assert.match(read('web/ajax/enviarInscripcioBescanvia.php'), /\$idPagAllocator->reserveIdPag\(/);
assert.match(read('intranet/legacy-idpag/Intranet-nova-idpag.patch'), /\+\s*\$idPagBD = \$conWeb->reserveIdPag\(\)/);
const directIntranet = read('intranet/Intranet.php');
assert.match(directIntranet, /\\$idPagBD = \\$conWeb->reserveIdPag\\(\\)/,
    'Direct intranet: persistent allocator call absent');
assert.match(directIntranet, /if \\( \\$idpag == 0 \\)/,
    'Direct intranet: existing IDPAG must be preserved');
assert.doesNotMatch(directIntranet, /buscarIdPagInsc|lastIdPag|idPagLockReserved|->releaseIdPag\\(/,
    'Direct intranet: legacy MAX/lock lifetime remains');
assert.doesNotMatch(web, /->get_autocommit\\(/, 'mysqli does not expose get_autocommit()');
assert.match(web, /SELECT @@autocommit AS enabled/, 'autocommit guard missing');


console.log('IDPAG contracte estatic: WEB, intranet directa, SQL i 6 callers OK. No es prova MySQL ni SMTP.');
