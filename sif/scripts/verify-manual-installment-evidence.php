<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc023InstallmentEvidenceInspector;
use Prisma\Sif\Service\Uc023EvidenceDatabaseTargetGate;
use Prisma\Sif\Service\Uc023TerminalCorrelationPolicy;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$env = strtolower(trim((string) ($config['env'] ?? '')));
// Do not trust unrecognized deployment names or casing to bypass the gate.
if (!in_array($env, [
    'local', 'test', 'testing', 'development', 'dev',
    'pre', 'preproduction', 'migration', 'production', 'prod',
], true)) {
    fwrite(STDERR, "Refusing UC-023 evidence query: unknown SIF_ENV.\n");
    exit(1);
}
if (in_array($env, ['production', 'prod'], true)
    && getenv('SIF_UC023_EVIDENCE_ALLOW_PRODUCTION') !== '1') {
    fwrite(STDERR, "Refusing UC-023 evidence query with SIF_ENV=production.\n");
    exit(1);
}

$selector = parseSelector(array_slice($argv, 1));
if ($selector === null) {
    usage();
}

try {
    // The environment name alone cannot authorize a read of the live fiscal
    // database: verify the explicit schema in the DSN before opening PDO.
    $targetGate = new Uc023EvidenceDatabaseTargetGate();
    $expectedSchema = $targetGate->assertMatchesEnvironment($config);
    $db = ConnectionFactory::make($config);
    // Consistent, read-only MySQL snapshot: every evidence table is observed
    // at one point in time, without acquiring economic locks or mutating rows.
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    if (!$db->beginTransaction()) {
        throw new \RuntimeException('UC023 read-only evidence snapshot unavailable');
    }
    // Cross-check the *connected* schema under the same read-only transaction.
    // The name written in the DSN alone must never certify the server target.
    $targetGate->assertConnectedSchema($db, $expectedSchema);
    $payment = loadPayment($db, $selector);
    if ($payment === null) {
        throw SifException::validation('UC-023 payment not found');
    }

    $allocStmt = $db->prepare(
        'SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO,
                f.NUM_VISIBLE, f.TOTAL, f.ESTAT_COBRAMENT, f.ESTAT_FACTURA, f.ESTAT_AEAT,
                f.TIPUS_FACTURA, f.TIPUS_SERIE,
                (SELECT COUNT(*) FROM factura_registres fr WHERE fr.UUID_FACTURA = f.UUID_FACTURA) AS FISCAL_REGISTER_COUNT,
                (SELECT COUNT(*) FROM factura_rectificacio rect
                 WHERE rect.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA
                    OR rect.UUID_FACTURA_RECTIFICATIVA = f.UUID_FACTURA) AS RECTIFICATION_LINK_COUNT
         FROM payment_allocation pa
         INNER JOIN factura f ON f.UUID_FACTURA = pa.UUID_FACTURA
         WHERE pa.UUID_PAYMENT = ?
         ORDER BY pa.ID LIMIT 2'
    );
    $allocStmt->execute([$payment['UUID_PAYMENT']]);
    $allocations = $allocStmt->fetchAll(\PDO::FETCH_ASSOC);

    // Diagnostic observation only; no lock or historical fund reconstruction.
    // A historic confirmed CHARGE without a fund lot is REVIEW_REQUIRED.
    $fundStmt = $db->prepare(
        "SELECT m.UUID_MOVEMENT, m.UUID_PAYMENT, m.UUID_FACTURA,
                m.ID_FACTURA_LINIA, m.ID_INSC_DESTI, m.IMPORT,
                m.CURRENCY, m.MOVEMENT_TYPE,
                fl.UUID_FACTURA AS LINE_UUID_FACTURA,
                fl.SOURCE_TYPE AS LINE_SOURCE_TYPE,
                fl.SOURCE_ID AS LINE_SOURCE_ID,
                fl.TOTAL AS LINE_TOTAL,
                (SELECT COUNT(*) FROM enrollment_fund_movement reversal
                 WHERE reversal.MOVEMENT_TYPE = 'REVERSAL'
                   AND reversal.REVERSES_UUID_MOVEMENT = m.UUID_MOVEMENT) AS REVERSAL_COUNT,
                EXISTS (
                    SELECT 1 FROM fact_rels fr
                    WHERE fr.UUID_FACTURA = m.UUID_FACTURA
                      AND fr.ID_FACTURA_LINIA = m.ID_FACTURA_LINIA
                      AND fr.SOURCE_TYPE = 'INSCRIPCIO'
                      AND fr.SOURCE_ID = m.ID_INSC_DESTI
                      AND (fr.RELATION_TYPE IS NULL OR fr.RELATION_TYPE = 'ORIGIN')
                ) AS HAS_LINE_ENROLLMENT_LINK
         FROM enrollment_fund_movement m
         LEFT JOIN factura_linia fl ON fl.ID = m.ID_FACTURA_LINIA
         WHERE m.UUID_PAYMENT = ?
           AND m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
         ORDER BY m.ID LIMIT 2"
    );
    $fundStmt->execute([$payment['UUID_PAYMENT']]);
    $funds = $fundStmt->fetchAll(\PDO::FETCH_ASSOC);
    $invoiceSeries = trim((string) ($config['series']['invoice'] ?? ''));
    if ($invoiceSeries === '') {
        throw new \RuntimeException('UC023 invoice series is not configured');
    }
    $inspector = new Uc023InstallmentEvidenceInspector();
    $fundIntegrity = $inspector->inspect($payment, $allocations, $funds, $invoiceSeries);

    // A payment may be replayed through more than one request. Sampling only
    // its LAST correlation can hide a contradictory historical audit trail.
    // Fail closed instead of certifying a partial economic history.
    $terminalStmt = $db->prepare(
        "SELECT DISTINCT CAST(CORRELATION_ID AS BINARY) AS CORRELATION_ID
         FROM payment_action_event
         WHERE UUID_PAYMENT = ?
           AND IS_TERMINAL = 1
         ORDER BY CORRELATION_ID
         LIMIT 2"
    );
    $terminalStmt->execute([$payment['UUID_PAYMENT']]);
    $correlations = $terminalStmt->fetchAll(\PDO::FETCH_COLUMN);
    $correlationId = (new Uc023TerminalCorrelationPolicy())->one($correlations);
    $singleTerminalCorrelation = $correlationId !== null;
    $correlationId ??= '';

    $paymentEvents = [];
    $operationalEvents = [];
    $auditEvents = [];

    if ($correlationId !== '') {
        $stmt = $db->prepare(
            'SELECT UUID_EVENT, UUID_PAYMENT, REQUEST_ID, CORRELATION_ID,
                    ACTION, RESULT, IS_TERMINAL, ACTOR_ID, ACTOR_ROLE,
                    REASON_CODE, ERROR_CODE, OCCURRED_AT
             FROM payment_action_event
             WHERE CORRELATION_ID = ?
             ORDER BY ID LIMIT 501'
        );
        $stmt->execute([$correlationId]);
        $paymentEvents = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $stmt = $db->prepare(
            'SELECT UUID_OPERATIONAL_EVENT, OPERATION_TYPE, SOURCE_TYPE, SOURCE_ID,
                    UUID_FACTURA, UUID_PAYMENT, FISCAL_IMPACT, ECONOMIC_IMPACT,
                    STATUS, REASON_CODE, ACTOR_ID, ACTOR_ROLE, CORRELATION_ID,
                    OCCURRED_AT
             FROM operational_event
             WHERE CORRELATION_ID = ?
             ORDER BY ID LIMIT 501'
        );
        $stmt->execute([$correlationId]);
        $operationalEvents = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $stmt = $db->prepare(
            'SELECT UUID_EVENT, REQUEST_ID, CORRELATION_ID, ACTION, RESULT,
                    RESOURCE_TYPE, RESOURCE_ID, ACTOR_ID, ACTOR_ROLE,
                    REASON_CODE, ERROR_CODE, OCCURRED_AT
             FROM sif_audit_event
             WHERE CORRELATION_ID = ?
             ORDER BY ID LIMIT 501'
        );
        $stmt->execute([$correlationId]);
        $auditEvents = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    if (count($paymentEvents) > 500 || count($operationalEvents) > 500
        || count($auditEvents) > 500) {
        throw SifException::conflict('UC023 audit history exceeds safe diagnostic bound');
    }

    $paymentResults = array_map(
        static fn (array $row): string => (string) ($row['RESULT'] ?? ''),
        $paymentEvents
    );
    // A shared correlation identifier must not certify a different UUID.
    $hasMatchingTerminal = $inspector->hasMatchingTerminalEvent($payment, $paymentEvents);
    $hasMatchingOperational = $inspector->hasMatchingOperationalEvent($payment, $fundIntegrity, $operationalEvents);
    $hasMatchingSifAudit = $inspector->hasMatchingSifAuditEvent($payment, $auditEvents);
    // A matching CORRELATION_ID is not a complete audit chain. Require
    // request + terminal (same request ID, correlation, and payment) in both
    // payment_action_event and sif_audit_event, without duplicate terminals.
    $hasPairedAuditTrail = $inspector->hasMatchingPairedAuditTrail($payment, $paymentEvents, $auditEvents);

    $checks = [
        'single_payment_match' => true,
        'has_allocation' => count($allocations) > 0,
        'has_correlation' => $correlationId !== '',
        'single_terminal_correlation' => $singleTerminalCorrelation,
        'has_requested_payment_event' => in_array('REQUESTED', $paymentResults, true),
        'has_terminal_payment_event' => $hasMatchingTerminal,
        'has_operational_event' => $hasMatchingOperational,
        'has_sif_audit_event' => $hasMatchingSifAudit,
        'paired_payment_action_sif_audit' => $hasPairedAuditTrail,
        'fiscal_register_count_is_observation_only' => true,
    ];

    $checks = array_merge($checks, $fundIntegrity['checks']);
    $allValid = !in_array(false, $checks, true);
    $output = [
        'ok' => $allValid,
        'status' => $allValid ? 'CONSISTENT' : 'REVIEW_REQUIRED',
        'review_required' => !$allValid,
        'fund_integrity' => $fundIntegrity,
        'snapshot_consistency' => 'REPEATABLE_READ_READ_ONLY',
        'evidence_type' => 'UC023_INSTALLMENT_PAYMENT',
        'env' => $env,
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
        'terminal_correlation_count_bounded' => count($correlations),
        'allocations' => array_map(
            static fn (array $row): array => [
                'uuid_factura' => $row['UUID_FACTURA'],
                'num_visible' => $row['NUM_VISIBLE'],
                'amount' => $row['IMPORT_ASSIGNAT'],
                'allocation_type' => $row['TIPUS_ASSIGNACIO'],
                'invoice_total' => $row['TOTAL'],
                'invoice_payment_status' => $row['ESTAT_COBRAMENT'],
                'invoice_status' => $row['ESTAT_FACTURA'],
                'invoice_type' => $row['TIPUS_FACTURA'],
                'invoice_series' => $row['TIPUS_SERIE'],
                'invoice_aeat_status' => $row['ESTAT_AEAT'],
                'fiscal_register_count' => (int) $row['FISCAL_REGISTER_COUNT'],
            ],
            $allocations
        ),
        'payment_action_events' => array_map(
            static fn (array $row): array => [
                'uuid_event' => $row['UUID_EVENT'],
                'uuid_payment' => $row['UUID_PAYMENT'],
                'request_id' => $row['REQUEST_ID'],
                'correlation_id' => $row['CORRELATION_ID'],
                'action' => $row['ACTION'],
                'result' => $row['RESULT'],
                'is_terminal' => (int) $row['IS_TERMINAL'] === 1,
                'actor_id' => $row['ACTOR_ID'],
                'actor_role' => $row['ACTOR_ROLE'],
                'reason_code' => $row['REASON_CODE'],
                'error_code' => $row['ERROR_CODE'],
                'occurred_at' => $row['OCCURRED_AT'],
            ],
            $paymentEvents
        ),
        'operational_events' => array_map(
            static fn (array $row): array => [
                'uuid_operational_event' => $row['UUID_OPERATIONAL_EVENT'],
                'operation_type' => $row['OPERATION_TYPE'],
                'source_type' => $row['SOURCE_TYPE'],
                'source_id' => $row['SOURCE_ID'],
                'uuid_factura' => $row['UUID_FACTURA'],
                'uuid_payment' => $row['UUID_PAYMENT'],
                'fiscal_impact' => $row['FISCAL_IMPACT'],
                'economic_impact' => $row['ECONOMIC_IMPACT'],
                'status' => $row['STATUS'],
                'reason_code' => $row['REASON_CODE'],
                'actor_id' => $row['ACTOR_ID'],
                'actor_role' => $row['ACTOR_ROLE'],
                'correlation_id' => $row['CORRELATION_ID'],
                'occurred_at' => $row['OCCURRED_AT'],
            ],
            $operationalEvents
        ),
        'sif_audit_events' => array_map(
            static fn (array $row): array => [
                'uuid_event' => $row['UUID_EVENT'],
                'request_id' => $row['REQUEST_ID'],
                'correlation_id' => $row['CORRELATION_ID'],
                'action' => $row['ACTION'],
                'result' => $row['RESULT'],
                'resource_type' => $row['RESOURCE_TYPE'],
                'resource_id' => $row['RESOURCE_ID'],
                'actor_id' => $row['ACTOR_ID'],
                'actor_role' => $row['ACTOR_ROLE'],
                'reason_code' => $row['REASON_CODE'],
                'error_code' => $row['ERROR_CODE'],
                'occurred_at' => $row['OCCURRED_AT'],
            ],
            $auditEvents
        ),
        'fund_lots' => array_map(
            static fn (array $row): array => [
                'uuid_movement' => $row['UUID_MOVEMENT'],
                'uuid_factura' => $row['UUID_FACTURA'],
                'id_factura_linia' => $row['ID_FACTURA_LINIA'],
                'id_insc_desti' => $row['ID_INSC_DESTI'],
                'amount' => $row['IMPORT'],
                'currency' => $row['CURRENCY'],
                'line_source_type' => $row['LINE_SOURCE_TYPE'],
                'line_source_id' => $row['LINE_SOURCE_ID'],
                'line_total' => $row['LINE_TOTAL'],
                'reversal_count' => (int) $row['REVERSAL_COUNT'],
                'has_line_enrollment_link' => (int) $row['HAS_LINE_ENROLLMENT_LINK'] === 1,
            ],
            $funds
        ),
        'checks' => $checks,
    ];

    if (!$db->commit()) {
        throw new \RuntimeException('UC023 evidence read-only snapshot could not close');
    }
    echo json_encode(
        $output,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;
    exit($allValid ? 0 : 1);
} catch (\Throwable $exception) {
    if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    echo json_encode([
        'ok' => false,
        'evidence_type' => 'UC023_INSTALLMENT_PAYMENT',
        'status' => 'ERROR',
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
        $matched = false;
        foreach ([
            'uuid_payment' => '--uuid-payment=',
            'reference' => '--reference=',
            'ds_order' => '--ds-order=',
        ] as $type => $prefix) {
            if (str_starts_with($arg, $prefix)) {
                $matched = true;
                $value = trim(substr($arg, strlen($prefix)));
                if ($value === '') {
                    return null;
                }
                $selectors[] = ['type' => $type, 'value' => $value];
                break;
            }
        }
        if (!$matched) {
            return null;
        }
    }

    return count($selectors) === 1 ? $selectors[0] : null;
}

function loadPayment(\PDO $db, array $selector): ?array
{
    $type = (string) ($selector['type'] ?? '');
    $value = (string) ($selector['value'] ?? '');

    $columns = [
        'uuid_payment' => 'UUID_PAYMENT',
        'reference' => 'REFERENCIA_BANCARIA',
        'ds_order' => 'DS_ORDER',
    ];
    if (!isset($columns[$type])) {
        return null;
    }

    $sql = 'SELECT * FROM payment_transaction WHERE ' . $columns[$type] . ' = ? ORDER BY ID ASC LIMIT 2';
    $stmt = $db->prepare($sql);
    $stmt->execute([$value]);
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    if (count($rows) > 1) {
        throw SifException::conflict('UC-023 evidence selector matches more than one payment');
    }

    return $rows[0] ?? null;
}

function usage(): void
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/verify-manual-installment-evidence.php (--uuid-payment=UUID|--reference=REF|--ds-order=ORDER)\n"
    );
    exit(1);
}
