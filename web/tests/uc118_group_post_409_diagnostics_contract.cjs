'use strict';
// UC118/091: immutable offer consent remains enforced. This no-DB contract
// validates that a rejected POST now emits only bounded diagnostics and keeps
// the no-retry / read-only recovery protections. Not an HTTP/DB/SMTP test.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const read = relative => fs.readFileSync(
  sourcePath(path.join(__dirname, '..', relative)), 'utf8'
);
const php = read('public/ajax/enviaDades_DescompteGrup.php');
const browser = read('js1619773569/mostrarDescompteGrup.min.js');
const page = read('public/pagina_descompte_grup.php');
let checked = 0;
function has(text, pattern, reason) {
  assert.match(text, pattern, reason);
  ++checked;
}
has(php, /Uc118GroupPresentedQuoteGate::verify\(/, 'GET-to-POST acceptance is still enforced');
has(php, /Uc118Uc091GroupHandoff::verifyPost\(/, 'signed server quote is still enforced');
has(php, /\$error->getPrevious\(\) instanceof DomainException/, 'underlying safe reason is retained');
has(php, /'UC118_GROUP_PRICE_CONFLICT'/, 'price conflict is separate from presentation');
has(php, /'UC118_GROUP_SUMMARY_CONFIRMATION_INVALID'/, 'summary token has a separate reason');
has(php, /'UC118_GROUP_SIGNED_QUOTE_INVALID'/, 'signed quote has a separate reason');
for (const header of ['X-Prisma-Group-Error', 'X-Prisma-Group-Stage', 'X-Prisma-Group-Trace']) {
  has(php, new RegExp(header), header + ' is available on 409');
}
has(php, /\$trace = bin2hex\(random_bytes\(6\)\)/, 'opaque trace contains no personal data');
has(php, /http_response_code\(409\)/, 'rejecting status is preserved');
has(php, /recuperar_confirmada/, 'read-only recovery is still available');
has(browser, /grupAltaEstat = 'SENDING'/, 'browser single flight is retained');
has(browser, /'RECONFIRM_REQUIRED' : 'OUTCOME_UNKNOWN'/, 'unsafe outcome remains blocked');
has(browser, /\^\[a-f0-9\]\{12\}\$\/.test\(trace\)/, 'only normalized trace may be displayed');
has(browser, /Object\.prototype\.hasOwnProperty\.call\(reasons, code\)/, 'only allowlisted explanations displayed');
has(browser, /mostrarComprovacioAltaGrup\(/, 'only explicit recovery is offered');
has(page, /mostrarDescompteGrup\.min\.js\?ver=uc118-post-409-diagnostics-20261115/, 'cache bust selects new JS');
console.log('UC118 group POST 409 diagnostics: ' + checked + ' PASS / 0 FAIL (static contract, no DB/HTTP)');
