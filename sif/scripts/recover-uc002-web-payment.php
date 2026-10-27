<?php
declare(strict_types=1);

// Private CLI: inspect by default. Never registers/retries a payment.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$invoice = $argv[1] ?? '';
$list = $invoice === '--list';
$after = '';
if ($list && isset($argv[2]) && str_starts_with($argv[2], '--after=')) $after = substr($argv[2], 8);
$apply = ($argv[2] ?? '') === '--apply';
$uuidPattern = '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di';
if (count($argv) > 3 || ($list
        ? (isset($argv[2]) && ($after === '' || preg_match($uuidPattern, $after) !== 1))
        : ((isset($argv[2]) && !$apply) || preg_match($uuidPattern, $invoice) !== 1))) {
    fwrite(STDERR, "Usage: php sif/scripts/recover-uc002-web-payment.php UUID_FACTURA [--apply] | --list [--after=UUID_FACTURA]\n");
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\OrdinaryEnrollmentPaymentProjection;
use Prisma\Sif\Service\Uc002WebPaymentProjectionRuntime;
use Prisma\Sif\Service\Uc002OrdinaryManualReceiptPostcommitRuntime;
use Prisma\Sif\Domain\ExactSqlDecimal;
use Prisma\Sif\Domain\StrictMoneyCents;

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $sif = ConnectionFactory::make($config);
    if ($list) {
        // Durable discovery is the committed source ledger, including a crash
        // before the HTTP acknowledgement/postcommit consumer. No timestamp
        // cutoff, lossy checkpoint or PENDING queue row is needed for recovery.
        $stmt = $sif->prepare("SELECT DISTINCT pa.UUID_FACTURA
            FROM payment_allocation pa JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
            WHERE pa.UUID_FACTURA > ? AND pt.ESTAT = 'CONFIRMED' AND pt.TIPUS_MOVIMENT = 'CHARGE'
              AND pt.SOURCE_CHANNEL = 'INTRANET' AND pt.METODE IN ('MANUAL','TRANSFERENCIA')
              AND pa.TIPUS_ASSIGNACIO = 'INVOICE_PAYMENT'
              -- The candidate list must not advertise a receipt whose only
              -- persisted invoice claim is partial or duplicated. The later
              -- invoice-scoped inspection still does the final validation.
              AND pa.IMPORT_ASSIGNAT = pt.IMPORT
              AND (SELECT COUNT(*) FROM payment_allocation payment_count
                   WHERE payment_count.UUID_PAYMENT = pt.UUID_PAYMENT) = 1
              AND NOT EXISTS (
                SELECT 1 FROM payment_allocation foreign_pa
                WHERE foreign_pa.UUID_PAYMENT = pt.UUID_PAYMENT
                  AND foreign_pa.UUID_FACTURA <> pa.UUID_FACTURA
              )
              AND NOT EXISTS (
                SELECT 1 FROM payment_allocation other_pa
                JOIN payment_transaction other_pt ON other_pt.UUID_PAYMENT = other_pa.UUID_PAYMENT
                WHERE other_pa.UUID_FACTURA = pa.UUID_FACTURA AND other_pt.ESTAT = 'CONFIRMED'
                  AND NOT (other_pa.TIPUS_ASSIGNACIO <=> 'INVOICE_PAYMENT')
              )
            ORDER BY pa.UUID_FACTURA LIMIT 101");
        $stmt->execute([$after]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $hasMore = count($rows) > 100;
        $rows = array_slice($rows, 0, 100);
        echo json_encode(['ok' => true, 'status' => 'INSPECT_ONLY', 'invoices' => $rows,
            'has_more' => $hasMore, 'next_after' => $hasMore ? $rows[99]['UUID_FACTURA'] : null,
            'projection_verified' => false]), PHP_EOL;
        exit(0);
    }
    // Do not confuse ordinary single-invoice recovery with UC-023 installments
    // or shared receipts. The ledger is inspected before any writer is opened.
    // Do not filter an invalid allocation out and project the remaining rows.
    $stmt = $sif->prepare("SELECT pt.UUID_PAYMENT, pt.IDEMPOTENCY_KEY, pt.IDPAG,
            pt.METODE, pt.REFERENCIA_BANCARIA, pt.BANK_NAME,
            pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO,
            pt.IMPORT AS PAYMENT_TOTAL, pt.DATA_MOVIMENT,
            (SELECT COUNT(*) FROM payment_allocation payment_pa
             WHERE payment_pa.UUID_PAYMENT = pt.UUID_PAYMENT) AS PAYMENT_ALLOCATION_COUNT,
            (SELECT COUNT(*) FROM payment_allocation other_pa
             JOIN payment_transaction other_pt ON other_pt.UUID_PAYMENT = other_pa.UUID_PAYMENT
             WHERE other_pa.UUID_FACTURA = pa.UUID_FACTURA AND other_pt.ESTAT = 'CONFIRMED'
               AND NOT (other_pa.TIPUS_ASSIGNACIO <=> 'INVOICE_PAYMENT')) AS NONORDINARY_INVOICE_COUNT
        FROM payment_allocation pa JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
        WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED' AND pt.TIPUS_MOVIMENT = 'CHARGE'
          AND pt.SOURCE_CHANNEL = 'INTRANET' AND pt.METODE IN ('MANUAL','TRANSFERENCIA') ORDER BY pt.UUID_PAYMENT LIMIT 101");
    $stmt->execute([$invoice]);
    $receipts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!is_array($receipts) || $receipts === []) {
        throw new RuntimeException('UC002_CONFIRMED_RECEIPT_NOT_FOUND');
    }
    // Never materialize unbounded receipt history; over 100 entries must be
    // reconciled in a dedicated reviewed batch, not silently truncated.
    if (count($receipts) > 100) {
        throw new RuntimeException('UC002_RECOVERY_RECEIPT_BATCH_UNBOUNDED');
    }
    foreach ($receipts as $receipt) {
        if (!is_array($receipt)
            || ($receipt['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT'
            || !in_array($receipt['PAYMENT_ALLOCATION_COUNT'] ?? null, ['1', 1], true)
            || !in_array($receipt['NONORDINARY_INVOICE_COUNT'] ?? null, ['0', 0], true)
            || !is_string($receipt['UUID_PAYMENT'] ?? null)
            || preg_match($uuidPattern, $receipt['UUID_PAYMENT']) !== 1
            || StrictMoneyCents::parse(ExactSqlDecimal::normalize($receipt['IMPORT_ASSIGNAT'] ?? null))
                !== StrictMoneyCents::parse(ExactSqlDecimal::normalize($receipt['PAYMENT_TOTAL'] ?? null))
        ) {
            // A mixed, partial, foreign or untyped row needs review by its
            // owning circuit. Never upgrade it to ordinary invoice recovery.
            throw new RuntimeException('UC002_RECOVERY_ORDINARY_SCOPE_NOT_VERIFIED');
        }
    }
    if (!$apply) {
        echo json_encode(['ok' => true, 'status' => 'INSPECT_ONLY', 'uuid_factura' => $invoice,
            'confirmed_receipts' => $receipts, 'projection_verified' => false, 'retry_payment' => false]), PHP_EOL;
        exit(0);
    }
    if (getenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED') !== '1') throw new RuntimeException('UC002_PROJECTION_DISABLED');
    $writer = Uc002WebPaymentProjectionRuntime::writerConfig($config);
    $web = ConnectionFactory::makeLegacy($writer);
    $result = (new OrdinaryEnrollmentPaymentProjection())->sync($sif, $web, $invoice);
    if (($result['ok'] ?? null) !== true || ($result['uuid_factura'] ?? null) !== $invoice
        || !is_array($result['enrollments'] ?? null)) {
        throw new RuntimeException('UC002_WEB_RECOVERY_ACK_NOT_VERIFIED');
    }
    // WEB has COMMITTED. The following optional UC-047/UC-058 consumers
    // re-read the ORIGINAL SIF CHARGE/recipient by UUID_PAYMENT. Never submit
    // another payment or build an alternative HTTP notice endpoint.
    $postcommit = [];
    $projectionAck = [
        'status' => 'PROJECTED',
        'uuid_factura' => $invoice,
        'enrollments' => $result['enrollments'],
        'retry_payment' => false,
    ];
    if (count($receipts) > 100) {
        $postcommit[] = [
            'status' => 'PENDING',
            'code' => 'UC002_POSTCOMMIT_RECEIPT_BATCH_UNBOUNDED',
            'notification_queued' => false,
            'retry_payment' => false,
        ];
    } else {
        foreach ($receipts as $original) {
            // Fields are read from the SIF persistent ledger, never browser
            // input. "idempotency_reused=true" denotes recovering the same
            // previously committed CHARGE; no new registration can occur here.
            $originalCommand = [
                'source_channel' => 'INTRANET',
                'method' => $original['METODE'] ?? null,
                'movement_type' => 'CHARGE',
                'idempotency_key' => $original['IDEMPOTENCY_KEY'] ?? null,
                'reference' => $original['REFERENCIA_BANCARIA'] ?? null,
                'bank' => $original['BANK_NAME'] ?? null,
                'amount' => $original['PAYMENT_TOTAL'] ?? null,
                'allocations' => [[
                    'allocation_type' => 'INVOICE_PAYMENT',
                    'uuid_factura' => $invoice,
                    'amount' => $original['IMPORT_ASSIGNAT'] ?? null,
                ]],
            ];
            $typedReceipt = [
                'ok' => true,
                'uuid_payment' => $original['UUID_PAYMENT'],
                'uuid_factura' => $invoice,
                'idempotency_reused' => true,
                'retry_payment' => false,
            ];
            try {
                $notice = (new Uc002OrdinaryManualReceiptPostcommitRuntime())
                    ->afterCommit($sif, $config, $originalCommand, $typedReceipt, $projectionAck);
            } catch (\Throwable) {
                // A failed postcommit consumer NEVER negates the WEB commit,
                // and MUST NOT invite repetition of the original CHARGE.
                $notice = [
                    'status' => 'PENDING',
                    'web_summary_status' => 'PENDING_OR_REVIEW',
                    'notification_queued' => false,
                    'code' => 'UC002_RECOVERED_NOTICE_REQUIRES_REVIEW',
                    'retry_payment' => false,
                ];
            }
            $postcommit[] = [
                'uuid_payment' => $original['UUID_PAYMENT'],
                'web_summary_status' => $notice['web_summary_status'] ?? 'PENDING_OR_REVIEW',
                'notification_status' => $notice['status'] ?? 'PENDING',
                'outbox_status' => $notice['outbox_status'] ?? null,
                'notification_queued' => $notice['notification_queued'] ?? false,
                'smtp_attempted' => false,
                'retry_payment' => false,
            ];
        }
    }
    echo json_encode($result + [
        'status' => 'PROJECTED',
        'postcommit_receipts' => $postcommit,
        'smtp_attempted' => false,
        'retry_payment' => false,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable) {
    echo json_encode(['ok' => false, 'status' => 'PENDING_OR_REVIEW', 'uuid_factura' => $invoice,
        'code' => 'UC002_WEB_PROJECTION_NOT_VERIFIED', 'retry_payment' => false]), PHP_EOL;
    exit(1);
}
