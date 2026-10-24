<?php

declare(strict_types=1);

/**
 * Offline source-composition guard. Does not include code under test and never
 * opens a DB, sends a request, issues a payment, or authorizes a release.
 */
$root = dirname(__DIR__, 2);
$failures = 0;
$checks = 0;

$read = static function (string $relative) use ($root): string {
    $path = $root . '/' . $relative;
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('Missing/unsafe source: ' . $relative);
    }
    $bytes = file_get_contents($path);
    if (!is_string($bytes) || $bytes === '') {
        throw new RuntimeException('Unreadable source: ' . $relative);
    }
    return $bytes;
};
$check = static function (string $name, bool $ok) use (&$checks, &$failures): void {
    $checks++;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . "\n";
    if (!$ok) {
        $failures++;
    }
};
$early = static function (string $source, int $status): bool {
    $head = substr($source, 0, 1600);
    $atStatus = strpos($head, 'http_response_code(' . $status . ');');
    $atReturn = $atStatus !== false ? strpos($head, 'return;', $atStatus) : false;
    $atInclude = preg_match('/\b(?:require|require_once|include|include_once)\b/',
        $head, $foundInclude, PREG_OFFSET_CAPTURE) === 1
        ? $foundInclude[0][1] : false;
    return $atStatus !== false && $atReturn !== false
        && ($atInclude === false || $atReturn < $atInclude);
};

try {
    $page = $read('intranet/alumnes-pagaments.php');
    $write = $read('intranet/ajax/alumnes/efectuarPagament.php');
    $modal = $read('intranet/ajax/alumnes/uc002ModalConsulta.php');
    $notes = $read('intranet/ajax/alumnes/uc002ObservacionsPagament.php');
    $oldSave = $read('intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php');
    $oldSend = $read('intranet/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php');
    $guard = $read('intranet/Uc023FirstFractionIssueGuard.php');
    $signed = $read('intranet/SifInternalInstallmentClient.php');
    $dedicated = $read('sif/public/api/payments/installment.php');
    $settlement = $read('sif/src/Service/ManualFirstFractionApprovedSettlement.php');
    $handoff = $read('sif/src/Service/ManualFirstFractionAtomicHandoff.php');
    $issuer = $read('sif/src/Service/ManualFirstFractionCanonicalIssuer.php');
    $evidence = $read('sif/src/Service/ManualFirstFractionIndependentReceiptIntake.php');
    $reader = $read('sif/src/Service/ManualFirstFractionLockedEvidenceReader.php');
    $schema = $read('sif/database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql');
    $projectionRuntime = $read('sif/src/Service/Uc002WebPaymentProjectionRuntime.php');
    $orderedPlan = $read('sif/src/Service/OrderedEnrollmentPaymentPlan.php');
    $recoveryCli = $read('sif/scripts/recover-uc002-web-payment.php');
    $recoveryTest = $read('sif/tests/run-uc002-web-projection-cli-offline.php');
    $fundAllocator = $read('sif/src/Service/PaymentEnrollmentFundAllocationService.php');
    $manifest = json_decode($read('sif/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);

    $check('UC002 workspace page stays hard 503', $early($page, 503));
    $check('UC002 economic POST stays hard 503', $early($write, 503)
        && str_contains(substr($write, 0, 650), 'UC002_PRE_DISPATCH_503'));
    $check('UC002 reader and notes stay hard 503', $early($modal, 503) && $early($notes, 503));
    $check('Both obsolete GET mutators stay 410', str_contains($oldSave, 'http_response_code(410);')
        && str_contains($oldSend, 'http_response_code(410);')
        && str_contains($oldSave, "'mutation_performed' => false")
        && str_contains($oldSend, "'mutation_performed' => false"));
    $check('Existing F1 installment routes only to signed client',
        str_contains($write, 'new SifInternalInstallmentClient()')
        && str_contains($write, 'registerWorkspace(')
        && str_contains($signed, 'installment')
        && str_contains($dedicated, 'new InternalInstallmentPaymentGateway('));
    $check('Ordinary existing-invoice collection remains separate',
        str_contains($write, '$client->registerPayment('));
    $check('Generic first uncovered F1 path is explicitly guarded',
        str_contains($write, 'Uc023FirstFractionIssueGuard::assertGenericIssueAllowed(')
        && str_contains($guard, 'INSTALLMENT_PAYMENT'));
    $check('New invoice cannot mask an unmarked partial first F1',
        str_contains($guard, "no_sif_invoice_confirmed")
        && str_contains($guard, '$receiptCents !== $invoiceCents')
        && str_contains($guard, 'private static function cents(')
        && str_contains($write, 'Uc023FirstFractionIssueGuard::assertGenericIssueAllowed('));
    $check('Private first-F1 settlement invokes the canonical handoff',
        str_contains($settlement, 'new ManualFirstFractionAtomicHandoff()')
        && str_contains($settlement, 'new ManualFirstFractionCanonicalIssuer()'));
    $check('Handoff uses the same transaction for issuer callback',
        str_contains($handoff, '$canonicalIssuer($db,')
        && str_contains($issuer, '$db->inTransaction()')
        && !str_contains($issuer, '->beginTransaction(')
        && !str_contains($issuer, '->commit('));
    $check('First F1 and CHARGE are created in one issuer method',
        str_contains($issuer, '->createInvoiceGraph($db,')
        && str_contains($issuer, '->createPayment($db,')
        && str_contains($issuer, '->ensurePending('));
    $check('Independent evidence checked under row lock',
        str_contains($reader, 'FOR UPDATE')
        && str_contains($issuer, '->loadLocked($db, $inscription,')
        && str_contains($evidence, 'sodium_crypto_sign_verify_detached'));
    $check('Reader and migration reference the same immutable receipt table',
        str_contains($reader, 'manual_first_fraction_attested_receipt')
        && str_contains($schema, 'CREATE TABLE IF NOT EXISTS manual_first_fraction_attested_receipt'));
    $required = [
        'src/Service/ManualFirstFractionApprovedSettlement.php',
        'src/Service/ManualFirstFractionCanonicalIssuer.php',
        'src/Service/ManualFirstFractionIndependentReceiptIntake.php',
        'scripts/import-uc023-independent-receipt.php',
        'database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql',
    ];
    $sifFiles = $manifest['sifFiles'] ?? [];
    $check('PAY manifest preserves five critical UC023 runtime paths',
        is_array($sifFiles) && count(array_diff($required, $sifFiles)) === 0
        && count($sifFiles) === count(array_unique($sifFiles)));
    $check('Postcommit projection binds UUID_PAYMENT, invoice, idempotency and amount before WEB connection',
        str_contains($projectionRuntime, 'assertCommittedReceiptIdentity(')
        && str_contains($projectionRuntime, 'WHERE pt.UUID_PAYMENT = ?')
        && str_contains($projectionRuntime, "IDEMPOTENCY_KEY")
        && str_contains($projectionRuntime, '!== $key')
        && str_contains($projectionRuntime, "'CONFIRMED'")
        && str_contains($projectionRuntime, "'CHARGE'")
        && str_contains($projectionRuntime, 'StrictMoneyCents::parse(')
        && strpos($projectionRuntime, 'self::assertCommittedReceiptIdentity(') !== false
        && strpos($projectionRuntime, 'self::assertCommittedReceiptIdentity(')
            < strpos($projectionRuntime, '$writerConfig = self::writerConfig('));
    $check('Ordinary projection requires original INVOICE_PAYMENT allocation type',
        str_contains($projectionRuntime, 'pa.TIPUS_ASSIGNACIO')
        && str_contains($projectionRuntime, "'TIPUS_ASSIGNACIO'")
        && str_contains($projectionRuntime, "'INVOICE_PAYMENT'")
        && strpos($projectionRuntime, '($row[\'TIPUS_ASSIGNACIO\'] ?? null) !== \'INVOICE_PAYMENT\'')
            < strpos($projectionRuntime, '$writerConfig = self::writerConfig('));
    $check('Replay derives original locked fund lot and never backfills missing funds',
        str_contains($orderedPlan, 'findByIdempotencyKey(')
        && str_contains($orderedPlan, 'findByExternalReceipt(')
        && str_contains($orderedPlan, 'findExternalAllocationsForPayment(')
        && str_contains($orderedPlan, 'Existing receipt has no original enrollment attribution')
        && str_contains($fundAllocator, 'assertExistingPlanMatches(')
        && str_contains($fundAllocator, 'Confirmed payment replay has no original enrollment fund attribution'));
    $check('Lost-ACK recovery CLI excludes other invoice allocation types and shared receipts',
        str_contains($recoveryCli, "pa.TIPUS_ASSIGNACIO = 'INVOICE_PAYMENT'")
        && str_contains($recoveryCli, 'PAYMENT_ALLOCATION_COUNT')
        && str_contains($recoveryCli, 'NONORDINARY_INVOICE_COUNT')
        && str_contains($recoveryCli, 'StrictMoneyCents::parse(')
        && str_contains($recoveryCli, 'UC002_RECOVERY_ORDINARY_SCOPE_NOT_VERIFIED')
        && strpos($recoveryCli, 'UC002_RECOVERY_ORDINARY_SCOPE_NOT_VERIFIED')
            < strpos($recoveryCli, 'Uc002WebPaymentProjectionRuntime::writerConfig('));
    $check('Lost-ACK discovery filters duplicate/underallocated confirmed receipts',
        str_contains($recoveryCli, 'pa.IMPORT_ASSIGNAT = pt.IMPORT')
        && str_contains($recoveryCli, 'COUNT(*) FROM payment_allocation payment_count')
        && str_contains($recoveryCli, 'payment_count.UUID_PAYMENT = pt.UUID_PAYMENT')
        && strpos($recoveryCli, 'COUNT(*) FROM payment_allocation payment_count')
            < strpos($recoveryCli, 'ORDER BY pa.UUID_FACTURA LIMIT 101'));
    $check('Recovery CLI fake covers partial/duplicate invoice discovery',
        str_contains($recoveryTest, 'duplicated_discovery')
        && str_contains($recoveryTest, 'partial_discovery')
        && str_contains($recoveryTest, 'payment_count.UUID_PAYMENT = pt.UUID_PAYMENT')
        && str_contains($recoveryTest, 'pa.IMPORT_ASSIGNAT = pt.IMPORT'));
    $check('Lost-ACK CLI regression checks refusal before any WEB writer is opened',
        str_contains($recoveryTest, 'UC002_RECOVERY_WRITER_MARKER')
        && str_contains($recoveryTest, "scenario === 'installment'")
        && str_contains($recoveryTest, "scenario === 'shared'")
        && str_contains($recoveryTest, "scenario === 'mixed_invoice'")
        && str_contains($recoveryTest, 'opened === false'));
    $check('First-F1 private service is NOT exposed by the current UC002 POST',
        !str_contains($write, 'ManualFirstFractionApprovedSettlement'));
} catch (Throwable $error) {
    $failures++;
    fwrite(STDERR, '[FAIL] SOURCE_COMPOSITION_UNREADABLE: ' . $error->getMessage() . "\n");
}

echo "UC002/UC023 source composition: {$checks} checks, {$failures} failures; runtime_acceptance=NO_GO\n";
exit($failures === 0 ? 0 : 1);
