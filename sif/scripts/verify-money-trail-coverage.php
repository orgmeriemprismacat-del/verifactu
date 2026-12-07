<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\MoneyTrailCoveragePolicy;
use Prisma\Sif\Service\MoneyTrailGraphPolicy;

/**
 * Read-only audit of SIF DB direct money coverage.
 * Supports single payment (--payment=UUID) or bounded latest N (--limit=N).
 * Running it does not prove actual bank settlement or a complete root-fund DAG.
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only; never expose this audit as a public HTTP endpoint.\n");
    exit(2);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtolower(trim((string) ($config['env'] ?? '')));
if (!in_array($env, ['development', 'dev', 'test', 'testing', 'pre', 'preproduction'], true)) {
    fwrite(STDERR, "Refusing money-trail audit outside dev/test/pre.\n");
    exit(2);
}

$limit = 100;
$paymentUuid = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--payment=')) {
        $paymentUuid = trim(substr($arg, strlen('--payment=')));
        if ($paymentUuid === '' || strlen($paymentUuid) > 40
            || preg_match('/^[A-Za-z0-9-]+$/D', $paymentUuid) !== 1
        ) {
            fwrite(STDERR, "Invalid payment UUID.\n");
            exit(2);
        }
    } elseif (str_starts_with($arg, '--limit=')) {
        $raw = substr($arg, strlen('--limit='));
        if (preg_match('/^[1-9][0-9]{0,3}$/D', $raw) !== 1
            || (int) $raw > 500
        ) {
            fwrite(STDERR, "Limit must be 1..500.\n");
            exit(2);
        }
        $limit = (int) $raw;
    } else {
        fwrite(STDERR, "Usage: php verify-money-trail-coverage.php [--payment=UUID] [--limit=100]\n");
        exit(2);
    }
}

try {
    $db = ConnectionFactory::make($config);
    \Prisma\Sif\Service\PaymentCliReportAudit::start($db, $config, 'verify-money-trail-coverage', 'EXPORT');
    $actualDb = (string) $db->query('SELECT DATABASE()')->fetchColumn();
    if (!preg_match('/^sif_(?:dev|test|pre)(?:_[a-z0-9_]+)?$/D', $actualDb)) {
        throw new RuntimeException('Refusing to audit unexpected SIF database');
    }

    $hasProvenance = $db->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'enrollment_fund_movement_provenance'"
    )->fetchColumn() > 0;

    if ($paymentUuid !== null) {
        $query = $db->prepare(
            'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IMPORT, METODE,
                    DATA_MOVIMENT
             FROM payment_transaction WHERE UUID_PAYMENT = ?'
        );
        $query->execute([$paymentUuid]);
    } else {
        $query = $db->prepare(
            'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, IMPORT, METODE,
                    DATA_MOVIMENT
             FROM payment_transaction
             ORDER BY DATA_MOVIMENT DESC, UUID_PAYMENT DESC
             LIMIT ?'
        );
        $query->bindValue(1, $limit + 1, PDO::PARAM_INT);
        $query->execute();
    }
    $payments = $query->fetchAll(PDO::FETCH_ASSOC);
    $hasMore = $paymentUuid === null && count($payments) > $limit;
    if ($hasMore) {
        $payments = array_slice($payments, 0, $limit);
    }

    $invoiceStmt = $db->prepare(
        'SELECT UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
         FROM payment_allocation WHERE UUID_PAYMENT = ? ORDER BY ID'
    );
    $fundStmt = $db->prepare(
        'SELECT UUID_MOVEMENT, IDEMPOTENCY_KEY, UUID_PAYMENT, MOVEMENT_TYPE, IMPORT,
                UUID_FACTURA, ID_FACTURA_LINIA, ID_INSC_ORIGEN,
                ID_INSC_DESTI, UUID_CREDIT, UUID_OPERATION, CORRELATION_ID
         FROM enrollment_fund_movement WHERE UUID_PAYMENT = ? ORDER BY ID'
    );

    $policy = new MoneyTrailCoveragePolicy();
    $results = [];
    $issueCounts = [];
    foreach ($payments as $payment) {
        $uuid = (string) $payment['UUID_PAYMENT'];
        $invoiceStmt->execute([$uuid]);
        $allocations = $invoiceStmt->fetchAll(PDO::FETCH_ASSOC);
        $fundStmt->execute([$uuid]);
        $fundMovements = $fundStmt->fetchAll(PDO::FETCH_ASSOC);
        $check = $policy->inspect($payment, $allocations, $fundMovements);
        foreach ($check['issues'] as $issue) {
            $issueCounts[$issue] = ($issueCounts[$issue] ?? 0) + 1;
        }
        $results[] = $check;
    }
    ksort($issueCounts);

    $provenanceIssues = [];
    if ($hasProvenance) {
        // The full DAG is not validated by this query. This catches only
        // missing or amount-mismatched immediate CONSUMES edges.
        $sql =
            "SELECT m.UUID_MOVEMENT, m.MOVEMENT_TYPE, m.IMPORT,
                    COALESCE(SUM(p.IMPORT), 0) AS PROVENANCE_AMOUNT
             FROM enrollment_fund_movement m
             LEFT JOIN enrollment_fund_movement_provenance p
               ON p.UUID_MOVEMENT = m.UUID_MOVEMENT
              AND p.RELATION_TYPE = 'CONSUMES'
             WHERE m.MOVEMENT_TYPE IN (
                 'INTERNAL_TRANSFER', 'REFUND_EXIT',
                 'CREDIT_CREATE', 'NON_RETURN_EXIT'
             )
             GROUP BY m.UUID_MOVEMENT, m.MOVEMENT_TYPE, m.IMPORT
             HAVING m.IMPORT <> COALESCE(SUM(p.IMPORT), 0)
             LIMIT 101";
        $provenanceIssues = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    // A complete loaded subgraph is required before checking over-consumption
    // and transitive refund origins; sampling half an edge set is not proof.
    $graph = null;
    $graphTruncated = false;
    if ($hasProvenance) {
        $graphNodes = $db->query(
            'SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, IMPORT, CURRENCY,
                    UUID_PAYMENT, UUID_FACTURA, ID_INSC_ORIGEN, ID_INSC_DESTI,
                    REVERSES_UUID_MOVEMENT
             FROM enrollment_fund_movement ORDER BY ID LIMIT 2001'
        )->fetchAll(PDO::FETCH_ASSOC);
        $graphEdges = $db->query(
            'SELECT UUID_MOVEMENT, UUID_SOURCE_MOVEMENT, IMPORT
             FROM enrollment_fund_movement_provenance ORDER BY ID LIMIT 4001'
        )->fetchAll(PDO::FETCH_ASSOC);
        $graphTruncated = count($graphNodes) > 2000 || count($graphEdges) > 4000;
        if (!$graphTruncated) {
            $graph = (new MoneyTrailGraphPolicy())->inspect(
                $graphNodes,
                $graphEdges
            );
        }
    }

    // One bank CHARGE cannot simultaneously back a full external enrollment
    // allocation and a gift redemption. UC-018 reuses the physical payment
    // UUID and would otherwise create two independently spendable roots.
    $doubleClaimedReceipts = $db->query(
        "SELECT p.UUID_PAYMENT, p.IMPORT AS CHARGE_AMOUNT,
                COALESCE(SUM(m.IMPORT), 0) AS FUNDS_ATTRIBUTED
         FROM payment_transaction p
         JOIN enrollment_fund_movement m ON m.UUID_PAYMENT = p.UUID_PAYMENT
         WHERE p.TIPUS_MOVIMENT = 'CHARGE'
           AND (
                m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
                OR (
                    m.MOVEMENT_TYPE = 'COMPENSATION_ALLOCATION'
                    AND m.IDEMPOTENCY_KEY LIKE 'FUND|GIFT|ENTITLEMENT:%'
                )
           )
         GROUP BY p.UUID_PAYMENT, p.IMPORT
         HAVING COALESCE(SUM(m.IMPORT), 0) > p.IMPORT
         LIMIT 51"
    )->fetchAll(PDO::FETCH_ASSOC);

    // UC-013 may have two separate invoice recipients for one enrollment.
    // The current enrollment ledger is grouped by ID_INSC; the provenance
    // writer from PR #217 allocates consumed lots in insertion order and does
    // not itself attest who owns each lot. Mixed billed parties require a
    // separate financial/payer role proof before approving a refund.
    $mixedBilledParties = $db->query(
        "SELECT m.ID_INSC_DESTI, COUNT(DISTINCT f.BILLING_NIF_CIF) AS PARTY_COUNT,
                COUNT(DISTINCT m.UUID_FACTURA) AS INVOICE_COUNT
         FROM enrollment_fund_movement m
         JOIN factura f ON f.UUID_FACTURA = m.UUID_FACTURA
         WHERE m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
           AND m.ID_INSC_DESTI IS NOT NULL
         GROUP BY m.ID_INSC_DESTI
         HAVING COUNT(DISTINCT f.BILLING_NIF_CIF) > 1
         LIMIT 51"
    )->fetchAll(PDO::FETCH_ASSOC);

    $ok = $paymentUuid !== null
        ? ($results !== [] && $issueCounts === [] && $hasProvenance
            && $provenanceIssues === [] && $mixedBilledParties === [] && $doubleClaimedReceipts === []
            && !$graphTruncated
            && ($graph['issues'] ?? ['GRAPH_NOT_EVALUATED']) === [])
        : (!$hasMore && $results !== [] && $issueCounts === [] && $hasProvenance
            && $provenanceIssues === [] && $mixedBilledParties === [] && $doubleClaimedReceipts === []
            && !$graphTruncated
            && ($graph['issues'] ?? ['GRAPH_NOT_EVALUATED']) === []);

    $output = [
        'ok' => $ok,
        'evidence_type' => 'READ_ONLY_MONEY_TRAIL_COVERAGE_PARTIAL',
        'environment' => $env,
        'database' => $actualDb,
        'payment_selector' => $paymentUuid,
        'payments_examined' => count($results),
        'has_more_unexamined_payments' => $hasMore,
        'provenance_table_present' => $hasProvenance,
        'immediate_provenance_amount_mismatches' => count($provenanceIssues),
        'immediate_provenance_sample' => array_slice($provenanceIssues, 0, 20),
        'provenance_graph_truncated' => $graphTruncated,
        'provenance_graph' => $graph ?? [
            'classification' => 'NOT_EVALUATED_NO_TABLE_OR_TOO_MANY_ROWS',
            'payer_identity_verified' => false,
            'bank_settlement_verified' => false,
        ],
        'double_claimed_original_receipts_count_in_sample' => count($doubleClaimedReceipts),
        'double_claimed_original_receipts_sample' => array_slice($doubleClaimedReceipts, 0, 20),
        'double_claimed_original_receipts_detection_truncated' => count($doubleClaimedReceipts) > 50,
        'mixed_billed_party_enrollments_count_in_sample' => count($mixedBilledParties),
        'mixed_billed_party_enrollments_sample' => array_slice($mixedBilledParties, 0, 20),
        'mixed_billed_party_detection_truncated' => count($mixedBilledParties) > 50,
        'issues_by_code' => $issueCounts,
        'results' => $results,
        'NOT_VERIFIED' => [
            'bank_provider_settlement',
            'all_source_payment_lots_through_multi_hop_transfers',
            'legacy_unrecorded_external_receipts',
            'authorization_and_holder_identity',
            'payer_may_differ_from_invoice_billing_recipient',
            'mixed_payer_lot_ownership_in_usoc_and_third_party_billing',
            'full_database_when_has_more_unexamined_payments',
        ],
    ];

    echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($ok ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, json_encode([
        'ok' => false,
        'evidence_type' => 'READ_ONLY_MONEY_TRAIL_COVERAGE_PARTIAL',
        'error' => $error->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL);
    exit(1);
}
