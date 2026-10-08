<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$baseDir = dirname(__DIR__);
$config = require $baseDir . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
$uuidFactura = strtolower(trim((string) ($argv[1] ?? '')));

$result = [
    'ok' => false,
    'scope' => 'uc-001-invoice-issue-preproduction-verification',
    'production_authorized' => false,
    'environment' => $environment,
    'executed_at' => (new DateTimeImmutable('now'))->format(DATE_ATOM),
    'checks' => [],
];

if (!in_array($environment, ['test', 'preproduction', 'preprod'], true)) {
    $result['checks']['environment_is_test_or_preproduction'] = false;
    $result['failed'] = ['environment_is_test_or_preproduction'];
    output($result, 1);
}
$result['checks']['environment_is_test_or_preproduction'] = true;

if (preg_match(
    '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
    $uuidFactura
) !== 1) {
    $result['checks']['uuid_factura_valid'] = false;
    $result['failed'] = ['uuid_factura_valid'];
    $result['usage'] = 'php sif/scripts/verify-invoice-issue-preproduction.php UUID_FACTURA';
    output($result, 1);
}
$result['checks']['uuid_factura_valid'] = true;

$preflight = runJsonScript(
    [PHP_BINARY, $baseDir . '/scripts/preflight-invoice-issue.php'],
    $baseDir
);
// Export only known boolean checks and check identifiers. Error messages from
// connection/preflight tooling can include hostnames or sensitive configuration.
$preflightChecks = is_array($preflight['json']['checks'] ?? null)
    ? $preflight['json']['checks']
    : [];
$preflightFailed = is_array($preflight['json']['failed'] ?? null)
    ? $preflight['json']['failed']
    : [];
$result['preflight'] = [
    'ok' => ($preflight['json']['ok'] ?? false) === true,
    'checks' => array_map(
        static fn ($value): bool => $value === true,
        array_filter(
            $preflightChecks,
            static fn ($key): bool => is_string($key)
                && preg_match('/^[a-z][a-z0-9_]{0,100}$/D', $key) === 1,
            ARRAY_FILTER_USE_KEY
        )
    ),
    'failed' => array_values(array_filter(
        $preflightFailed,
        static fn ($value): bool => is_string($value)
            && preg_match('/^[a-z][a-z0-9_]{0,100}$/D', $value) === 1
    )),
];
$result['checks']['preflight_exit_zero'] = $preflight['exit_code'] === 0;
$result['checks']['preflight_ok'] = ($preflight['json']['ok'] ?? false) === true;

try {
    $db = ConnectionFactory::make($config);

    $invoiceStmt = $db->prepare(
        'SELECT UUID_FACTURA, IDEMPOTENCY_KEY, TIPUS_SERIE, ANY_FACT, NUM_SEQ,
                NUM_VISIBLE, TIPUS_FACTURA, DATA_EMISSIO, ESTAT_FACTURA,
                ESTAT_COBRAMENT, ESTAT_AEAT, SOURCE_CHANNEL
         FROM factura
         WHERE UUID_FACTURA = ?
         LIMIT 1'
    );
    $invoiceStmt->execute([$uuidFactura]);
    $invoice = $invoiceStmt->fetch(PDO::FETCH_ASSOC);
    $result['checks']['invoice_present'] = is_array($invoice);

    $recordStmt = $db->prepare(
        'SELECT ID, FISCAL_ORDER, TIPUS_REGISTRE, HASH_FACT, HASH_FACT_ANT,
                PAYLOAD_JSON, ESTAT_AEAT
         FROM factura_registres
         WHERE UUID_FACTURA = ?
         ORDER BY FISCAL_ORDER'
    );
    $recordStmt->execute([$uuidFactura]);
    $records = $recordStmt->fetchAll(PDO::FETCH_ASSOC);
    $result['checks']['single_alta_record_present'] = is_array($records)
        && count($records) === 1
        && strtoupper((string) ($records[0]['TIPUS_REGISTRE'] ?? '')) === 'ALTA';

    $queueStmt = $db->prepare(
        'SELECT ID, IDEMPOTENCY_KEY, PAYLOAD_JSON, STATUS, ATTEMPTS
         FROM fiscal_queue
         WHERE UUID_FACTURA = ?
         ORDER BY ID'
    );
    $queueStmt->execute([$uuidFactura]);
    $queueRows = $queueStmt->fetchAll(PDO::FETCH_ASSOC);
    $result['checks']['single_fiscal_queue_item_present'] =
        is_array($queueRows) && count($queueRows) === 1;

    $controlStmt = $db->prepare(
        'SELECT frc.RECORD_ACTION, frc.GENERATOR_VERSION, frc.CORRELATION_ID,
                frc.PREVIOUS_REGISTRE_ID
         FROM factura_registre_control frc
         INNER JOIN factura_registres fr ON fr.ID = frc.FACTURA_REGISTRE_ID
         WHERE fr.UUID_FACTURA = ?'
    );
    $controlStmt->execute([$uuidFactura]);
    $controls = $controlStmt->fetchAll(PDO::FETCH_ASSOC);
    $result['checks']['single_alta_control_present'] = is_array($controls)
        && count($controls) === 1
        && strtoupper((string) ($controls[0]['RECORD_ACTION'] ?? '')) === 'ALTA'
        && trim((string) ($controls[0]['GENERATOR_VERSION'] ?? '')) !== ''
        && trim((string) ($controls[0]['CORRELATION_ID'] ?? '')) !== '';

    $auditStmt = $db->prepare(
        "SELECT COUNT(*)
         FROM sif_audit_event
         WHERE RESOURCE_TYPE = 'FACTURA'
           AND RESOURCE_ID = ?
           AND ACTION = 'ISSUE_INVOICE'
           AND RESULT IN ('SUCCEEDED', 'REUSED')"
    );
    $auditStmt->execute([$uuidFactura]);
    $result['checks']['issue_audit_present'] = (int) $auditStmt->fetchColumn() >= 1;

    $operationalStmt = $db->prepare(
        "SELECT COUNT(*)
         FROM operational_event
         WHERE UUID_FACTURA = ?
           AND OPERATION_TYPE IN ('ISSUE_INVOICE', 'ISSUE_INVOICE_BEFORE_PAYMENT')
           AND STATUS = 'COMPLETED'"
    );
    $operationalStmt->execute([$uuidFactura]);
    $result['checks']['operational_event_present'] =
        (int) $operationalStmt->fetchColumn() >= 1;

    $commercialStmt = $db->prepare(
        'SELECT COUNT(*)
         FROM commercial_operation
         WHERE UUID_FACTURA = ?'
    );
    $commercialStmt->execute([$uuidFactura]);
    $commercialLinks = (int) $commercialStmt->fetchColumn();

    $record = is_array($records) && count($records) === 1 ? $records[0] : null;
    $queue = is_array($queueRows) && count($queueRows) === 1 ? $queueRows[0] : null;

    $recordPayload = is_array($record)
        ? json_decode((string) ($record['PAYLOAD_JSON'] ?? ''), true)
        : null;
    $queuePayload = is_array($queue)
        ? json_decode((string) ($queue['PAYLOAD_JSON'] ?? ''), true)
        : null;

    $result['checks']['record_payload_valid_json'] = is_array($recordPayload);
    $result['checks']['queue_payload_valid_json'] = is_array($queuePayload);

    if (is_array($invoice)) {
        $fiscalYear = (int) ($invoice['ANY_FACT'] ?? 0);
        $issueDate = (string) ($invoice['DATA_EMISSIO'] ?? '');
        $issueYear = preg_match('/^(\d{4})-/', $issueDate, $matches) === 1
            ? (int) $matches[1]
            : 0;
        $series = trim((string) ($invoice['TIPUS_SERIE'] ?? ''));
        $sequence = (int) ($invoice['NUM_SEQ'] ?? 0);
        $expectedVisibleNumber = sprintf('%s%d/%06d', $series, $fiscalYear, $sequence);

        $result['checks']['fiscal_year_matches_issue_date'] =
            $fiscalYear > 0 && $issueYear === $fiscalYear;
        $result['checks']['visible_number_matches_series_and_year'] =
            $series !== '' && $fiscalYear > 0 && $sequence > 0
            && hash_equals($expectedVisibleNumber, (string) ($invoice['NUM_VISIBLE'] ?? ''));
        $result['checks']['invoice_status_issued'] =
            strtoupper((string) ($invoice['ESTAT_FACTURA'] ?? '')) === 'ISSUED';
    } else {
        $result['checks']['fiscal_year_matches_issue_date'] = false;
        $result['checks']['visible_number_matches_series_and_year'] = false;
        $result['checks']['invoice_status_issued'] = false;
    }

    // Recompute the current hash AND verify that its predecessor is the real
    // prior fiscal record. HashCalculator alone trusts HASH_FACT_ANT as input.
    $result['checks']['previous_fiscal_hash_link_valid'] = false;
    $result['checks']['previous_fiscal_record_control_link_valid'] = false;
    if (is_array($record)) {
        $fiscalOrder = (int) ($record['FISCAL_ORDER'] ?? 0);
        $storedPreviousHash = strtolower(trim((string) ($record['HASH_FACT_ANT'] ?? '')));
        $storedPreviousId = is_array($controls) && isset($controls[0])
            ? $controls[0]['PREVIOUS_REGISTRE_ID'] ?? null
            : null;
        if ($fiscalOrder === 1) {
            $result['checks']['previous_fiscal_hash_link_valid'] = $storedPreviousHash === '';
            $result['checks']['previous_fiscal_record_control_link_valid'] =
                $storedPreviousId === null || $storedPreviousId === '';
        } elseif ($fiscalOrder > 1) {
            $previousStmt = $db->prepare(
                'SELECT ID, HASH_FACT FROM factura_registres WHERE FISCAL_ORDER = ? LIMIT 1'
            );
            $previousStmt->execute([$fiscalOrder - 1]);
            $previousRecord = $previousStmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($previousRecord)) {
                $actualPreviousHash = strtolower(trim((string) ($previousRecord['HASH_FACT'] ?? '')));
                $result['checks']['previous_fiscal_hash_link_valid'] =
                    preg_match('/^[0-9a-f]{64}$/D', $actualPreviousHash) === 1
                    && hash_equals($actualPreviousHash, $storedPreviousHash);
                $result['checks']['previous_fiscal_record_control_link_valid'] =
                    $storedPreviousId !== null
                    && (int) $storedPreviousId === (int) ($previousRecord['ID'] ?? 0);
            }
        }
    }

    if (is_array($record) && is_array($recordPayload)) {
        $snapshot = $recordPayload['fiscal_snapshot'] ?? null;
        $snapshotHash = strtolower(trim((string) (
            $recordPayload['fiscal_snapshot_sha256'] ?? ''
        )));
        $aeat = $recordPayload['aeat'] ?? null;
        $hashFact = strtolower(trim((string) ($record['HASH_FACT'] ?? '')));
        $previousHash = $record['HASH_FACT_ANT'] ?? null;

        $result['checks']['central_fiscal_snapshot_present'] = is_array($snapshot);
        $result['checks']['native_aeat_record_present'] = is_array($aeat)
            && (string) ($aeat['type'] ?? '') === 'RegistroAlta';
        $result['checks']['caller_native_aeat_fields_absent'] =
            !array_key_exists('aeat_fields', $recordPayload)
            && !array_key_exists('aeat_header', $recordPayload);
        $result['checks']['fiscal_snapshot_hash_valid'] = is_array($snapshot)
            && preg_match('/^[0-9a-f]{64}$/D', $snapshotHash) === 1
            && hash_equals(
                $snapshotHash,
                (new PayloadIdempotencyValidator())->calculateHash($snapshot)
            );
        $result['checks']['internal_fiscal_hash_valid'] =
            preg_match('/^[0-9a-f]{64}$/D', $hashFact) === 1
            && hash_equals(
                $hashFact,
                (new HashCalculator())->calculate(
                    $recordPayload,
                    $previousHash === null || $previousHash === ''
                        ? null
                        : (string) $previousHash
                )
            );
    } else {
        $result['checks']['central_fiscal_snapshot_present'] = false;
        $result['checks']['native_aeat_record_present'] = false;
        $result['checks']['caller_native_aeat_fields_absent'] = false;
        $result['checks']['fiscal_snapshot_hash_valid'] = false;
        $result['checks']['internal_fiscal_hash_valid'] = false;
    }

    if (is_array($recordPayload) && is_array($queuePayload)) {
        $payloadHasher = new PayloadIdempotencyValidator();
        $result['checks']['queue_payload_matches_immutable_record'] = hash_equals(
            $payloadHasher->calculateHash($recordPayload),
            $payloadHasher->calculateHash($queuePayload)
        );
    } else {
        $result['checks']['queue_payload_matches_immutable_record'] = false;
    }

    $result['checks']['verification_query_completed'] = true;
    $result['evidence'] = [
        'uuid_factura' => $uuidFactura,
        'num_visible' => is_array($invoice) ? ($invoice['NUM_VISIBLE'] ?? null) : null,
        'fiscal_order' => is_array($record) ? ($record['FISCAL_ORDER'] ?? null) : null,
        'hash_fact' => is_array($record) ? ($record['HASH_FACT'] ?? null) : null,
        'queue_status' => is_array($queue) ? ($queue['STATUS'] ?? null) : null,
        'queue_attempts' => is_array($queue) ? (int) ($queue['ATTEMPTS'] ?? 0) : null,
        'record_correlation_id' => is_array($controls)
            && isset($controls[0])
            ? ($controls[0]['CORRELATION_ID'] ?? null)
            : null,
        'commercial_operation_links' => $commercialLinks,
    ];
} catch (Throwable $exception) {
    $result['checks']['verification_query_completed'] = false;
    $result['diagnostic'] = [
        'exception_class' => get_class($exception),
    ];
}

finish($result);

function runJsonScript(array $command, string $cwd): array
{
    $pipes = [];
    $process = proc_open(
        $command,
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        $cwd,
        getenv(),
        ['bypass_shell' => true]
    );

    if (!is_resource($process)) {
        return [
            'exit_code' => 127,
            'json' => ['ok' => false, 'execution_failed' => true],
        ];
    }

    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    $json = json_decode(trim($stdout), true);
    if (!is_array($json)) {
        $json = ['ok' => false, 'invalid_json' => true];
        if (trim($stderr) !== '') {
            $json['stderr_present'] = true;
        }
    }

    return [
        'exit_code' => $exitCode,
        'json' => sanitizeEvidence($json),
    ];
}

function sanitizeEvidence(array $value): array
{
    $walk = static function ($item) use (&$walk) {
        if (!is_array($item)) {
            return $item;
        }

        $clean = [];
        foreach ($item as $key => $child) {
            $normalized = strtolower((string) $key);
            if (str_contains($normalized, 'secret')
                || str_contains($normalized, 'password')
                || str_contains($normalized, 'signature')
                || str_contains($normalized, 'raw_payload')
                || str_contains($normalized, 'billing')
                || str_contains($normalized, 'nif')
                || str_contains($normalized, 'email')
            ) {
                continue;
            }
            $clean[$key] = $walk($child);
        }

        return $clean;
    };

    return $walk($value);
}

function finish(array $result): never
{
    $failed = array_keys(array_filter(
        $result['checks'],
        static fn ($ok): bool => $ok !== true
    ));
    $result['ok'] = $failed === [];
    if ($failed !== []) {
        $result['failed'] = $failed;
    }

    output($result, $result['ok'] ? 0 : 1);
}

function output(array $result, int $exitCode): never
{
    echo json_encode(
        sanitizeEvidence($result),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;
    exit($exitCode);
}
