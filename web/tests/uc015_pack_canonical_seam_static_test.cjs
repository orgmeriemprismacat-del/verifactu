'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

/**
 * UC-015 / PACK -- source-level regression at the existing WEB/PAY/SIF seam.
 * NO DATABASE, Redsys, PHP execution, fiscal issuance or release manifest changes.
 * This deliberately does NOT overlap the #1006 PACK return-release gate.
 *
 * Run from the repository checkout:
 *   node web/tests/uc015_pack_canonical_seam_static_test.cjs
 */
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const inside = relative => sourcePath(path.join(root, relative));
const source = relative => fs.readFileSync(inside(relative), 'utf8');

const packPublicPage = source('web/PagamentGrupAutomatic.php');
const enrollment = source('web/ajax/enviarInscripcioPack.php');
const checkout = source('web/pagina_efectuar_pagament_grup_automatic.php');
const packGate = source('web/inc/PackPaymentGate.php');
const packEcho = source('web/inc/PackIntentResponseGuard.php');
const packReturn = source('web/inc/PayPackReturnContext.php');
const intentEndpoint = source('sif/public/api/redsys/intents/create.php');
const invoice = source('sif/src/Service/RedsysPackInvoiceService.php');
const notification = source('sif/src/Service/PackPaymentNotificationService.php');

const checks = [
  ['Legacy direct PACK fiscal writer stays retired',
    () => !fs.existsSync(inside('web/realitzaPagamentPackAutomatic.php'))],
  ['Legacy PACK trial writer stays outside the canonical runtime',
    () => !fs.existsSync(inside('web/realitzaPagamentPackAutomaticProva.php'))],
  ['Public PACK enrollment is POST only',
    () => enrollment.includes('REQUEST_METHOD') && enrollment.includes("!== 'POST'")
      && enrollment.includes('http_response_code(405)')],
  ['Public PACK enrollment enforces same-origin admission',
    () => enrollment.includes('PublicWebMutationAuthorization::assertSameOriginAjax()')],
  ['Public PACK enrollment checks Fetch Metadata',
    () => enrollment.includes('HTTP_SEC_FETCH_SITE') && enrollment.includes('http_response_code(403)')],
  ['PACK enrollment requires a request-id and fingerprint',
    () => enrollment.includes("$request['requestId']")
      && enrollment.includes("hash('sha256', $json)")],
  ['PACK replay is serialized by its named request lock',
    () => enrollment.includes('reserveNamedLock($packRequestLockName)')],
  ['PACK shares participant locks with other enrollment channels',
    () => enrollment.includes('Uc107EnrollmentBatchScope::begin(')],
  ['PACK writes participant receipts inside the academic batch',
    () => enrollment.includes('->startReceipts(')
      && enrollment.includes('->completeReceipt(')],
  ['PACK IDPAG is allocated and journaled',
    () => enrollment.includes('->reserveIdPag()')
      && enrollment.includes('->recordIdpag(')],
  ['PACK academic commit acknowledges the immutable batch',
    () => enrollment.includes('->beginTransaction()')
      && enrollment.includes('->commitTransaction()')
      && enrollment.includes('->confirmPersisted(')],
  ['PACK failure path rolls back a live transaction',
    () => enrollment.includes('->rollbackTransaction()')],
  ['gp2 creation is guarded by the cutover policy',
    () => enrollment.includes('GroupedPaymentTokenPolicy::cutoverEnabled()')],
  ['New PACK payment invitation uses a fragment, not a legacy path token',
    () => enrollment.includes("PrismaPayUrls::url('/pagaments/') . '#'")],
  ['PACK checkout requires the server-side commercial gate',
    () => checkout.includes('PackPaymentGate::assertCanPrepare(')],
  ['PACK origin guard runs before its SQL and SIF intent preparation',
    () => packGate.includes('PayPackReturnContext::assertSameOriginPost()')
      && packGate.indexOf('PayPackReturnContext::assertSameOriginPost()')
        < packGate.indexOf("$stmt = $db->prepare(")
      && checkout.indexOf('PackPaymentGate::assertCanPrepare(')
        < checkout.indexOf('new SifPaymentIntentClient()')],
  ['PACK checkout and read-only return use identical PAY origin predicate',
    () => packReturn.includes('public static function assertSameOriginPost(): void')
      && packReturn.includes('self::assertSameOriginPost();')
      && packReturn.includes('self::assertPayHost();')
      && packReturn.includes('HTTP_SEC_FETCH_SITE')],
  ['PACK IDPAG rejects PHP arrays and malformed canonical decimal',
    () => packGate.includes('!is_string($submittedIdpag)')
      && packGate.includes('!is_int($submittedIdpag)')
      && packGate.includes("preg_match('/^[1-9][0-9]*$/D', $idpagRaw)")
      && packGate.includes('(string) (int) $idpagRaw !== $idpagRaw')],
  ['PACK malformed browser money/payer fields are rejected before SQL',
    () => packGate.includes("!is_string($submittedAmount)")
      && packGate.includes("!is_string($submittedDocument)")
      && packGate.includes("strlen($submittedAmount) > 64")
      && packGate.includes("strlen($submittedDocument) > 128")
      && packGate.indexOf("!is_string($submittedAmount)")
        < packGate.indexOf("$stmt = $db->prepare(")],
  ['PACK commercial scope rejects repeated or overflowing inscription IDs',
    () => packGate.includes('$inscriptionIds = []')
      && packGate.includes('isset($inscriptionIds[(string) $memberId])')
      && packGate.includes('$inscriptionIds[(string) $memberId] = true')
      && packGate.indexOf('$inscriptionIds[(string) $memberId] = true')
        < packGate.indexOf('$items[] = [')],
  ['PACK purchase journal RID/RH1 is either wholly absent or matches every member',
    () => packGate.includes("$hasRequestId = array_key_exists('RID', $meta)")
      && packGate.includes("$hasFingerprint = array_key_exists('RH1', $meta)")
      && packGate.includes("$hasRequestId !== $hasFingerprint")
      && packGate.includes("$journalMode !== $hasRequestId")
      && packGate.includes("hash_equals($journalRequestId, $requestId)")
      && packGate.includes("hash_equals($journalFingerprint, $fingerprint)")],
  ['PACK RID and RH1 tokens cannot silently repeat inside a single enrollment',
    () => packGate.includes("'PACK_TOTAL' => true, 'RID' => true, 'RH1' => true")
      && packGate.includes("array_key_exists($key, $result)")
      && packGate.includes("throw new RuntimeException('PACK_SNAPSHOT_NOT_READY')")],
  ['PACK_ID binds as integer and observations cannot silently overwrite fiscal fields',
    () => packGate.includes("$stmtPack->bind_param('i', $packId)")
      && !packGate.includes("$stmtPack->bind_param('d', $packId)")
      && packGate.includes("isset($immutableFields[$key])")
      && packGate.includes("array_key_exists($key, $result)")
      && packGate.includes("throw new RuntimeException('PACK_SNAPSHOT_NOT_READY')")],
  ['PACK legacy producer text ID is normalized without allowing integer overflow',
    () => packGate.includes("self::positiveInt($meta['PACK'], true)")
      && packGate.includes("ltrim($raw, '0')")
      && packGate.includes("(string) (int) $raw !== $raw")
      && packGate.includes("preg_match('/^[1-9][0-9]*$/D', $raw)")],
  ['PACK SQL binds IDPAG as integer, never a floating-point double',
    () => packGate.includes("$stmt->bind_param('i', $idpag)")
      && !packGate.includes("$stmt->bind_param('d', $idpag)")],
  ['PACK public checkout cannot bypass fiscal confirmation with flag OFF',
    () => packPublicPage.includes("if ($this->tipusInsc === 'P')")
      && packPublicPage.includes("if (!filter_var(getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED')")
      && packPublicPage.includes("return '<p role=\"status\">El pagament del pack no està disponible temporalment.")],
  ['PAY refuses a new PACK bank intent when billing confirmation is OFF',
    () => checkout.includes('if (!$packBillingConfirmationEnabled) {')
      && checkout.includes('http_response_code(503);')
      && checkout.indexOf('if (!$packBillingConfirmationEnabled) {')
          < checkout.indexOf('new SifPaymentIntentClient()')],
  ['Signed SIF intent endpoint cannot skip PACK fiscal confirmation with flag OFF',
    () => intentEndpoint.includes("if ($sourceType === 'PACK'")
      && intentEndpoint.includes("SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED")
      && intentEndpoint.includes("throw SifException::conflict('PACK fiscal confirmation is required before bank intent')")
      && intentEndpoint.indexOf("if ($sourceType === 'PACK'") <
         intentEndpoint.indexOf("new RedsysPackPaymentIntentService($service)")],
  ['PACK checkout creates an intent through the SIF client',
    () => checkout.includes('new SifPaymentIntentClient()')
      && checkout.includes("'source_type' => 'PACK'")],
  ['PACK checkout checks typed SIF identity, UUID and exact amount before Redsys',
    () => checkout.includes('PackIntentResponseGuard::canonicalOrder(')
      && checkout.includes('$canonicalPackOrder')
      && checkout.indexOf('PackIntentResponseGuard::canonicalOrder(')
        < checkout.indexOf('PayPackReturnContext::remember(')
      && packEcho.includes('PACK_INTENT_CONTRACT_MISMATCH')
      && packEcho.includes("!is_string($intent[$field] ?? null)")
      && packEcho.includes("$actualIdpag !== $idpag")],
  ['Unknown or mixed checkout cannot silently become a PACK charge',
    () => checkout.includes('PACK_PAYMENT_NOT_AVAILABLE')
      && checkout.includes('Tipus de pagament no compatible amb aquest circuit')],
  ['PACK callback URL must be validated before the bank handoff',
    () => checkout.includes('SIF_REDSYS_CALLBACK_URL')
      && checkout.includes('$callbackSecure')],
  ['PACK can enter the SIF shared atomic settlement bridge',
    () => invoice.includes('new SharedReceiptWorkerBridge())->settle(')],
  ['Legacy PACK issue path still guards enrolled fund attribution',
    () => invoice.includes('PaymentFundAttributionIntegrityGuard')],
  ['Confirmed PACK receipts have a distinct idempotent notification',
    () => notification.includes('function enqueueSharedReceipt(')
      && notification.includes('NOTIFY|PACK_RECEIPT_CONFIRMED|ORDER:')],
];

let passed = 0;
for (const [label, verify] of checks) {
  const ok = verify();
  process.stdout.write((ok ? 'PASS' : 'FAIL') + ' ' + label + '\n');
  if (ok) passed++;
}
console.log('UC-015 PACK canonical seam, STATIC source checks: ' + passed + '/' + checks.length + ' PASS');
if (passed !== checks.length) process.exitCode = 1;
console.log('This check does NOT certify runtime flow, test database, Redsys, AEAT or deployment.');
