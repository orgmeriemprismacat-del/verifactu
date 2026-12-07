<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtolower(trim((string) ($config['env'] ?? 'local')));
if ($env === 'production'
    && getenv('SIF_UC002_EVIDENCE_ALLOW_PRODUCTION') !== '1'
) {
    fwrite(STDERR, "Refusing UC-002 evidence query with SIF_ENV=production.\n");
    exit(1);
}

$selector = parseSelector(array_slice($argv, 1));
if ($selector === null) {
    usage();
}

try {
    $db = ConnectionFactory::make($config);
    $output = (new \Prisma\Sif\Service\PaymentEvidenceExportAudit())->run(
        $db, $config, static function (\PDO $db) use ($selector, $env): array {
        $payment = loadPayment($db, $selector);
        if ($payment === null) {
            throw SifException::validation('UC-002 payment not found');
        }

        $uuidPayment = (string) $payment['UUID_PAYMENT'];

        $allocStmt = $db->prepare(
            'SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO,
                    f.NUM_VISIBLE, f.TOTAL, f.ESTAT_COBRAMENT, f.ESTAT_FACTURA,
                    f.ESTAT_AEAT,
                    (SELECT COUNT(*)
                     FROM factura_registres fr
                     WHERE fr.UUID_FACTURA = f.UUID_FACTURA) AS FISCAL_REGISTER_COUNT
             FROM payment_allocation pa
             INNER JOIN factura f ON f.UUID_FACTURA = pa.UUID_FACTURA
             WHERE pa.UUID_PAYMENT = ?
             ORDER BY pa.ID'
        );
        $allocStmt->execute([$uuidPayment]);
        $allocations = $allocStmt->fetchAll(\PDO::FETCH_ASSOC);

        $invoiceLines = [];
        foreach ($allocations as $allocation) {
            $uuidFactura = (string) $allocation['UUID_FACTURA'];
            if (isset($invoiceLines[$uuidFactura])) {
                continue;
            }

            $lineStmt = $db->prepare(
                'SELECT ID, ORDRE, SOURCE_TYPE, SOURCE_ID, TOTAL
                 FROM factura_linia
                 WHERE UUID_FACTURA = ?
                 ORDER BY ORDRE, ID'
            );
            $lineStmt->execute([$uuidFactura]);
            $invoiceLines[$uuidFactura] = $lineStmt->fetchAll(\PDO::FETCH_ASSOC);
        }

        $fundStmt = $db->prepare(
            "SELECT efm.UUID_MOVEMENT, efm.IDEMPOTENCY_KEY, efm.MOVEMENT_TYPE,
                    efm.ORDRE, efm.UUID_PAYMENT, efm.UUID_FACTURA,
                    efm.ID_FACTURA_LINIA, efm.ID_INSC_DESTI, efm.IMPORT,
                    efm.CURRENCY, efm.CORRELATION_ID,
                    fl.UUID_FACTURA AS LINE_UUID_FACTURA,
                    fl.SOURCE_TYPE AS LINE_SOURCE_TYPE,
                    fl.SOURCE_ID AS LINE_SOURCE_ID,
                    fl.TOTAL AS LINE_TOTAL
             FROM enrollment_fund_movement efm
             LEFT JOIN factura_linia fl ON fl.ID = efm.ID_FACTURA_LINIA
             WHERE efm.UUID_PAYMENT = ?
               AND efm.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
             ORDER BY efm.ID"
        );
        $fundStmt->execute([$uuidPayment]);
        $fundMovements = $fundStmt->fetchAll(\PDO::FETCH_ASSOC);

        $claimStmt = $db->prepare(
            'SELECT RECEIPT_KEY, RECEIPT_TYPE, RECEIPT_VALUE, UUID_PAYMENT, CREATED_AT
             FROM payment_external_receipt_claim
             WHERE UUID_PAYMENT = ?
             ORDER BY RECEIPT_TYPE, RECEIPT_VALUE'
        );
        $claimStmt->execute([$uuidPayment]);
        $receiptClaims = $claimStmt->fetchAll(\PDO::FETCH_ASSOC);

        // Capture every completed request linked to this payment, not only the
        // latest correlation. REQUESTED events have a null UUID_PAYMENT, so use
        // each terminal REQUEST_ID to reconstruct its complete audit pair.
        $terminalStmt = $db->prepare(
            "SELECT REQUEST_ID, CORRELATION_ID
             FROM payment_action_event
             WHERE UUID_PAYMENT = ?
               AND IS_TERMINAL = 1
           AND ACTION NOT IN ('EXPORT', 'SEARCH', 'VIEW', 'VIEW_ALLOCATIONS', 'REDSYS_WORKER_RESULT', 'SYNC_LEGACY')
               AND RESULT IN ('SUCCEEDED', 'REUSED', 'NO_CHANGE')
             ORDER BY ID"
        );
        $terminalStmt->execute([$uuidPayment]);
        $completedRequests = $terminalStmt->fetchAll(\PDO::FETCH_ASSOC);

        $paymentRequestIds = [];
        $correlationIds = [];
        $correlationId = '';
        foreach ($completedRequests as $completed) {
            $requestId = trim((string) ($completed['REQUEST_ID'] ?? ''));
            $correlation = trim((string) ($completed['CORRELATION_ID'] ?? ''));
            if ($requestId !== '') {
                $paymentRequestIds[$requestId] = true;
            }
            if ($correlation !== '') {
                $correlationIds[$correlation] = true;
                $correlationId = $correlation;
            }
        }

        $paymentEvents = [];
        if ($paymentRequestIds !== []) {
            $ids = array_keys($paymentRequestIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $eventStmt = $db->prepare(
                'SELECT UUID_EVENT, UUID_PAYMENT, PAYMENT_IDEMPOTENCY_KEY,
                        REQUEST_ID, CORRELATION_ID, ACTION, RESULT, IS_TERMINAL,
                        SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE,
                        ACTOR_ID, ACTOR_ROLE, REASON_CODE, ERROR_CODE, OCCURRED_AT
                 FROM payment_action_event
                 WHERE REQUEST_ID IN (' . $placeholders . ')
                 ORDER BY ID'
            );
            $eventStmt->execute($ids);
            $paymentEvents = $eventStmt->fetchAll(\PDO::FETCH_ASSOC);
        }

        // Verify the original attempted action was recorded for every success
        // and every idempotent replay, not just for one arbitrary correlation.
        $requestedAuditIds = [];
        foreach ($paymentEvents as $event) {
            if (strtoupper(trim((string) ($event['RESULT'] ?? ''))) === 'REQUESTED') {
                $requestId = trim((string) ($event['REQUEST_ID'] ?? ''));
                $requestedAuditIds[$requestId] = true;
            }
        }
        $allCompletedRequestsHaveStart = array_diff_key(
            $paymentRequestIds,
            $requestedAuditIds
        ) === [];

        $requestIds = [];
        foreach ($paymentEvents as $event) {
            $requestId = trim((string) ($event['REQUEST_ID'] ?? ''));
            if ($requestId !== '') {
                $requestIds[$requestId] = true;
            }
        }

        $internalRequests = [];
        if ($requestIds !== []) {
            $ids = array_keys($requestIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $requestStmt = $db->prepare(
                'SELECT REQUEST_ID, KEY_ID, ACTOR_ID, ACTOR_ROLES,
                        HTTP_METHOD, REQUEST_PATH, BODY_HASH, REQUESTED_AT
                 FROM internal_api_request
                 WHERE REQUEST_ID IN (' . $placeholders . ')
                 ORDER BY REQUESTED_AT, REQUEST_ID'
            );
            $requestStmt->execute($ids);
            $internalRequests = $requestStmt->fetchAll(\PDO::FETCH_ASSOC);
        }

        $paymentCents = cents($payment['IMPORT'] ?? null);
        $allocationCents = 0;
        $allocationTypes = [];
        $allAllocatedInvoicesFullyEnrollmentBacked = $allocations !== [];

        foreach ($allocations as $allocation) {
            $allocationCents += cents($allocation['IMPORT_ASSIGNAT'] ?? null);
            $type = strtoupper(trim((string) ($allocation['TIPUS_ASSIGNACIO'] ?? '')));
            if ($type !== '') {
                $allocationTypes[$type] = true;
            }

            $uuidFactura = (string) $allocation['UUID_FACTURA'];
            $lines = $invoiceLines[$uuidFactura] ?? [];
            $invoiceTotalCents = cents($allocation['TOTAL'] ?? null);
            $assignedCents = cents($allocation['IMPORT_ASSIGNAT'] ?? null);

            if ($lines === [] || $assignedCents !== $invoiceTotalCents) {
                $allAllocatedInvoicesFullyEnrollmentBacked = false;
                continue;
            }

            $lineTotal = 0;
            $seenEnrollmentIds = [];
            foreach ($lines as $line) {
                $sourceType = strtoupper(trim((string) ($line['SOURCE_TYPE'] ?? '')));
                $sourceId = (int) ($line['SOURCE_ID'] ?? 0);
                if ($sourceType !== 'INSCRIPCIO'
                    || $sourceId <= 0
                    || isset($seenEnrollmentIds[$sourceId])
                ) {
                    $allAllocatedInvoicesFullyEnrollmentBacked = false;
                    break;
                }
                $seenEnrollmentIds[$sourceId] = true;
                $lineTotal += cents($line['TOTAL'] ?? null);
            }

            if ($lineTotal !== $assignedCents) {
                $allAllocatedInvoicesFullyEnrollmentBacked = false;
            }
        }

        $allocationByInvoice = [];
        foreach ($allocations as $allocation) {
            $invoiceId = trim((string) ($allocation['UUID_FACTURA'] ?? ''));
            $allocationByInvoice[$invoiceId] = ($allocationByInvoice[$invoiceId] ?? 0)
                + cents($allocation['IMPORT_ASSIGNAT'] ?? null);
        }

        $fundCents = 0;
        $fundTargetsValid = true;
        $fundByInvoice = [];
        foreach ($fundMovements as $movement) {
            $movementCents = cents($movement['IMPORT'] ?? null);
            $fundCents += $movementCents;
            $invoiceId = trim((string) ($movement['UUID_FACTURA'] ?? ''));
            $lineInvoiceId = trim((string) ($movement['LINE_UUID_FACTURA'] ?? ''));
            $fundByInvoice[$invoiceId] = ($fundByInvoice[$invoiceId] ?? 0)
                + $movementCents;

            if (strtoupper(trim((string) ($movement['LINE_SOURCE_TYPE'] ?? '')))
                    !== 'INSCRIPCIO'
                || (int) ($movement['LINE_SOURCE_ID'] ?? 0)
                    !== (int) ($movement['ID_INSC_DESTI'] ?? 0)
                || $invoiceId === ''
                || $lineInvoiceId !== $invoiceId
                || !array_key_exists($invoiceId, $allocationByInvoice)
                || (int) ($movement['ID_FACTURA_LINIA'] ?? 0) <= 0
                || trim((string) ($movement['UUID_PAYMENT'] ?? '')) !== $uuidPayment
            ) {
                $fundTargetsValid = false;
            }
        }

        $isInstallment = isset($allocationTypes['INSTALLMENT_PAYMENT']);

        // Align evidence with PaymentEnrollmentFundAllocationService's fail-closed
        // rule: even a PARTIAL payment needs full fund traceability if its invoice
        // contains enrollment-origin lines or enrollment-origin relationships.
        $hasEnrollmentCoverage = false;
        $fundRepository = new EnrollmentFundMovementRepository(new UuidGenerator());
        foreach (array_keys($invoiceLines) as $uuidFactura) {
            if ($fundRepository->invoiceHasEnrollmentCoverage($db, $uuidFactura)) {
                $hasEnrollmentCoverage = true;
                break;
            }
        }
        $fundRequired = $isInstallment || $hasEnrollmentCoverage;

        // A global amount match can hide a misattribution between two invoices.
        // Compare invoice-by-invoice whenever fund attribution is expected/present.
        $fundPerInvoiceMatchesAllocations = true;
        if ($fundRequired || $fundMovements !== []) {
            $left = $allocationByInvoice;
            $right = $fundByInvoice;
            ksort($left, SORT_STRING);
            ksort($right, SORT_STRING);
            $fundPerInvoiceMatchesAllocations = $left === $right;
        }

        // Check each economic receipt identifier separately: the presence of an
        // unrelated alias is insufficient evidence of idempotent ownership.
        $expectedReceipts = [];
        foreach ([
            'DS_ORDER' => 'DS_ORDER',
            'PROVIDER_REF' => 'PROVIDER_REF',
            'REFERENCIA_BANCARIA' => 'BANK_REFERENCE',
        ] as $column => $receiptType) {
            $value = trim((string) ($payment[$column] ?? ''));
            if ($value !== '') {
                $expectedReceipts[] = ['type' => $receiptType, 'value' => $value];
            }
        }

        $missingReceiptClaims = [];
        foreach ($expectedReceipts as $expected) {
            $found = false;
            foreach ($receiptClaims as $claim) {
                if ((string) ($claim['RECEIPT_TYPE'] ?? '') === $expected['type']
                    && (string) ($claim['RECEIPT_VALUE'] ?? '') === $expected['value']
                    && (string) ($claim['UUID_PAYMENT'] ?? '') === $uuidPayment
                ) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $missingReceiptClaims[] = $expected;
            }
        }

        $results = array_map(
            static fn (array $event): string => strtoupper(
                trim((string) ($event['RESULT'] ?? ''))
            ),
            $paymentEvents
        );

        $terminalResults = [];
        foreach ($paymentEvents as $event) {
            if ((int) ($event['IS_TERMINAL'] ?? 0) === 1) {
                $terminalResults[] = strtoupper(trim((string) ($event['RESULT'] ?? '')));
            }
        }

        $internalRequestIds = [];
        foreach ($internalRequests as $request) {
            $id = trim((string) ($request['REQUEST_ID'] ?? ''));
            if ($id !== '') {
                $internalRequestIds[$id] = true;
            }
        }

        $allEventRequestsClaimed = $requestIds !== [];
        foreach (array_keys($requestIds) as $requestId) {
            if (!isset($internalRequestIds[$requestId])) {
                $allEventRequestsClaimed = false;
                break;
            }
        }

        $checks = [
            'payment_is_confirmed_charge' =>
                strtoupper((string) ($payment['TIPUS_MOVIMENT'] ?? '')) === 'CHARGE'
                && strtoupper((string) ($payment['ESTAT'] ?? '')) === 'CONFIRMED',
            'has_invoice_allocation' => $allocations !== [],
            'allocation_sum_matches_payment' => $allocationCents === $paymentCents,
            'all_external_receipt_identifiers_claimed' =>
                $missingReceiptClaims === [],
            'has_correlation' => $correlationId !== '',
            'has_requested_payment_event' => in_array('REQUESTED', $results, true),
            'all_completed_requests_have_requested_event' => $allCompletedRequestsHaveStart,
            'has_success_terminal_payment_event' =>
                in_array('SUCCEEDED', $terminalResults, true)
                || in_array('REUSED', $terminalResults, true),
            'all_audited_requests_have_replay_claim' => $allEventRequestsClaimed,
            'fund_attribution_present_when_required' =>
                !$fundRequired || $fundMovements !== [],
            'fund_sum_matches_payment_when_present' =>
                $fundMovements === [] || $fundCents === $paymentCents,
            'fund_targets_match_invoice_lines' =>
                $fundMovements === [] || $fundTargetsValid,
            'fund_per_invoice_matches_payment_allocations' =>
                $fundPerInvoiceMatchesAllocations,
        ];

        $ok = !in_array(false, $checks, true);

        $output = [
            'ok' => $ok,
            'evidence_type' => 'UC002_PAYMENT',
            'environment' => $env,
            'selector' => $selector,
            'payment' => [
                'uuid_payment' => $payment['UUID_PAYMENT'],
                'idempotency_key' => $payment['IDEMPOTENCY_KEY'],
                'movement_type' => $payment['TIPUS_MOVIMENT'],
                'method' => $payment['METODE'],
                'source_channel' => $payment['SOURCE_CHANNEL'],
                'amount' => $payment['IMPORT'],
                'movement_date' => $payment['DATA_MOVIMENT'],
                'provider_ref' => $payment['PROVIDER_REF'],
                'ds_order' => $payment['DS_ORDER'],
                'reference' => $payment['REFERENCIA_BANCARIA'],
                'status' => $payment['ESTAT'],
            ],
            'correlation_id' => $correlationId !== '' ? $correlationId : null,
            'correlation_ids' => array_keys($correlationIds),
            'payment_request_ids' => array_keys($paymentRequestIds),
            'allocation_sum' => amount($allocationCents),
            'fund_sum' => amount($fundCents),
            'fund_per_invoice_matches_allocations' => $fundPerInvoiceMatchesAllocations,
            'fund_required' => $fundRequired,
            'has_enrollment_coverage' => $hasEnrollmentCoverage,
            'all_allocated_invoices_fully_enrollment_backed' =>
                $allAllocatedInvoicesFullyEnrollmentBacked,
            'allocations' => array_map(
                static fn (array $row): array => [
                    'uuid_factura' => $row['UUID_FACTURA'],
                    'num_visible' => $row['NUM_VISIBLE'],
                    'amount' => $row['IMPORT_ASSIGNAT'],
                    'allocation_type' => $row['TIPUS_ASSIGNACIO'],
                    'invoice_total' => $row['TOTAL'],
                    'invoice_payment_status' => $row['ESTAT_COBRAMENT'],
                    'invoice_status' => $row['ESTAT_FACTURA'],
                    'invoice_aeat_status' => $row['ESTAT_AEAT'],
                    'fiscal_register_count' => (int) $row['FISCAL_REGISTER_COUNT'],
                ],
                $allocations
            ),
            'invoice_lines' => $invoiceLines,
            'enrollment_fund_movements' => array_map(
                static fn (array $row): array => [
                    'uuid_movement' => $row['UUID_MOVEMENT'],
                    'idempotency_key' => $row['IDEMPOTENCY_KEY'],
                    'uuid_payment' => $row['UUID_PAYMENT'],
                    'uuid_factura' => $row['UUID_FACTURA'],
                    'invoice_line_id' => (int) $row['ID_FACTURA_LINIA'],
                    'id_insc' => (int) $row['ID_INSC_DESTI'],
                    'amount' => $row['IMPORT'],
                    'line_uuid_factura' => $row['LINE_UUID_FACTURA'],
                    'line_source_type' => $row['LINE_SOURCE_TYPE'],
                    'line_source_id' => $row['LINE_SOURCE_ID'],
                    'line_total' => $row['LINE_TOTAL'],
                    'correlation_id' => $row['CORRELATION_ID'],
                ],
                $fundMovements
            ),
            'external_receipt_claims' => $receiptClaims,
            'expected_external_receipts' => $expectedReceipts,
            'missing_external_receipt_claims' => $missingReceiptClaims,
            'payment_action_events' => $paymentEvents,
            'internal_api_requests' => $internalRequests,
            'checks' => $checks,
            'fiscal_note' =>
                'FISCAL_REGISTER_COUNT is observational; compare before/after to prove the payment did not emit a new fiscal record.',
        ];

        return $output;
    });
    echo json_encode(
        $output,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;

    exit($output['ok'] ? 0 : 1);
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'evidence_type' => 'UC002_PAYMENT',
        'error' => $exception->getMessage(),
        'code' => $exception->getCode(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function parseSelector(array $args): ?array
{
    $selectors = [];
    foreach ($args as $arg) {
        $arg = (string) $arg;
        foreach ([
            'uuid_payment' => '--uuid-payment=',
            'reference' => '--reference=',
            'provider_ref' => '--provider-ref=',
            'ds_order' => '--ds-order=',
        ] as $type => $prefix) {
            if (!str_starts_with($arg, $prefix)) {
                continue;
            }

            $value = trim(substr($arg, strlen($prefix)));
            if ($value !== '') {
                $selectors[] = ['type' => $type, 'value' => $value];
            }
        }
    }

    return count($selectors) === 1 ? $selectors[0] : null;
}

function loadPayment(\PDO $db, array $selector): ?array
{
    $type = (string) ($selector['type'] ?? '');
    $value = trim((string) ($selector['value'] ?? ''));
    if ($value === '') {
        return null;
    }

    if ($type === 'uuid_payment') {
        $stmt = $db->prepare(
            'SELECT *
             FROM payment_transaction
             WHERE UUID_PAYMENT = ?
             ORDER BY ID'
        );
        $stmt->execute([$value]);

        return uniquePaymentRows($stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    $receiptTypes = [
        'reference' => ['BANK_REFERENCE', 'REFERENCIA_BANCARIA'],
        'provider_ref' => ['PROVIDER_REF', 'PROVIDER_REF'],
        'ds_order' => ['DS_ORDER', 'DS_ORDER'],
    ];
    if (!isset($receiptTypes[$type])) {
        return null;
    }

    [$receiptType, $legacyColumn] = $receiptTypes[$type];

    $stmt = $db->prepare(
        'SELECT pt.*
         FROM payment_external_receipt_claim c
         INNER JOIN payment_transaction pt
                 ON pt.UUID_PAYMENT = c.UUID_PAYMENT
         WHERE c.RECEIPT_TYPE = ?
           AND c.RECEIPT_VALUE = ?
         ORDER BY pt.ID'
    );
    $stmt->execute([$receiptType, $value]);
    $claimed = uniquePaymentRows($stmt->fetchAll(\PDO::FETCH_ASSOC));
    if ($claimed !== null) {
        return $claimed;
    }

    $stmt = $db->prepare(
        'SELECT *
         FROM payment_transaction
         WHERE ' . $legacyColumn . ' = ?
         ORDER BY ID'
    );
    $stmt->execute([$value]);

    return uniquePaymentRows($stmt->fetchAll(\PDO::FETCH_ASSOC));
}

function uniquePaymentRows(array $rows): ?array
{
    if (count($rows) > 1) {
        throw SifException::conflict(
            'UC-002 evidence selector matches more than one payment'
        );
    }

    return $rows[0] ?? null;
}

function cents(mixed $value): int
{
    if (!is_int($value) && !is_float($value) && !is_string($value)) {
        throw SifException::validation('Invalid UC-002 evidence amount');
    }

    $raw = str_replace(',', '.', trim((string) $value));
    if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
        throw SifException::validation('Invalid UC-002 evidence amount');
    }

    [$whole, $decimal] = array_pad(explode('.', $raw, 2), 2, '');

    return ((int) $whole * 100)
        + (int) str_pad($decimal, 2, '0');
}

function amount(int $cents): string
{
    return intdiv($cents, 100)
        . '.'
        . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function usage(): void
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/verify-uc002-payment-evidence.php (--uuid-payment=UUID|--reference=REF|--provider-ref=PROVIDER_REF|--ds-order=ORDER)\n"
    );
    exit(1);
}
