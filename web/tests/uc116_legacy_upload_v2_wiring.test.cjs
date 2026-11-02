'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
/**
 * UC-116: regression contract for the single shared registration JS.
 * Static/parse checks only; does not emulate HTTP, SQL or browser identity.
 */
const assert = require('node:assert/strict');
const {Script} = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const js = fs.readFileSync(sourcePath(path.join(root, 'js1619773569/mostrarInscripcions.min.js')), 'utf8');
const retired = fs.readFileSync(sourcePath(path.join(root, 'ajax/enviarImatgeCarnetInscripcio.php')), 'utf8');
const apache = fs.readFileSync(sourcePath(path.join(root, 'ajax/carnets/.htaccess')), 'utf8');
// uc107-request.js is canonically on main; compose this old branch with main before runtime.
let checks = 0;
function check(label, fn) { fn(); ++checks; }
const enrollment = js.slice(js.indexOf('async function enviarInscripcio()'), js.indexOf('function validacioCampBuit('));
const beforeRequest = enrollment.slice(0, enrollment.indexOf('url: path + "ajax/enviarInscripcio.php"'));
const committed = enrollment.slice(enrollment.indexOf('sendInscr.done(async function'));
check('JS syntax', () => new Script(js, {filename: 'mostrarInscripcions.min.js'}));
check('authentic UC107 POST', () => assert.match(beforeRequest, /capability\.prepare\('CURS'/));
check('UC107 request token forwarded after prepare', () => assert.match(committed, /uc107Payload\.requestToken/));
check('documentary categories scoped', () => assert.match(beforeRequest, /\[5,\s*6,\s*7,\s*8\]\.includes\(Number\(tipusPreuAplicat\)\)/));
check('document exists before registration', () => assert.match(beforeRequest, /evidenceFile instanceof File/));
check('file size bounded before registration', () => assert.match(beforeRequest, /evidenceFile\.size > 2097152/));
check('adapter imported before enrollment', () => assert.match(beforeRequest, /await import\(PrismaPay\.webUrl\('\/js1619773569\/uc116-upload\.js'\)\)/));
check('adapter explicit function contract', () => assert.match(beforeRequest, /typeof documentary\.submitDocumentaryEvidence !== 'function'/));
check('retired upload never referenced by registration JS', () => assert.doesNotMatch(js, /enviarImatgeCarnetInscripcio\.php/));
check('canonical UC107 V2 receipt', () => assert.match(committed, /\/\^uc107v2\\\.\[A-Za-z0-9_-\]\{39,240\}\$\//));
check('V2 in URL fragment', () => assert.match(committed, /PrismaPay\.url\('\/confirmacio\/'\) \+ '#' \+ encodeURIComponent\(receiptToken\)/));
check('original requestToken reaches protected upload', () => assert.match(committed, /await uc116Uploader\(receiptToken,\s*uc107Payload\.requestToken/));
check('private upload before navigation', () => assert.ok(committed.indexOf('await uc116Uploader(') < committed.indexOf('window.location.replace(urlConf)')));
check('failed proof keeps original tab', () => assert.match(committed, /Encara no pots pagar\.'\);\s*return;/));
check('non-documentary route can still navigate', () => assert.match(committed, /window\.location\.replace\(urlConf\)/));
check('UC111 independent authenticated portal flow', () => {
    assert.doesNotMatch(js, /enviarImatgeSocRecentTitulat\.php|formData\.append\('documentacio'/);
    assert.match(committed, /socRecentTitulat === 'yes'[\s\S]*mostrarJustificantNovellPendent\(\);\s*return;/);
    assert.match(js, /Justificant pendent de presentar/);
});
check('public upload returns unavailable', () => assert.match(retired, /http_response_code\(503\)/));
check('public upload never writes file', () => assert.doesNotMatch(retired, /move_uploaded_file|MailSMTP/));
check('old directory blocked by Apache', () => assert.match(apache, /Require all denied/));
check('old directory old Apache fallback', () => assert.match(apache, /Deny from all/));
assert.equal(checks, 20);
console.log('UC-116 UC107-V2 shared registration cutover: ' + checks + '/' + checks + ' PASS (static/Node parse; no DB/HTTP/E2E)');
