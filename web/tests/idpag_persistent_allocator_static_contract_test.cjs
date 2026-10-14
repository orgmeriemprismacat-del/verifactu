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
assert.ok(directIntranet.includes('$idPagBD = $conWeb->reserveIdPag();'),
    'Direct intranet: persistent allocator call absent');
assert.ok(directIntranet.includes('if ( $idpag == 0 )'),
    'Direct intranet: existing IDPAG must be preserved');
for (const old of ['buscarIdPagInsc', 'lastIdPag', 'idPagLockReserved', '->releaseIdPag(']) {
    assert.ok(!directIntranet.includes(old), 'Direct intranet: old allocator reference ' + old);
}
// Una transaccio iniciada amb START TRANSACTION pot coexistir amb @@autocommit=1.
// El comptador no pot dependre de la connexio d'inscripcio.
const reserveMethod = web.slice(web.indexOf('function reserveIdPag('), web.indexOf('function releaseIdPag('));
assert.match(reserveMethod, /\\$db = new mysqli\\(\\$this->servidor/, 'WEB: allocator must use a dedicated connection');
assert.match(reserveMethod, /\\$db->query\\('SELECT @@autocommit AS enabled'\\)/, 'WEB: dedicated connection autocommit check');
assert.match(reserveMethod, /if \\(\\$lockHeld\\)/, 'WEB: lock release should be conditional');
assert.match(reserveMethod, /\\$db->close\\(\\)/, 'WEB: dedicated connection must close');
assert.doesNotMatch(reserveMethod, /\\$this->connexio->(?:query|prepare|commit|rollback)\\(/, 'WEB: allocator must not use business connection');
assert.doesNotMatch(reserveMethod, /\\$this->releaseIdPag\\(\\)/, 'WEB: do not release a lock on the business connection');
assert.ok(!web.includes('->get_autocommit('), 'mysqli has no get_autocommit()');
assert.ok(web.includes('SELECT @@autocommit AS enabled'), 'autocommit guard missing');

console.log('IDPAG contracte estatic: WEB, intranet directa, SQL i 6 callers OK. No es prova MySQL ni SMTP.');
