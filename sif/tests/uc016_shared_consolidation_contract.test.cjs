'use strict';

/**
 * UC-016 / UC-015 / F-01: non-mutating source-and-release contract for the
 * consolidated candidate. No DB, HTTP, Redsys, SMTP, tax filing or flags.
 *
 * From repository root:
 *   node sif/tests/uc016_shared_consolidation_contract.test.cjs
 */
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const sourceFile = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');
const pack = JSON.parse(sourceFile('sif/config/pay-domain-deployment.json'));
const webDependencies = JSON.parse(sourceFile('sif/config/pay-web-dependencies.json'));
let passed = 0;
const yes = (condition, label) => {
  if (!condition) throw new Error('UC016_CONSOLIDATION_FAIL: ' + label);
  passed++;
};
const distinct = (rows) => Array.isArray(rows) && new Set(rows).size === rows.length;

for (const [label, list, prefix] of [
  ['SIF', pack.sifFiles, 'sif/'],
  ['WEB', pack.webFiles, 'web/'],
  ['WEB runtime', pack.webRuntimeFiles, 'web/'],
  ['PAY private dependencies', webDependencies, 'web/'],
]) {
  yes(distinct(list), label + ' release paths unique');
  yes(list.length > 0 && list.every((p) =>
    typeof p === 'string' && !p.includes('..') && !path.isAbsolute(p)),
    label + ' release paths relative and safe');
  yes(list.every((p) => fs.existsSync(path.join(root, prefix + p))),
    label + ' all release sources physically present');
}

for (const required of [
  'public/api/redsys/pack-status.php',
  'src/Service/PackReturnFiscalProjectionPolicy.php',
  'src/Service/PackReturnReceiptStatusPolicy.php',
  'src/Service/RedsysPackPaymentStatusService.php',
  'src/Service/GroupReceiptMailPolicy.php',
]) {
  yes(pack.sifFiles.includes(required), 'SIF release declares ' + required);
}
for (const required of [
  'inc/PayPackReturnContext.php',
  'inc/PayPackStatusClient.php',
  'ajax/consultar_estat_pagament_pack.php',
  'respostaPagamentPack.php',
  'js1619773569/pay-pack-return.js',
]) {
  yes(webDependencies.includes(required), 'PAY private dependency declared ' + required);
}

const groupBillingPage = sourceFile('web/pagina_confirmar_facturacio_grup.php');
const groupHandoffPolicy = sourceFile('web/inc/GroupBillingHandoffPolicy.php');
const editionView = sourceFile('web/PagamentGrupAutomatic.php');
const checkout = sourceFile('web/pagina_efectuar_pagament_grup_automatic.php');
const packContext = sourceFile('web/inc/PayPackReturnContext.php');
const packGate = sourceFile('web/inc/PackPaymentGate.php');
const packPost = sourceFile('web/inc/PackPaymentConfirmationPost.php');
const packEcho = sourceFile('web/inc/PackIntentResponseGuard.php');
const packWriter = sourceFile('web/ajax/enviarInscripcioPack.php');
const packInvoice = sourceFile('sif/src/Service/RedsysPackInvoiceService.php');
const builder = sourceFile('sif/scripts/build-pay-dev-overlay.cjs');
const composer = sourceFile('sif/src/Service/NotificationMailComposer.php');
const groupLedger = sourceFile('sif/src/Service/GroupReceiptMailPolicy.php');
const groupIntent = sourceFile('sif/src/Service/RedsysGroupPaymentIntentService.php');
const groupCommercialStager = sourceFile('sif/src/Service/GroupInvoiceCommercialStager.php');
const groupSnapshotRepo = sourceFile('sif/src/Repository/LegacyGroupSnapshotRepository.php');
const groupConfirmation = sourceFile('sif/src/Service/GroupBillingConfirmationPolicy.php');
const groupReturn = sourceFile('web/inc/PayGroupReturnContext.php');
const groupScope = sourceFile('web/inc/GroupBillingScopeReader.php');
const groupAjax = sourceFile('web/ajax/consultar_estat_pagament_grup.php');
const groupStatusClient = sourceFile('web/inc/PayGroupStatusClient.php');
const groupStatusApi = sourceFile('sif/public/api/redsys/group-status.php');
const groupStatusService = sourceFile('sif/src/Service/RedsysGroupPaymentStatusService.php');
const packConfirmation = sourceFile('sif/src/Service/PackBillingConfirmationPolicy.php');
const packWebConfirmation = sourceFile('web/inc/PackBillingConfirmation.php');
const packBillingPage = sourceFile('web/pagina_confirmar_facturacio_pack.php');
const historical = sourceFile('web/realitzaPagamentGrupAutomatic.php');
const packPartitionPlanner = sourceFile('sif/src/Service/PackMultiRecipientReceiptPartitionPlanner.php');
const packChargeGuard = sourceFile('sif/src/Service/PackMultiRecipientAtomicResultGuard.php');
const packAtomicScalarRunner = sourceFile('sif/tests/run-uc015-pack-atomic-result-scalar-no-db.php');
const packAtomicWorkflow = sourceFile('.github/workflows/uc015-pack-multi-recipient-preflight.yml');
const packMultirecipientRunner = sourceFile('sif/tests/run-pack-multi-recipient-no-db.php');
const packSingleRecipientBoundary = sourceFile('sif/src/Service/SharedSingleRecipientWorkerBoundary.php');
const historicPackWorkerRunner = sourceFile('sif/tests/run-uc015-historical-pack-worker-denial-no-db.php');
const packFrozenGuard = sourceFile('sif/src/Service/PackMultiRecipientFrozenRecipientGuard.php');
const packStaging = sourceFile('sif/src/Service/RedsysPackPaymentIntentService.php');
const packStagingShapeRunner = sourceFile('sif/tests/run-uc015-pack-sif-input-shape-no-db.php');

const groupViewSource = sourceFile('web/PagamentGrupAutomatic.php');
const groupConfirmedSession = sourceFile('web/inc/GroupBillingConfirmation.php');
const groupInvoiceSource = sourceFile('sif/src/Service/RedsysGroupInvoiceService.php');
const groupReceiptProducer = sourceFile('sif/src/Service/GroupPaymentNotificationService.php');
const groupPayloadBuilder = sourceFile('sif/src/Service/LegacyGroupInvoicePayloadBuilder.php');
yes(groupPayloadBuilder.includes("'inscription.FACTURA_RELACIONADA'")
    && !groupPayloadBuilder.includes("(int) $facturaRelacionada"),
  'GRUP fiscal prior invoice relation preserves a canonical numeric identity');

yes(groupPayloadBuilder.includes('private function consistentMoneyAliases(')
    && groupPayloadBuilder.includes('private function consistentPositiveIdAliases(')
    && groupPayloadBuilder.includes('Contradictory group money aliases:')
    && groupPayloadBuilder.includes('Contradictory group ID aliases:')
    && groupPayloadBuilder.includes('Missing primary group money alias:')
    && groupPayloadBuilder.includes('Missing primary group ID alias:'),
  'GRUP fiscal payload validates every shadow monetary and identity alias before issuing');
const declaredPayerUi = sourceFile('web/js1619773569/mostrarPagamentGrupAutomatic.min.js');
yes(groupConfirmedSession.includes("unset($entries[$slot]['confirmed'])")
    && groupConfirmedSession.includes("preg_match_all('/./us', $name)")
    && groupConfirmedSession.includes('self::scopeSlot($scope)'),
  'GRUP keeps main fiscal nonce revocation and Unicode payer guard per IDPAG');
yes(groupBillingPage.includes('CourseBillingConfirmation::validationMessage($error)')
    && groupBillingPage.includes('FiscalRecipientIdentification::fieldsHtml($billing)')
    && groupBillingPage.includes('GroupBillingHandoffPolicy::declaredPayer($_POST,'),
  'GRUP preserves main recoverable billing errors and identity fields with WEB-to-PAY scope');
yes(groupCommercialStager.includes('DecimalAmount::cents($left)')
    && groupCommercialStager.includes('DecimalAmount::cents($value)')
    && !groupCommercialStager.includes('number_format((float)')
    && !groupCommercialStager.includes('if (!is_numeric($value))'),
  'GRUP staging prevents precision loss on commercial gross/discount/net and fiscal replay');
yes(groupSnapshotRepo.includes("$this->participantCents($row['A_PAGAR'] ?? null)")
    && groupSnapshotRepo.includes("$this->participantCents($row['PAGAMENT'] ?? null)")
    && groupSnapshotRepo.includes("Group participant payment exceeds its obligation")
    && groupSnapshotRepo.includes("DecimalAmount::cents($value)"),
  'GRUP SIF rechecks each member paid <= due in exact cents before fiscal snapshot');
yes(groupCommercialStager.includes('if (is_int($value))')
    && groupCommercialStager.includes('(string) (int) $value === $value')
    && !groupCommercialStager.includes("return (int) $raw;"),
  'GRUP staging source IDs reject bools/floats/overflow and nonliteral aliases');
yes(groupSnapshotRepo.includes('HORES, GTAF')
    && groupSnapshotRepo.includes("trim((string) ($row['GTAF'] ?? ''))")
    && groupSnapshotRepo.includes("unset($row['GTAF'])")
    && groupSnapshotRepo.includes("Group course has no active GTAF payment scope"),
  'GRUP SIF rechecks WEB GTAF course eligibility without altering frozen intent JSON');
yes(groupSnapshotRepo.includes('CURS = ? LIMIT 2')
    && groupSnapshotRepo.includes('Group course edition key is not unique')
    && groupSnapshotRepo.includes('Invalid group course academic year')
    && groupSnapshotRepo.includes("unset($row['GTAF']);"),
  'GRUP SIF rejects ambiguous course editions and keeps GTAF out of frozen intent');
yes(groupSnapshotRepo.includes('ORDER BY ID LIMIT 2001')
    && groupSnapshotRepo.includes('count($rows) > 2000')
    && groupSnapshotRepo.includes('Group IDPAG has mixed active enrollment types'),
  'SIF checks whole bounded active IDPAG membership before fiscal snapshot');
yes(groupSnapshotRepo.includes('WHERE IDPAG = ? LIMIT 2')
    && groupSnapshotRepo.includes("if ($stmt->fetch(\\PDO::FETCH_ASSOC) !== false)")
    && groupSnapshotRepo.includes('Group has multiple legacy responsible records'),
  'SIF revalidates one responsible GRUP row rather than choosing an arbitrary fiscal target');
yes(groupIntent.includes('The PAY client sends a canonical DECIMAL string')
    && groupIntent.includes('$cents = $this->moneyToCents($value);')
    && !groupIntent.includes('moneyToCents((string) $value)'),
  'GRUP SIF request amount rejects noncanonical scalars before stage/intent');
yes(groupIntent.includes('if (is_int($value))')
    && groupIntent.includes('(string) (int) $value === $value')
    && groupIntent.includes("preg_match('/^[1-9][0-9]*$/D', $value)"),
  'GRUP signed IDPAG refuses casts of arrays/bools/floats and nonliteral integers');
yes(groupIntent.includes('new ConfirmedInvoicePaymentBalanceReader()')
    && groupIntent.includes('return preg_match($canonical, $left) === 1')
    && !groupIntent.includes('number_format(max(0.0, (float)')
    && !groupIntent.includes('number_format((float) $left'),
  'GRUP reuses only canonical literal bank terms and confirmed SIF receipt balance');
yes(groupReceiptProducer.includes('private static function positiveGroupIdpag(mixed $value)')
    && groupReceiptProducer.includes("self::positiveGroupIdpag($snapshot['payment']['idpag'] ?? null)")
    && groupReceiptProducer.includes("self::positiveGroupIdpag($payment['IDPAG'] ?? null)")
    && groupReceiptProducer.includes("'confirmation_scope' => 'RECEIPT_ONLY'")
    && groupReceiptProducer.includes("'NOTIFY|GROUP_RECEIPT_CONFIRMED|ORDER:'"),
  'GRUP receipt-only outbox requires canonical frozen group and persisted confirmed CHARGE');
yes(groupPayloadBuilder.includes('Group discount lacks frozen gross amount')
    && groupPayloadBuilder.includes('Group gross, discount and net are inconsistent')
    && groupPayloadBuilder.includes('Group fiscal snapshot contains duplicate inscription IDs')
    && groupPayloadBuilder.includes('Group fiscal snapshot mixes distinct IDPAGs')
    && groupPayloadBuilder.includes('private function positiveId(mixed $value')
    && groupPayloadBuilder.includes("array_key_exists('idpag', $payment)"),
  'GRUP fiscal payload rejects unrelated/duplicate members and contradictory price evidence');
yes(groupInvoiceSource.includes('private function positiveGroupIdpag(mixed $value)')
    && groupInvoiceSource.includes('return $this->positiveGroupIdpag($notification')
    && groupInvoiceSource.includes('$idpag = $this->positiveGroupIdpag(')
    && groupInvoiceSource.includes('GroupSchoolPayerTakeoverGuard'),
  'GRUP callback and frozen invoice stage retain literal IDPAG and main school guard');
yes(groupInvoiceSource.includes('private function assertFrozenReceiptBeforeStaging(')
    && (groupInvoiceSource.match(/\$this->assertFrozenReceiptBeforeStaging\(\$notification, \$snapshot\);/g) || []).length === 2
    && groupInvoiceSource.includes("Group pre-staging receipt is not a signed approved EUR callback")
    && groupInvoiceSource.includes("Group callback IDPAG differs from frozen group scope")
    && groupInvoiceSource.includes("Group callback amount differs from frozen fiscal receipt"),
  'GRUP refuses unsigned or mismatched callback before any fiscal staging');
yes(groupInvoiceSource.includes('DecimalAmount::cents($value)')
    && !groupInvoiceSource.includes("number_format((float) $notification['IMPORT']"),
  'GRUP signed receipt money rejects float normalization');
yes(groupInvoiceSource.includes('GroupSchoolPayerTakeoverGuard'),
  'main group school-payer takeover replay guard survives integration');
yes(groupViewSource.includes("'nom_cognom_titular_erroni'")
    && declaredPayerUi.includes("text('Nom del pagador declarat')"),
  'GRUP name error span and payer label match the browser behavior');

yes(pack.webRuntimeFiles.includes('inc/GroupBillingHandoffPolicy.php') &&
    webDependencies.includes('inc/GroupBillingHandoffPolicy.php'),
  'same-environment GRUP handoff helper is declared in PAY runtime and private inventory');
yes(groupBillingPage.includes('GroupBillingHandoffPolicy::assertPost(') &&
    groupBillingPage.includes('GroupBillingHandoffPolicy::declaredPayer($_POST,') &&
    !groupBillingPage.includes("(string) ($_POST['dni'] ?? '')"),
  'GRUP billing page permits explicit stage origin and reads editable payer nif');
yes(groupHandoffPolicy.includes('PrismaPayUrls::webBase()') &&
    groupHandoffPolicy.includes("in_array($site, ['', 'same-site'], true)") &&
    groupHandoffPolicy.includes("if (!$confirmed)"),
  'only initial WEB-to-PAY form may use same-site approved WEB origin');
yes(groupHandoffPolicy.includes("$confirmationFlag !== null && $confirmationFlag !== '1'") &&
    groupHandoffPolicy.includes("if ($origin === $payOrigin") === false &&
    groupHandoffPolicy.includes("$origin === $payOrigin"),
  'confirmed billing remains restricted to the configured PAY origin');
yes(editionView.includes("$this->edicions[0] = new Edicio(") &&
    !editionView.includes("$dataRes, $dniTutor, $fiss"),
  'GRUP uses correct Edicio argument order without legacy tutor variable');
yes(editionView.includes("new EdicioPack($cursEd, $idUrl, 'ordinador'"),
  'PACK edition uses deterministic WEB device argument');

yes(checkout.includes("($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'"),
  'shared checkout is POST-only');
yes(checkout.includes('PrismaPayUrls::assertSignedRedsysCallbackUrl('),
  'Redsys signed callback exact URL preflight');
yes(checkout.includes('GroupBillingScopeReader::activePaymentType('),
  'server-only G/P discriminator');
yes(checkout.includes('GroupBillingScopeReader::assertPreparedIntent('),
  'SIF-only checkout cannot construct legacy order');
yes(checkout.includes('GroupBillingScopeReader::groupIntentEchoMatches('),
  'GRUP exact echoed SIF intent validated');
yes(checkout.includes('PayGroupReturnContext::assertSameOriginPost()'),
  'GRUP same-origin check before SIF intent');
yes(checkout.indexOf('PayGroupReturnContext::assertSameOriginPost();') <
    checkout.indexOf('GroupBillingScopeReader::activePaymentType('),
  'shared PACK/GRUP Host and Origin admission precedes the first enrollment-type SELECT');
// Imported verbatim from owner PRs #1164/#1174: these are pure defensive
// contracts for a future N-F1/one-CHARGE writer, NEVER authorization to run it.
yes(packPartitionPlanner.includes("preg_match('/^NIF:[A-Z0-9]{9}$/D'") &&
    packPartitionPlanner.includes('count($recipients) < 2'),
  'owner UC088 partition planner demands canonical bounded multi-recipient NIF');
yes(packChargeGuard.includes("self::uuid($allocation['uuid_payment'] ?? null) !== $uuidPayment") &&
    packChargeGuard.includes("self::uuid($lot['uuid_payment'] ?? null) !== $uuidPayment"),
  'all fiscal allocations and enrollment lots belong to identical UUID_PAYMENT');
yes(packChargeGuard.includes("($plan['required_charge_count'] ?? null) !== 1") &&
    packChargeGuard.includes("($payment['idpag'] ?? null) !== (string) $idpag") &&
    packChargeGuard.includes("($plan['currency'] ?? null) !== 'EUR'") &&
    packChargeGuard.includes("self::uuid($plan['uuid_operation'] ?? null)") &&
    packChargeGuard.includes("hash_equals($expectedKey, $part['invoice_idempotency_key'])") &&
    packChargeGuard.includes("self::uuid($lot['uuid_line'] ?? null)") &&
    packChargeGuard.includes("PACK CHARGE invoice allocation must be positive") &&
    packChargeGuard.includes("Persisted PACK fund lot must be positive"),
  'new-F1 key and 1-CHARGE/PACK cents identity cannot be coerced at fiscal result boundary');
yes(packAtomicScalarRunner.includes('Guard::assertMatches($p, [], $payment, $lots)') &&
    packAtomicScalarRunner.includes("'required_charge_count'") &&
    packAtomicScalarRunner.includes("'existing_invoice_allocations'") &&
    packAtomicWorkflow.includes('php sif/tests/run-uc015-pack-atomic-result-scalar-no-db.php'),
  'standalone real multi-recipient atomic guard smoke is declared in offline CI');
yes(packMultirecipientRunner.includes('PackMultiRecipientReceiptPartitionPlannerTest::class') &&
    packMultirecipientRunner.includes('PackMultiRecipientAtomicResultGuardTest::class'),
  'no-DB pure owner tests remain wired');
yes(pack.sifFiles.includes('src/Service/PackMultiRecipientFrozenRecipientGuard.php') &&
    packFrozenGuard.includes('self::positiveCanonicalId(') &&
    packFrozenGuard.includes("(string) (int) $value !== $value") &&
    packMultirecipientRunner.includes('PackMultiRecipientFrozenRecipientGuardTest::class'),
  'frozen multi-recipient consent rejects JSON IDPAG/pack aliases and is included in release');
yes(sourceFile('sif/src/Repository/PackMultiRecipientLockedCoverageRepository.php')
      .includes('PackMultiRecipientFrozenRecipientGuard::assertMatches($frozen, $commercial, $idpag)'),
  'locked fiscal coverage verifies immutable per-enrollment F01 consent before partition');
yes(packFrozenGuard.includes('public static function assertOriginMatches(') &&
    packFrozenGuard.includes("self::positiveCanonicalId($snapshot['pack']['ID_PACK'] ?? null)") &&
    packFrozenGuard.includes("(string) $packId !== $matches[2]") &&
    sourceFile('sif/src/Repository/PackMultiRecipientLockedCoverageRepository.php')
      .includes('PackMultiRecipientFrozenRecipientGuard::assertOriginMatches(') &&
    sourceFile('sif/tests/run-uc087-f01-nif-shape-no-db.php')
      .includes('if ($checks !== 66)'),
  'F01 frozen consent binds to both locked PACK operation and intent source IDs');
yes(packStaging.includes('self::assertNoUntrustedFiscalRecipients($snapshot);') &&
    packStaging.includes("[$item, $item['inscription'] ?? null]") &&
    packStaging.includes('array_key_exists($field, $member)') &&
    packStaging.includes('PACK item fiscal recipient requires SIF confirmation') &&
    packStaging.indexOf('self::assertNoUntrustedFiscalRecipients($snapshot);') <
      packStaging.indexOf('->stage(', packStaging.indexOf('public function create(')),
  'SIF staging rejects nested PAY fiscal maps BEFORE commercial persistence');
const typedStagePos = packStaging.indexOf('private function positiveInt(mixed $value');
const typedMoneyPos = packStaging.indexOf('private function positiveMoney(mixed $value');
const moneyEqualsPos = packStaging.indexOf('private function moneyEquals(mixed $left');
const typedStage = typedStagePos >= 0 && typedMoneyPos > typedStagePos
  ? packStaging.slice(typedStagePos, typedMoneyPos) : '';
const typedMoney = typedMoneyPos >= 0 && moneyEqualsPos > typedMoneyPos
  ? packStaging.slice(typedMoneyPos, moneyEqualsPos) : '';
yes(typedStage.includes('!is_int($value) && !is_string($value)') &&
    typedStage.includes("(string) (int) $canonical !== $canonical") &&
    typedMoney.includes('!is_string($value)') &&
    !typedMoney.includes('str_replace(\',\', \'.\', (string) $value)'),
  'PACK SIF staging rejects coerced IDs, overflows, and binary-float money');
yes(packStagingShapeRunner.includes("ReflectionClass(RedsysPackPaymentIntentService::class)") &&
    packStagingShapeRunner.includes("getMethod('positiveInt')") &&
    packStagingShapeRunner.includes("getMethod('positiveMoney')"),
  'real PACK SIF input shape is covered by a no-DB runner');
yes(packStagingShapeRunner.includes("getMethod('assertNoUntrustedFiscalRecipients')") &&
    packStagingShapeRunner.includes("['inscription'") &&
    packStaging.includes("!is_string($sourceTypeInput)") &&
    packStaging.includes("!is_string($sourceIdInput) && !is_int($sourceIdInput)") &&
    packStaging.includes("!is_string($currencyInput)") &&
    packStaging.includes("!is_string($terminalInput) && !is_int($terminalInput)") &&
    packStaging.includes("!is_string($createdByInput)"),
  'PACK SIF ingress validates top-level JSON types and nested fiscal selector fields');

yes(packConfirmation.includes("foreach (['recipients', 'pack_recipients', 'fiscal_recipients',") &&
    packConfirmation.includes("'confirmed_pack_recipients'") &&
    packConfirmation.includes("$recipientCharacters > 120") &&
    packConfirmation.includes("SifException::validation('PACK fiscal recipient exceeds AEAT NombreRazon limit')"),
  'PACK signed SIF issuer preserves F-01 fail closed and AEAT 120 Unicode recipient limit');
yes(packWebConfirmation.includes("unset($_SESSION[self::SESSION_KEY]['entries'][self::scopeSlot($scope)]['confirmed'])") &&
    packWebConfirmation.includes("CourseBillingConfirmation::normalize($billing)") &&
    packWebConfirmation.includes("$nameCharacters > 120") &&
    packWebConfirmation.includes("BILLING_FIELD_INVALID_name") &&
    packBillingPage.includes("require_once __DIR__ . '/inc/FiscalRecipientIdentification.php'") &&
    packBillingPage.includes("($field === 'name' ? '120' : '180')"),
  'PACK browser edit enforces recipient 120 after authentic CSRF nonce revocation; payer remains independent');
yes(packSingleRecipientBoundary.includes("if ($sourceType === 'PACK')") &&
    packSingleRecipientBoundary.includes("'billing_by_inscription', 'recipient_by_inscription'") &&
    packSingleRecipientBoundary.includes("'billing', 'recipient', 'recipients'") &&
    packSingleRecipientBoundary.includes("foreach ($itemFiscalFields as $key)") &&
    historicPackWorkerRunner.includes("Boundary::assertSupported($snapshot, 'PACK')") &&
    historicPackWorkerRunner.includes("['confirmed_pack_scope'][$field]") &&
    historicPackWorkerRunner.includes("['items'][1]['inscription'][$field]"),
  'historical PACK recipient maps are rejected at worker even if PAY admission predates guards');
yes(packSingleRecipientBoundary.includes('audited N-invoice/one-CHARGE executor') &&
    sourceFile('sif/src/Service/SharedReceiptWorkerBridge.php')
      .includes('SharedSingleRecipientWorkerBoundary::assertSupported('),
  'runtime still rejects multi-recipient settlement; pure planner is NOT an executor');

yes(pack.webRuntimeFiles.includes('inc/PackPaymentConfirmationPost.php') &&
    webDependencies.includes('inc/PackPaymentConfirmationPost.php') &&
    pack.webRuntimeFiles.includes('inc/PackIntentResponseGuard.php') &&
    webDependencies.includes('inc/PackIntentResponseGuard.php'),
  'typed PACK POST and SIF echo shipped in private PAY runtime');
yes(packGate.includes('LEFT JOIN curs c ON c.ANY=i.ANY') &&
    !packGate.includes('INNER JOIN curs c ON') &&
    packGate.includes("['course']['NOM_CURS'] === ''"),
  'PACK academic LEFT JOIN preserves orphan enrollments for fail-closed validation');
yes(packGate.includes('LIMIT 2001') &&
    packGate.includes('$expectedRows > self::MAX_PACK_ENROLLMENTS') &&
    packGate.includes('count($rows) > self::MAX_PACK_ENROLLMENTS') &&
    packGate.includes('$fetchStatus !== null || count($rows) !== $expectedRows'),
  'PACK gate never reads or approves an incomplete over-2000 enrollment family');
yes(checkout.includes('PackPaymentConfirmationPost::requireFields($_POST)') &&
    checkout.indexOf('PackPaymentConfirmationPost::requireFields($_POST)') <
      checkout.indexOf('PackPaymentGate::assertCanPrepare(') &&
    !checkout.includes("(string) ($_POST['pack_checkout_token'] ?? '')") &&
    !checkout.includes("(string) ($_POST['pack_billing_nonce'] ?? '')") &&
    packPost.includes('!is_string($token)') &&
    packPost.includes('!is_string($nonce)'),
  'PACK typed nonce and token are verified before WEB SQL or SIF intent');
yes(checkout.includes('PackIntentResponseGuard::canonicalOrder(') &&
    checkout.indexOf('PackIntentResponseGuard::canonicalOrder(') <
      checkout.indexOf('PayPackReturnContext::remember(') &&
    packEcho.includes('PACK_INTENT_CONTRACT_MISMATCH') &&
    packEcho.includes("!is_string($intent[$field] ?? null)"),
  'PACK signed intent echo has exact UUID, identity, amounts and status');

yes(packGate.includes('PayPackReturnContext::assertSameOriginPost();') &&
    packGate.indexOf('PayPackReturnContext::assertSameOriginPost();') <
      packGate.indexOf('$stmt = $db->prepare('),
  'PACK scope uses the identical PAY POST origin guard before its own SQL');
// The integrated PACK WEB writer must not be published without all three
// reviewed private runtime helpers, and its cents and fiscal handoff guards.
for (const helper of [
  'inc/PackEnrollmentMoneyAllocator.php',
  'inc/PackEnrollmentPostCommitMailer.php',
  'inc/PackEnrollmentRequestFingerprint.php',
]) {
  yes(pack.webRuntimeFiles.includes(helper), 'PACK WEB runtime helper declared: ' + helper);
  yes(packWriter.includes("require_once __DIR__ . '/../" + helper + "'"),
    'PACK writer loads its own helper: ' + helper);
}
yes(packWriter.includes('PackEnrollmentMoneyAllocator::allocate(') &&
    packWriter.includes('PackEnrollmentPostCommitMailer::deliver(') &&
    packWriter.includes('PackEnrollmentRequestFingerprint::hash('),
  'PACK WEB enrollment price, fingerprint and notification services wired');
yes(packGate.includes('$roundedPercentHundredths = $base === 0 ? 0 : intdiv(') &&
    !packGate.includes('$expectedDiscount = intdiv('),
  'PACK gate checks rounded percentage from authoritative cents, never reverse');
yes(packInvoice.includes('Pack invoice total does not match validated Redsys amount') &&
    !packInvoice.includes('number_format((float)'),
  'PACK legacy fallback requires exact invoice/receipt cents, not rounded float');

yes(packGate.includes('hash_equals($journalFingerprint, $fingerprint)') &&
    packGate.includes('hash_equals($journalRequestId, $requestId)') &&
    packGate.includes('isset($immutableFields[$key]) && array_key_exists($key, $result)'),
  'PACK commercial RID/RH1 and immutable field provenance guards survived consolidation');
yes(pack.sifFiles.length >= 961 && pack.webRuntimeFiles.length >= 674 &&
    pack.webFiles.length >= 124 && webDependencies.length >= 78 &&
    pack.sifFiles.includes('src/Service/DiscountEvidenceSubmissionService.php') &&
    pack.webRuntimeFiles.includes('inc/Uc116DocumentaryAcceptanceService.php'),
  'release includes current main UC116/temporal modules AND PACK/GRUP additions');

yes(checkout.includes('PayPackReturnContext::remember('),
  'PACK return selector materialized only from validated SIF intent');
yes(checkout.includes('PayGroupReturnContext::remember('),
  'GRUP return selector remains intact');
yes(checkout.includes('/respostaPagamentPack.php?view=') &&
    checkout.includes("'?groupview=' . $groupReturnView"),
  'PACK and GRUP have separate read-only browser returns');
yes(checkout.indexOf('GroupBillingScopeReader::assertPreparedIntent(') <
    checkout.indexOf('PayPackReturnContext::remember('),
  'verified intent comes before PACK return token');
yes(!/\$id\s*=\s*time\s*\(/.test(checkout) &&
    !checkout.includes("'/realitzaPagamentGrupAutomatic.php?idPag='"),
  'no synthesized order or legacy V1 merchant callback fallback');
yes(packContext.includes("($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'") &&
    packContext.includes("($origin !== PrismaPayUrls::base()"),
  'PACK return write capability requires PAY POST and origin');
yes(builder.includes("'respostaPagamentPack.php'") &&
    builder.includes("'ajax/consultar_estat_pagament_pack.php'") &&
    builder.includes("'js1619773569/pay-pack-return.js'"),
  'PACK return handlers are included by PAY private builder');
yes(builder.includes('const packReturnFiles = [') &&
    builder.includes("payPrefix + file"),
  'PACK return builder uses private PAY target path');
yes(composer.includes('GROUP_RECEIPT_CONFIRMED') &&
    composer.includes('(new GroupReceiptMailPolicy())->assertCommittedAllocations('),
  'canonical notification composer reads persisted GRUP ledger');
yes(composer.includes("trim((string) ($row['UUID_FACTURA'] ?? '')) !== ''"),
  'GRUP responsible cannot accidentally receive third-party invoice PDF');
yes(groupLedger.includes('payment_allocation') &&
    groupLedger.includes('UUID_PAYMENT') &&
    groupLedger.includes('INVOICE_PAYMENT'),
  'GRUP receipt ledger checked by true payment UUID and type');
yes(groupIntent.includes('assertNoBankEvidenceForReuse(') &&
    groupIntent.includes('redsys_signed_callback_evidence') &&
    groupIntent.includes('redsys_callback_queue'),
  'GRUP cannot reuse an intent after signed bank evidence');
yes(editionView.includes('packIdFromLegacyObservations((string) $observacions)') &&
    editionView.includes('$stmtInfoPack->bind_param("i", $idInfoPack);'),
  'PACK view resolves only validated integer ID_PACK metadata');
yes((editionView.match(/LIMIT 2001/g) || []).length === 1 &&
    editionView.includes('COUNT(*) AS member_count') &&
    editionView.includes('COUNT(DISTINCT `ANY`, `MES`, `CURS`) AS course_count') &&
    editionView.includes('if ((int) $groupMemberCount < 1 || (int) $groupMemberCount > 2000') &&
    editionView.includes("WHERE IDPAG = ? AND TIPUS_INSC = 'G'") &&
    editionView.includes("WHERE i.IDPAG = ? AND i.TIPUS_INSC = 'G'") &&
    editionView.includes("IN ('0','1','M')"),
  'GRUP preview counts every active G member (including single-course >2000)');
yes(editionView.includes('$stmtInfoCurs->bind_param("iss", $anyInsc, $mesInsc, $cursInsc);') &&
    editionView.includes('$stmt->bind_param("i", $idPreu);'),
  'GRUP/PACK course/price identifiers retain INT plus string MES types');
yes(editionView.includes('PACK_VIEW_INFO_NOT_FOUND') &&
    editionView.includes('PACK_VIEW_EDITION_INFO_UNAVAILABLE') &&
    editionView.includes('PACK_VIEW_MEMBERS_NOT_FOUND') &&
    editionView.includes('PACK_VIEW_SCOPE_NOT_FOUND'),
  'PACK preview never renders empty/invalid course, title or enrollment data');
yes(groupReturn.includes("($entry['idpag'] ?? null) !== $idpag") &&
    groupReturn.includes("($entry['uuid_intent'] ?? null) !== strtolower($intentUuid)") &&
    groupReturn.includes('GROUP_RETURN_ATTEMPT_CONFLICT'),
  'DS_ORDER collision with a different IDPAG, UUID or snapshot rejects reuse');
yes(groupReturn.includes("!is_string($entry['source_id'] ?? null)") &&
    groupReturn.includes("preg_quote((string) $entry['idpag'], '/')") &&
    groupReturn.includes("PAID_BEFORE:(?:0|[1-9][0-9]{0,12})"),
  'cached GROUP return checks immutable typed source scope before SIF query');
yes(groupReturn.includes('GROUP_RETURN_ATTEMPT_CONFLICT') &&
    groupReturn.includes("($entry['uuid_intent'] ?? null) === strtolower($intentUuid)"),
  'GRUP return selector binds immutable intent UUID and rejects conflicting DS_ORDER reuse');
yes(groupReturn.includes("($entry['uuid_intent'] ?? null)") &&
    groupReturn.includes("throw new RuntimeException('GROUP_RETURN_CONTEXT_UNAVAILABLE', 410)"),
  'GRUP old return session without SIF UUID is rejected');
yes(groupScope.includes("preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuid)"),
  'signed SIF GRUP intent UUID has canonical shape before bank redirect');
yes(groupAjax.includes("$identity['uuid_intent']") &&
    groupAjax.includes('PayGroupStatusClient())->read('),
  'private GRUP return propagates immutable SIF UUID from session');
yes(groupStatusClient.includes("$request['uuid_intent'] = strtolower($uuidIntent)") &&
    groupStatusClient.includes("GROUP_STATUS_IDENTITY_INVALID"),
  'signed PAY status transport includes canonical immutable UUID');
yes(groupStatusApi.includes("array_key_exists('uuid_intent', $input)") &&
    groupStatusApi.includes("if ($hasIntentUuid && (!is_string($intentUuid)"),
  'explicit signed null UUID never downgrades to old GRUP order-only lookup');
yes(groupStatusApi.includes("$maxBodyBytes = 4096;") &&
    groupStatusApi.includes("file_get_contents('php://input', false, null, 0, $maxBodyBytes + 1)") &&
    groupStatusApi.includes("error_log('GROUP_STATUS_API_FAIL kind='") &&
    !groupStatusApi.includes('JsonResponse::fromThrowable($error)'),
  'GRUP status body is size-bounded and public errors are redacted before HMAC/DB');
yes(groupStatusApi.includes("['ds_order', 'idpag', 'uuid_intent']") &&
    groupStatusApi.includes('$intentUuid'),
  'SIF group-status HMAC endpoint accepts typed UUID identity');
yes(groupStatusService.includes("strtolower((string) ($intent['UUID_INTENT'] ?? '')) !== strtolower($uuidIntent)") &&
    groupStatusService.includes("SifException::notFound('Group receipt not found')"),
  'SIF status refuses UUID mismatch without exposing the foreign order');
yes(groupConfirmation.includes('group_recipients') &&
    groupConfirmation.includes('billing_by_inscription') &&
    groupConfirmation.includes('multi-recipient billing'),
  'GRUP multi-recipient maps rejected until verified F1 settlement exists');
yes(packConfirmation.includes('pack_recipients') &&
    packConfirmation.includes('recipient_by_inscription') &&
    packConfirmation.includes('multi-recipient billing'),
  'PACK multi-recipient maps rejected until verified F1 settlement exists');
yes(historical.includes('GroupLegacyCallbackVerifier::verify(') &&
    historical.includes('GroupLegacyReviewInbox::store(') &&
    !/INSERT\s+INTO\s+factures|UPDATE\s+inscripcions/i.test(historical),
  'V1 GRUP callback remains signed review custody without legacy fiscal writes');

console.log('PASS UC016 consolidated static/release contract: ' + passed +
  ' assertions, no DB/HTTP/SMTP/AEAT');
