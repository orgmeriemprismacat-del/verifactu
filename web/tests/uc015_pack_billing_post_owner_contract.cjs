'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// UC-015 / owner #945: read-only integration contract for PAY PACK confirmation.
// No database, browser, bank, flags, network or production credentials.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const page = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'pagina_confirmar_facturacio_pack.php')), 'utf8');

let checked = 0;
function check(predicate, reason) {
  assert.ok(predicate, reason);
  checked++;
}
const checkPos = (part, label) => {
  const i = page.indexOf(part);
  check(i >= 0, 'Missing ' + label);
  return i;
};
const tokenRead = checkPos("$token = $_POST['pack_checkout_token'] ?? null;", 'typed token read');
const idRead = checkPos("$idpag = $_POST['idPag'] ?? null;", 'typed IDPAG read');
const phaseRead = checkPos("$phase = $_POST['confirmar_facturacio_pack'] ?? null;", 'typed phase read');
const guard = checkPos("!is_string($token) || !is_string($idpag)", 'POST type guard');
const selector = checkPos("($phase !== null && $phase !== '1')", 'phase whitelist');
const signature = checkPos('PackCheckoutToken::verify($token)', 'signed identity verification');
const connection = checkPos('new ConnexioBBDDSTMT()', 'authoritative WEB DB scope');
const scope = checkPos('PackPaymentGate::assertCanPrepare(', 'WEB-priced scope');
const confirmed = checkPos("$confirmed = $phase === '1';", 'strict phase transition');
check(tokenRead < guard && idRead < guard && phaseRead < guard &&
  guard < signature && selector < signature && signature < connection &&
  connection < scope && scope < confirmed,
  'POST shape must be checked before HMAC, DB, business scope and consent');
check(page.includes("throw new RuntimeException('PACK_BILLING_POST_MALFORMED');"),
  'malformed POST fails closed with a generic denial');
check(!page.includes("(string) ($_POST['pack_checkout_token']") &&
  !page.includes("(string) ($_POST['idPag']"),
  'no cast-before-guard of token and IDPAG');
check(!page.includes("($_POST['confirmar_facturacio_pack'] ?? '') === '1'"),
  'no silent transition of an array-valued confirmation selector');
const catchStart = checkPos('CourseBillingConfirmation::validationMessage($error)', 'central fiscal validation');
const safeName = page.indexOf("is_string($_POST['payer_name'] ?? null)", catchStart);
const safeDoc = page.indexOf("is_string($_POST['payer_document'] ?? null)", catchStart);
check(safeName > catchStart && safeDoc > safeName,
  'HTTP 422 recovery never echoes array-valued payer fields');
check(page.includes('PackBillingConfirmation::confirm(') &&
  page.includes("name=\"pack_billing_nonce\"") &&
  page.includes('FiscalRecipientIdentification::summaryHtml($billing)'),
  'owner fiscal confirmation, POST nonce and UI survive');
check(page.includes("Content-Security-Policy: default-src 'none'") &&
  page.includes("header('Referrer-Policy: no-referrer');"),
  'PAY privacy headers remain intact');
console.log(`UC015 PACK fiscal confirmation owner contract: ${checked}/${checked} PASS (static, no DB)`);
