'use strict';
/**
 * UC118 static safety regression. No WEB, PAY, database, SMTP or fiscal side effects.
 * Run with: node web/tests/uc118_group_confirmation_hash_contract_test.cjs
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');

const capability = read('app/inc/Uc118GroupConfirmationTokenV2.php');
const issuer = read('app/DescompteGrup.php');
const reader = read('app/inc/GroupEnrollmentConfirmation.php');
const handler = read('public/pagina_confirmacio_inscripcio_grup.php');
const browser = read('public/js1619773569/mostrarDescompteGrup.min.js');
const details = read('public/js1619773569/mostrarConfirmacioInscripcioGrup.js');
const ajax = read('public/ajax/mostrar_confirmacio_inscripcio_grup.php');
const page = read('public/pagina_descompte_grup.php');
let checks = 0;
const ok = (condition, title) => { assert.ok(condition, title); ++checks; };

ok(capability.includes("public const PREFIX = 'gc2.'")
    && capability.includes('hash_hmac(') && capability.includes('hash_hkdf(')
    && capability.includes('random_bytes(32)'),
  'gc2 is domain-separated cryptographic HMAC with fresh nonce');
ok(capability.includes('self::CONTEXT') && capability.includes('(string) $idpag')
    && capability.includes('return self::PREFIX . $digest;'),
  'scope, IDPAG and nonce bound but not disclosed');
ok(issuer.includes('Uc118GroupConfirmationTokenV2::prepareNonce()')
    && issuer.indexOf('Uc118GroupConfirmationTokenV2::prepareNonce()') < issuer.indexOf('$connexio->reserveIdPag()'),
  'entropy preflight precedes global IDPAG reservation');
ok(issuer.includes('$hashIdPag = Uc118GroupConfirmationTokenV2::issue(')
    && issuer.includes('RETURN_TOKEN')
    && issuer.includes('return $hashIdPag;'),
  'new academic token is committed to the original journal and returned');
ok(issuer.includes('$legacyPaymentToken = Uc118GroupLegacyConfirmationEncoder::issue(')
    && issuer.includes('$paymentToken = $legacyPaymentToken;')
    && issuer.includes('$paymentToken = GroupedPaymentAccessToken::encode('),
  'PAY payment invitation is independent of academic token in both modes');
ok(issuer.includes("$urlIdPag = PrismaPayUrls::url('/pagaments/') . $paymentToken;")
    && !issuer.includes("PrismaPayUrls::url('/pagaments/') . '#'")
    && !issuer.includes("PrismaPayUrls::url('/pagaments/') . rawurlencode("),
  'GRUP payment email keeps original bookmarkable /pagaments/HASH with no #fragment or encoded slash');
ok(issuer.includes('$names_function   = array($urlIdPag, $titolCurs, $codiCurs, $edicio);')
    && issuer.includes('getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar()'),
  'group enrollment sends the direct PAY link to the existing payment instructions template');

ok(reader.includes('Uc118GroupConfirmationTokenV2::validEnvelope($token)')
    && reader.includes('WHERE BINARY RETURN_TOKEN = BINARY ? LIMIT 2')
    && reader.includes('hash_equals($issuedToken, $token)'),
  'modern and legacy academic confirmations require exact committed journal proof');
ok(browser.includes('/^gc2\\.[a-f0-9]{64}$/'),
  'GRUP POST and explicit read-only recovery accept the new response');
ok(page.includes('uc118-gc2-hash-ui-20261116'),
  'client validator is cache-busted');
ok(handler.includes("header('Location: ' . $route . $token, true, 303)")
    && handler.includes('Uc118GroupConfirmationTokenV2::validEnvelope($token)'),
  'POST modern bearer redirects to bookmarkable hash in path');
ok(handler.includes('data-group-confirmation-view')
    && handler.includes('bin2hex(random_bytes(8))')
    && handler.includes("'httponly' => true")
    && handler.includes("'samesite' => 'Strict'"),
  'fresh tab-scoped HttpOnly AJAX selector not in public URL');
ok(handler.includes('$legacyRedirect') && handler.includes("?view=' . $view"),
  'in-flight legacy ?view confirmation still works');
ok(handler.includes('noindex, nofollow, noarchive')
    && handler.includes("header('Referrer-Policy: no-referrer')")
    && handler.includes('pagamentGrup.min.css')
    && handler.includes('/img/logo-prisma-light.png'),
  'private branded receipt with original PrisMa assets');
ok(details.includes("getAttribute('data-group-confirmation-view')")
    && details.includes("getAll('view')")
    && details.includes('details.hidden = false')
    && !details.includes('textContent = academic.course')
    && !details.includes('innerHTML'),
  'same-origin read-only UI works for new path and legacy selectors; no XSS');
ok(ajax.includes('GroupEnrollmentConfirmation::read(')
    && !/\b(?:registerPayment|issueInvoice|createIntent|INSERT INTO|UPDATE |DELETE FROM)\b/i.test(ajax),
  'receipt reader has no payment or fiscal write path');
ok(handler.includes('pagament encara no queda')
    && handler.includes('el correu de confirmació'),
  'academic acknowledgment distinguishes registration from payment');
console.log('UC118 GC2 group confirmation static contract PASS ' + checks + '/' + checks);
