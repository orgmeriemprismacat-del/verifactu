#!/usr/bin/env node
'use strict';

/**
 * UC-112: read-only source contract probe for the pre-TPV freeze and recovery.
 * Does not run PHP, MySQL, bank calls, migrations, flags or deployments.
 * Run on a complete repository checkout:
 *   node sif/tests/uc112-pre-tpv-frozen-snapshot-contract.cjs
 * Run its self-tests without a checkout:
 *   node sif/tests/uc112-pre-tpv-frozen-snapshot-contract.cjs --self-test
 */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const stagers = [
  'CoursePaymentCommercialStager',
  'PackPaymentCommercialStager',
  'GiftPurchaseCommercialStager',
  'GroupInvoiceCommercialStager',
  'UsocCommercialStager',
  'PrismaStudentCourseCheckoutService',
];
const recoveryServices = [
  'RedsysPaymentIntentService',
  'RedsysGroupPaymentIntentService',
  'RedsysPackPaymentIntentService',
  'VerifiedIntentRetirementService',
];
const packageRequired = [
  ...recoveryServices.map(n => `src/Service/${n}.php`),
  'src/Service/VerifiedSharedIntentRetirementService.php',
  'src/Service/VerifiedCourseIntentRetirementService.php',
  'database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql',
  'scripts/retire-verified-course-intent.php',
  'scripts/retire-verified-shared-intent.php',
];

const frozenPriceTax = src => src.includes("'price_snapshot_json' =>") && src.includes("'tax_snapshot_json' =>");
const scopeLocked = src => src.includes('findUnnotifiedBySource(')
  && /findUnnotifiedBySource\([\s\S]{0,180}?\$idpag,[\s\S]{0,160}?\btrue\b/.test(src);
const sourcesProtected = src => [
  'redsys_signed_callback_evidence', 'redsys_notifications', 'payment_transaction',
  'payment_external_receipt_claim', 'redsys_callback_queue',
].every(token => src.includes(token));
// The generic replay runner gained six PDO-negative paths (3 phases × 2
// ordinary/1062 entrypoints). Guard against a stale fixed PASS denominator.
const genericReplayAccounting = src =>
  src.includes("exit($failed === 0 && $passed === 35 ? 0 : 1);")
  && src.includes("foreach (['prepare_false', 'execute_false', 'fetch_false'] as $phase)")
  && src.includes('foreach ([false, true] as $duplicate)')
  && src.includes("$check('Signed bank ' . $phase . ' fails closed on '");

const orderedBilling = src => {
  const confirm = src.indexOf('CourseBillingConfirmation::requireConfirmed');
  const create = src.indexOf('(new SifRedsysCourseIntentClient())->create');
  return confirm >= 0 && create > confirm;
};
const manifestComplete = (manifest, needed) => Array.isArray(manifest.sifFiles)
  && needed.every(name => manifest.sifFiles.includes(name));
const exactPositiveId = src =>
  src.includes('!is_int($value) && !is_string($value)')
  && src.includes("$digits = ltrim($normalized, '0')")
  && src.includes('strlen($digits) > strlen($max)')
  && src.includes('strcmp($digits, $max) > 0');

function selfTest() {
  let passed = 0;
  const check = (name, fn) => { fn(); ++passed; console.log('[PASS] fixture ' + name); };
  check('price+tax must both be present', () => {
    assert.equal(frozenPriceTax("'price_snapshot_json' => $price, 'tax_snapshot_json' => $tax"), true);
    assert.equal(frozenPriceTax("'price_snapshot_json' => $price"), false);
  });
  check('shared lookup must lock the IDPAG scope', () => {
    assert.equal(scopeLocked("findUnnotifiedBySource($db, 'PACK', $id, true, $idpag, true)"), true);
    assert.equal(scopeLocked("findUnnotifiedBySource($db, 'PACK', $id, true, $idpag, false)"), false);
  });
  check('all five bank evidence sources are necessary', () => {
    const complete = [
      'redsys_signed_callback_evidence', 'redsys_notifications', 'payment_transaction',
      'payment_external_receipt_claim', 'redsys_callback_queue',
    ].join(' ');
    assert.equal(sourcesProtected(complete), true);
    assert.equal(sourcesProtected(complete.replace('redsys_callback_queue', '')), false);
  });
  check('generic replay denominator includes the six new PDO cases', () => {
    const complete = [
      "exit($failed === 0 && $passed === 35 ? 0 : 1);",
      "foreach (['prepare_false', 'execute_false', 'fetch_false'] as $phase)",
      'foreach ([false, true] as $duplicate)',
      "$check('Signed bank ' . $phase . ' fails closed on '",
    ].join('\n');
    assert.equal(genericReplayAccounting(complete), true);
    assert.equal(genericReplayAccounting(complete.replace('$passed === 35', '$passed === 29')), false);
    assert.equal(genericReplayAccounting(complete.replace('foreach ([false, true] as $duplicate)', '')), false);
  });
  check('billing confirmation must precede the SIF request', () => {
    const a = 'CourseBillingConfirmation::requireConfirmed';
    const b = '(new SifRedsysCourseIntentClient())->create';
    assert.equal(orderedBilling(a + b), true);
    assert.equal(orderedBilling(b + a), false);
  });
  check('manifest must include every required source', () => {
    assert.equal(manifestComplete({sifFiles: ['a', 'b']}, ['a', 'b']), true);
    assert.equal(manifestComplete({sifFiles: ['a']}, ['a', 'b']), false);
  });
  check('overflow guard requires type, decimal normalization and lexical max', () => {
    const complete = [
      '!is_int($value) && !is_string($value)',
      "$digits = ltrim($normalized, '0')",
      'strlen($digits) > strlen($max)',
      'strcmp($digits, $max) > 0',
    ].join(' ');
    assert.equal(exactPositiveId(complete), true);
    assert.equal(exactPositiveId(complete.replace('strcmp($digits, $max) > 0', '')), false);
  });
  console.log(`UC-112 source probe self-test: ${passed} PASS / 0 FAIL; only synthetic fixtures tested`);
}

function probe() {
  const root = path.resolve(__dirname, '../..');
  const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
  const svc = name => read(`sif/src/Service/${name}.php`);
  const content = Object.fromEntries([...stagers, ...recoveryServices,
    'CommercialTaxSnapshotGuard', 'RedsysCallbackService',
  ].map(n => [n, svc(n)]));
  const courseValidator = svc('CourseIntentSnapshotValidator');
  const offlineSuite = read('sif/tests/run-uc112-selective-offline.php');
  const genericReplayRunner = read('sif/tests/run-uc112-generic-bank-custody-replay-no-db.php');
  const generic = content.RedsysPaymentIntentService;
  const group = content.RedsysGroupPaymentIntentService;
  const pack = content.RedsysPackPaymentIntentService;
  const retirement = content.VerifiedIntentRetirementService;
  const callback = content.RedsysCallbackService;
  const tax = content.CommercialTaxSnapshotGuard;
  const web = read('web/pagina_efectuar_pagament_automatic.php');
  const endpoint = read('sif/public/api/redsys/intents/create.php');
  const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
  let passed = 0, failed = 0;
  const check = (name, ok) => {
    if (ok) ++passed; else ++failed;
    console.log(`[${ok ? 'PASS' : 'FAIL'}] ${name}`);
  };
  for (const name of stagers) check(`${name}: frozen price and fiscal snapshot`, frozenPriceTax(content[name]));
  check('Fiscal payload binds the same commercial UUID', tax.includes('hash_equals($operationUuid, $payloadUuid)'));
  check('Fiscal payload is compared to frozen TAX_SNAPSHOT_JSON',
    tax.includes('TAX_SNAPSHOT_JSON') && tax.includes('$this->assertMatches($snapshot, $payload)'));
  check('Callback compares literal signed DS_ORDER', callback.includes("($intent['DS_ORDER'] ?? '') === $payload['ds_order']"));
  check('Callback checks the amount, currency and terminal',
    ['EXPECTED_AMOUNT', 'CURRENCY', 'TERMINAL'].every(s => callback.includes(s)));
  check('WEB confirms billing before opening the SIF intent', orderedBilling(web));
  const fiscalBillingPolicy = svc('CourseBillingConfirmationPolicy');
  check('CURS PAY->SIF fiscal recipient retains current main 120-character name boundary',
    fiscalBillingPolicy.includes("'name' => [2, 120]")
      && !fiscalBillingPolicy.includes("'name' => [2, 150]")
      && fiscalBillingPolicy.includes("CourseBillingConfirmationPolicy"));
  const webBillingPolicy = read('web/inc/CourseBillingConfirmation.php');
  const webBillingForm = read('web/pagina_confirmar_facturacio_automatic.php');
  check('CURS browser and WEB normalization preserve merged main 120-character fiscal name',
    webBillingPolicy.includes("'name' => [2, 120]")
      && !webBillingPolicy.includes("'name' => [2, 150]")
      && webBillingForm.includes('maxlength="120" name="billing_name"'));
  const fiscalMapper = read('sif/src/Aeat/FiscalSnapshotFactory.php');
  const invoiceValidator = svc('InvoicePayloadValidator');
  check('CURS invoice and AEAT preflight preserve merged 120-character recipient bound',
    fiscalMapper.includes('assertAeatRecipientNameLength($billing[\'name\']);')
      && fiscalMapper.includes('$characters > 120')
      && invoiceValidator.includes('FiscalSnapshotFactory::assertCanonicalRecipientForDocument($payload);'));
  check('Signed generic endpoint enforces its source boundary',
    endpoint.includes('InternalApiAuthenticator(')
      && endpoint.includes('(new RedsysGenericIntentSourceGuard())->assertAllowed($sourceType)'));
  check('UC-112 generic bank replay runner preserves exact 35-check accounting',
    genericReplayAccounting(genericReplayRunner)
      && offlineSuite.includes("'sif/tests/run-uc112-generic-bank-custody-replay-no-db.php'"));
  check('Normal replay and duplicate 1062 share a locked generic handler',
    generic.includes('return $this->reuseExistingIntent($db, $intent, $responseContract);')
      && generic.includes('return $this->reuseExistingIntent($db, $intent, $responseContract, $exception);')
      && generic.includes("findByDsOrder($db, $expected['ds_order'], true)"));
  const stager = content.CoursePaymentCommercialStager;
  const replayTest = read('sif/tests/run-uc112-course-staging-replay-fakepdo.php');
  const apSource = content.PrismaStudentCourseCheckoutService;
  const apTest = read('sif/tests/run-uc112-specialized-bank-reuse-no-db.php');
  const apStart = apSource.indexOf('private function assertNoUnsettledIntent(');
  const apEnd = apStart < 0 ? -1 : apSource.indexOf('private function enrollment(', apStart);
  const apMethod = apStart < 0 || apEnd < 0 ? '' : apSource.slice(apStart, apEnd);
  check('UC-112 AP rejects REVIEW or unverified CANCELLED prior to bank replay',
    apMethod.includes("($intent['INTENT_STATUS'] ?? null) !== 'PENDING'")
      && apMethod.indexOf("($intent['INTENT_STATUS'] ?? null) !== 'PENDING'")
        < apMethod.indexOf("if ($sourceType === 'USOC_ALUMNE')"));
  check('UC-112 AP settled fractions require literal signed DS_ORDER and matching payer',
    ['BINARY p.DS_ORDER = BINARY i.DS_ORDER',
      'BINARY n.DS_ORDER = BINARY i.DS_ORDER',
      'n.SIGNATURE_VALID AS NOTIFICATION_SIGNATURE_VALID',
      'n.IDPAG AS NOTIFICATION_IDPAG',
      "in_array($intent['NOTIFICATION_SIGNATURE_VALID'] ?? null, [1, '1', true], true)",
      '$notificationPayerMatches'].every(token => apMethod.includes(token)));
  check('UC-112 AP native PDO regressions cover unsigned, wrong payer and review states',
    ['same DS_ORDER with REVIEW status is denied',
      'same DS_ORDER with unverified CANCELLED status is denied',
      'older CURS REVIEW with confirmed CHARGE is still denied',
      'older unverified CANCELLED with confirmed CHARGE is denied',
      'old confirmed CURS charge with invalid callback signature is rejected',
      'old confirmed CURS charge with missing callback signature is rejected',
      'old confirmed CURS charge with different callback payer is rejected',
      'old confirmed CURS charge with noncanonical callback payer is rejected'
    ].every(token => apTest.includes(token)));
  check('UC-112 AP bank-ledger read fails closed on silent PDO errors',
    apMethod.includes("if ($stmt === false || $stmt->execute([(string) $enrollmentId]) !== true)")
      && apMethod.includes("$intents = $stmt->fetchAll(\\PDO::FETCH_ASSOC)")
      && apMethod.includes('if (!is_array($intents))')
      && apMethod.includes('} catch (\\PDOException $error) {')
      && apMethod.includes('SifException::unavailable(')
      && apMethod.indexOf('foreach ($intents as $intent)')
        > apMethod.indexOf('if (!is_array($intents))'));
  check('UC-112 AP fake PDO covers all six silent and throwing read failures',
    ['prepare_false', 'execute_false', 'fetch_false',
      'prepare_throw', 'execute_throw', 'fetch_throw',
      "'AP bank scope ' . $phase . ' fails closed as 503'",
      'public ?string $apReadFailurePhase = null',
      '#[\\ReturnTypeWillChange]']
      .every(token => apTest.includes(token)));
  check('CURS integrity replay requires MySQL native duplicate errno 1062',
    stager.includes('private function isDuplicateKeyViolation(\\PDOException $exception): bool')
      && stager.includes("(string) ($details[0] ?? '') === '23000'")
      && stager.includes("(int) ($details[1] ?? 0) === 1062")
      && stager.includes('if (!$this->isDuplicateKeyViolation($exception))')
      && !stager.includes("(string) $exception->getCode() !== '23000'"));
  check('CURS fake PDO explicitly tests FK rejection and legitimate duplicate reread',
    ['missNextIdempotencyLookup', 'insertIntegrityError',
      "$forceInsertError('23000', 1452)", "$forceInsertError('23000', null)",
      "$forceInsertError('23000', 1062)", "'duplicate 1062 without matching idempotency key propagates'"]
      .every(token => replayTest.includes(token))
      && offlineSuite.includes("'sif/tests/run-uc112-course-staging-replay-fakepdo.php'"));
  check('CURS bank intent status/pointer consistency is enforced at staging and linkage',
    stager.includes('private function assertIntentStateCoherent(array $operation): void')
      && stager.includes("($status === 'INTENT_CREATED' && $linked === null)")
      && stager.includes("($status === 'READY_FOR_PAYMENT' && $linked !== null)")
      && (stager.match(/\$this->assertIntentStateCoherent\(\$operation\);/g) || []).length === 2
      && stager.indexOf('$this->assertIntentStateCoherent($operation);')
        < stager.indexOf('$this->operations->linkIntent('));
  check('CURS synthetic PDO regression covers orphan/stale links without writes',
    ['orphan INTENT_CREATED without UUID_INTENT cannot stage a fresh bank order',
      'orphan INTENT_CREATED without UUID_INTENT cannot be linked directly',
      'blank stored intent pointer cannot justify INTENT_CREATED replay',
      'READY_FOR_PAYMENT with stale UUID_INTENT cannot stage a bank order',
      'READY_FOR_PAYMENT with stale UUID_INTENT cannot be silently relinked',
      'inconsistent intent states never alter commercial rows or bank links'
    ].every(token => replayTest.includes(token)));
  check('Both CURS validators reject saturated or float payer and source IDs',
    exactPositiveId(courseValidator) && exactPositiveId(stager));
  const guarded = stager.indexOf('$this->assertFrozenReceiptWithinContract(');
  const firstLookup = stager.indexOf('$this->operations->findByIdempotencyKey(');
  check('Course commercial staging checks frozen balance before any SQL',
    guarded > 0 && firstLookup > guarded);
  check('CURS commercial staging requires a transaction before the first SQL',
    stager.includes("if (!$db->inTransaction())")
      && stager.indexOf("if (!$db->inTransaction())") > guarded
      && stager.indexOf("if (!$db->inTransaction())") < firstLookup);
  const attachStart = stager.indexOf('public function attachIntent(');
  const attachEnd = stager.indexOf('private function ensureParticipant(', attachStart);
  const attachSource = stager.slice(attachStart, attachEnd);
  check('CURS intent linkage requires transaction and locks eligible operation first',
    attachStart > 0
      && attachSource.indexOf("if (!$db->inTransaction())") > 0
      && attachSource.indexOf("if (!$db->inTransaction())") <
          attachSource.indexOf('$this->operations->findByUuid(')
      && attachSource.includes('$this->operations->linkIntent(')
      && attachSource.includes('$this->operations->updateStatus('));
  check('CURS replay and direct intent linkage deny existing payment or invoice',
    stager.includes("($operation['UUID_PAYMENT'] ?? '')")
      && stager.includes("($operation['UUID_FACTURA'] ?? '')")
      && attachSource.includes("($operation['UUID_PAYMENT'] ?? '')")
      && attachSource.includes("($operation['UUID_FACTURA'] ?? '')"));
  check('Frozen CURS amounts reject float and boolean values before string coercion',
    courseValidator.includes('private function moneyToCents(mixed $value)')
      && courseValidator.includes('!is_string($value) && !is_int($value)')
      && courseValidator.includes('$this->moneyToCents($paymentAmount)')
      && courseValidator.includes('$this->moneyToCents($payment[$field])')
      && courseValidator.includes('$this->moneyToCents($payment[\'contract_total\'])'));
  check('Frozen CURS pending balance is checked before discount/legacy early return',
    courseValidator.includes('private function assertFrozenCourseBalance(')
      && courseValidator.indexOf('$this->assertFrozenCourseBalance($inscription, $payment, $receiptCents);')
        < courseValidator.indexOf("$discount = $snapshot['discount'] ?? null")
      && courseValidator.includes('$pendingCents !== $contractCents - $paidCents'));
  check('Enrollment A_PAGAR cannot differ from frozen contract in either CURS writer',
    courseValidator.includes('Redsys course enrollment price differs from frozen contract')
      && stager.includes('Course enrollment price differs from frozen contract'));
  check('Real commercial stage/replay PDO simulator is part of the selective offline gate',
    offlineSuite.includes("'sif/tests/run-uc112-course-staging-replay-fakepdo.php'"));
  check('Legacy enrollment comma prices normalize without float coercion',
    courseValidator.includes("str_replace(',', '.', trim((string) $legacyPrice))")
      && stager.includes("str_replace(',', '.', trim((string) $legacyPrice))")
      && courseValidator.includes('!is_string($legacyPrice) && !is_int($legacyPrice)')
      && stager.includes('!is_string($legacyPrice) && !is_int($legacyPrice)'));
  check('Commercial replay requires supported statuses and fixed classification',
    stager.includes("'READY_FOR_PAYMENT', 'INTENT_CREATED'")
      && stager.includes("($operation['OPERATION_TYPE'] ?? '') !== 'COURSE_PAYMENT'")
      && stager.includes("($operation['CLASSIFICATION'] ?? '') !== 'BILLABLE'")
      && stager.includes("'INSTALLMENT_PAYMENT_DUE' : 'COURSE_PAYMENT_DUE'"));
  check('Commercial participant source provenance remains frozen on replay',
    stager.includes("$existing['SNAPSHOT_JSON']")
      && stager.includes("'source' => 'legacy_inscription'")
      && stager.includes("'source_id' => $inscriptionId"));
  check('Commercial line state and type cannot be recycled on replay',
    stager.includes("($existing['STATUS'] ?? '') !== 'READY_FOR_PAYMENT'")
      && stager.includes("($existing['LINE_TYPE'] ?? '') !== 'PRODUCT'")
      && stager.includes("($existing['PARENT_UUID_LINE'] ?? null) !== null"));
  check('Commercial tax and every frozen line value are compared on replay',
    stager.includes("$operation['TAX_SNAPSHOT_JSON']")
      && ['UNIT_PRICE', 'GROSS_AMOUNT', 'DISCOUNT_AMOUNT', 'NET_AMOUNT', 'TAX_RATE',
        'TAX_AMOUNT', 'EXEMPTION_OR_NON_SUBJECT_REASON', 'SNAPSHOT_JSON'].every(
          k => stager.includes("$existing['" + k + "']")));
  check('Course commercial staging rejects zero/overpaid amounts using exact cents',
    stager.includes('$requestedCents <= 0 || $contractCents <= 0')
      && stager.includes('$paidBeforeCents > $contractCents')
      && stager.includes('$requestedCents > $contractCents - $paidBeforeCents'));
  check('Course stager rejects negative prior paid before SQL',
    stager.includes('$paidBeforeCents < 0')
      && stager.includes('Course paid-before amount cannot be negative'));
  check('Stager PHP regression is part of offline suite',
    offlineSuite.includes("'sif/tests/run-uc112-course-staging-balance-no-db.php'"));
  const stagerOwnerGuard = stager.indexOf("foreach (['IDPAG', 'idpag'] as $field)");
  check('Stager checks both IDPAG aliases before SQL',
    stagerOwnerGuard > 0 && stagerOwnerGuard < firstLookup
      && stager.includes('if ($idpag <= 0)')
      && stager.includes("array_key_exists($field, $inscription)")
      && stager.includes('if ($inscriptionIdpag !== $idpag)'));
  check('Validator checks all supplied frozen inscription IDPAG aliases',
    courseValidator.includes("foreach (['IDPAG', 'idpag'] as $field)")
      && courseValidator.includes('if ($frozenIdpag !== $snapshotIdpag)'));
  const paymentOwnerGuard = courseValidator.indexOf("foreach (['idpag', 'IDPAG'] as $field)");
  const monetaryGuard = courseValidator.indexOf('$paymentAmount =');
  check('Both frozen payment IDPAG aliases are checked before monetary effects',
    paymentOwnerGuard > 0 && paymentOwnerGuard < monetaryGuard
      && courseValidator.includes('array_key_exists($field, $payment)')
      && courseValidator.includes('if ($paymentIdpag !== $snapshotIdpag)'));
  check('Frozen course source ID aliases cannot contradict the primary ID',
    stager.includes("array_key_exists('id', $inscription)")
      && stager.includes('if ($alternateId !== $inscriptionId)')
      && courseValidator.includes("foreach (['ID', 'id'] as $field)")
      && courseValidator.includes('if ($aliasId !== $inscriptionId)'));
  check('Frozen course receipt amount aliases cannot contradict the selected amount',
    courseValidator.includes("foreach (['amount', 'IMPORT', 'import'] as $field)")
      && courseValidator.includes('if ($aliasCents !== $receiptCents)'));
  check('Both CURS services and native test entrypoints are linted by the offline suite',
    ['CourseIntentSnapshotValidator.php', 'CoursePaymentCommercialStager.php',
      'run-uc112-course-frozen-nondiscount-no-db.php',
      'run-uc112-course-staging-balance-no-db.php'].every(name =>
      offlineSuite.includes("'sif/" + (name.startsWith('run-') ? 'tests/' : 'src/Service/') + name + "'")));
  check('Undiscounted frozen contract is enforced before early return',
    /if \(\$discount === null\) \{[\s\S]*?array_key_exists\('contract_total', \$payment\)/.test(courseValidator)
      && courseValidator.includes('$receiptCents > $contractCents'));
  check('Undiscounted prior payments cannot exceed the frozen contract',
    courseValidator.includes("array_key_exists('paid_before', $payment)")
      && courseValidator.includes('$paidBeforeCents + $receiptCents > $contractCents'));
  check('Native PHP regression is wired into the offline suite',
    offlineSuite.includes("'sif/tests/run-uc112-course-frozen-nondiscount-no-db.php'"));
  check('Generic expiry distinguishes historical SQL NULL and exact UTC',
    generic.includes('if ($raw === null)') && generic.includes('$this->futureUtcExpiry($raw)'));
  for (const [name, src] of [['GRUP', group], ['PACK', pack]]) {
    check(`${name} pending retry uses IDPAG-scoped locking`, scopeLocked(src));
    check(`${name} retry checks all five durable bank sources`, sourcesProtected(src));
  }
  check('Retirement requires explicit final bank closure without charge',
    retirement.includes('bank_verified_unpaid') && retirement.includes('bank_final_closed'));
  check('Retirement has immutable ledger and CANCELLED transition',
    retirement.includes('redsys_verified_intent_retirement')
      && retirement.includes("STATUS = 'CANCELLED'"));
  check('PAY package declares core UC-112 services, private CLIs and migration',
    manifestComplete(manifest, packageRequired));
  check('PAY package has no duplicate SIF paths',
    manifest.sifFiles.length === new Set(manifest.sifFiles).size);

  const absentCapacity = stagers.filter(name =>
    content[name].includes("'capacity_snapshot_json' => null"));
  console.log(`[LIMIT / NOT VERIFIED] ${absentCapacity.length}/${stagers.length} stagers persist a null capacity snapshot: ${absentCapacity.join(', ')}`);
  console.log('UC-115 seat reservation and homogeneous snapshot version/recipient approval are not certified by these checks.');
  console.log(`UC-112 static source contract: ${passed} PASS / ${failed} FAIL; PHP/MySQL/Redsys/E2E NOT EXECUTED`);
  if (failed) process.exitCode = 1;
}

try {
  if (process.argv.includes('--self-test')) selfTest(); else probe();
} catch (error) {
  console.error('[NOT EXECUTED] UC-112 source probe: ' + error.message);
  process.exitCode = 2;
}
