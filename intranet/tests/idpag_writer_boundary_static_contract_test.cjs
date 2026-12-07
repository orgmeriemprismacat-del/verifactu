'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = f => fs.readFileSync(path.join(root, f), 'utf8');

const reader = read('intranet/ConnexioWeb.php');
const writer = read('intranet/LegacyConnexioWeb.php');
const intranet = read('intranet/Intranet.php');
const prova = read('intranet/IntranetProva.php');
const prototype = read('intranet/legacy-idpag/ConnexioWeb.php');

assert.match(reader, /final class ConnexioWeb extends InvoiceReadDatabaseConnection/,
    'UC001 reader must remain read-only');
assert.doesNotMatch(reader, /function reserveIdPag\(/,
    'UC001 reader must not become an enrollment writer');
assert.match(writer, /class LegacyConnexioWeb/);
assert.match(writer, /function reserveIdPag\(/);
assert.match(writer, /new mysqli\(/, 'Writer must reserve on dedicated connection');
assert.match(writer, /UPDATE idpag_sequence SET LAST_IDPAG = LAST_INSERT_ID\(/);
assert.match(writer, /RELEASE_LOCK\(/);
assert.match(prototype, /class ConnexioWeb/, 'Historical writer comparison preserved');
for (const [name, content] of [['Intranet', intranet], ['IntranetProva', prova]]) {
    assert.match(content, /require_once __DIR__ \x2e '\/LegacyConnexioWeb.php'/,
        name + ': explicit import of writer missing');
    assert.match(content, /new LegacyConnexioWeb\(/,
        name + ': no writer instantiations');
    assert.match(content, /\$conWeb->reserveIdPag\(\)/,
        name + ': persistent IDPAG allocation absent');
    for (const legacy of ['buscarIdPagInsc', '$lastIdPag', '$idPagLockReserved', '->releaseIdPag(']) {
        assert.ok(!content.includes(legacy), name + ': legacy IDPAG allocator remains: ' + legacy);
    }
    assert.doesNotMatch(content, /new\s+ConnexioWeb\s*\(/,
        name + ': readonly reader used for write path');
}
assert.match(intranet, /require_once __DIR__ \x2e '\/IntranetProva.php'/);
console.log('INTRANET legacy IDPAG writer boundary static contract PASS; PHP/MySQL/FTP not checked.');
