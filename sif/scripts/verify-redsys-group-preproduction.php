<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$baseDir = dirname(__DIR__);
$config = require $baseDir . '/config/sif.php';
$environment = (string) ($config['env'] ?? 'local');
$args = array_slice($argv, 1);
$execute = in_array('--execute', $args, true);
$syncLegacy = in_array('--sync-legacy', $args, true);
$dsOrder = '';

foreach ($args as $arg) {
    $arg = trim((string) $arg);
    if ($arg === '' || str_starts_with($arg, '--')) {
        continue;
    }
    $dsOrder = $arg;
    break;
}

$result = [
    'ok' => false,
    'scope' => 'uc-redsys-group-preproduction-verification',
    'environment' => $environment,
    'executed_at' => (new DateTimeImmutable('now'))->format(DATE_ATOM),
    'mode' => $execute ? 'execute' : 'dry-run',
    'sync_legacy_requested' => $syncLegacy,
    'checks' => [],
];

if (!in_array($environment, ['test', 'preproduction'], true)) {
    $result['checks']['environment_is_test_or_preproduction'] = false;
    $result['failed'] = ['environment_is_test_or_preproduction'];
    output($result, 1);
}
$result['checks']['environment_is_test_or_preproduction'] = true;

$preflight = runJsonScript(
    [PHP_BINARY, $baseDir . '/scripts/preflight-redsys-group.php'],
    $baseDir
);
$result['preflight'] = $preflight['json'];
$result['checks']['preflight_exit_zero'] = $preflight['exit_code'] === 0;
$result['checks']['preflight_ok'] = ($preflight['json']['ok'] ?? false) === true;

if ($dsOrder === '') {
    $result['checks']['ds_order_provided'] = false;
    $result['usage'] =
        'php sif/scripts/verify-redsys-group-preproduction.php DS_ORDER [--execute] [--sync-legacy]';
    finish($result);
}
$result['checks']['ds_order_provided'] = true;
$result['ds_order'] = $dsOrder;

try {
    $db = ConnectionFactory::make($config);
    $intent = one(
        $db,
        'SELECT UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
                EXPECTED_AMOUNT, STATUS, SNAPSHOT_JSON
         FROM redsys_payment_intent
         WHERE DS_ORDER = ?',
        [$dsOrder]
    );
    $notification = one(
        $db,
        'SELECT ID, IDPAG, IMPORT, STATUS, SIGNATURE_VALID
         FROM redsys_notifications
         WHERE DS_ORDER = ?',
        [$dsOrder]
    );

    $snapshot = null;
    if ($intent !== null) {
        $decoded = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (is_array($decoded)) {
            $snapshot = $decoded;
        }
    }

    $uuidOperation = is_array($snapshot)
        ? trim((string) ($snapshot['operation']['uuid'] ?? ''))
        : '';
    $snapshotTotal = is_array($snapshot)
        ? money($snapshot['payment']['total'] ?? null)
        : null;
    $snapshotPaidBefore = is_array($snapshot)
        ? money($snapshot['payment']['paid_before'] ?? null)
        : null;
    $snapshotPendingBefore = is_array($snapshot)
        ? money($snapshot['payment']['pending_before'] ?? null)
        : null;

    $result['checks']['intent_group_present'] = $intent !== null
        && strtoupper((string) ($intent['SOURCE_TYPE'] ?? '')) === 'GRUP'
        && trim((string) ($intent['UUID_INTENT'] ?? '')) !== ''
        && trim((string) ($intent['SOURCE_ID'] ?? '')) !== '';
    $result['checks']['intent_snapshot_has_group_operation'] =
        $uuidOperation !== ''
        && $snapshotTotal !== null
        && $snapshotPaidBefore !== null
        && $snapshotPendingBefore !== null;
    $result['checks']['notification_validated'] = $notification !== null
        && (string) ($notification['STATUS'] ?? '') === 'VALIDATED'
        && (int) ($notification['SIGNATURE_VALID'] ?? 0) === 1;
    $result['checks']['intent_notification_identity_match'] =
        $intent !== null
        && $notification !== null
        && (int) ($intent['IDPAG'] ?? 0) > 0
        && (int) ($intent['IDPAG'] ?? 0) === (int) ($notification['IDPAG'] ?? -1)
        && money($intent['EXPECTED_AMOUNT'] ?? null) === money($notification['IMPORT'] ?? null);

    $operation = $uuidOperation === '' ? null : one(
        $db,
        'SELECT UUID_OPERATION, UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, NET_AMOUNT
         FROM commercial_operation
         WHERE UUID_OPERATION = ?',
        [$uuidOperation]
    );
    $idpag = (int) ($intent['IDPAG'] ?? 0);
    $result['checks']['commercial_invoice_operation_staged'] =
        $operation !== null
        && (string) ($operation['SOURCE_TYPE'] ?? '') === 'GRUP_INVOICE'
        && (string) ($operation['SOURCE_ID'] ?? '') === 'IDPAG:' . $idpag
        && money($operation['NET_AMOUNT'] ?? null) === $snapshotTotal;

    $commercialLineCount = $uuidOperation === '' ? 0 : scalarInt(
        $db,
        'SELECT COUNT(*) FROM commercial_operation_line WHERE UUID_OPERATION = ?',
        [$uuidOperation]
    );
    $result['checks']['commercial_lines_staged'] = $commercialLineCount > 0;
    $result['commercial_line_count'] = $commercialLineCount;
    $result['uuid_operation'] = $uuidOperation;
    $result['snapshot_total'] = $snapshotTotal;
    $result['snapshot_paid_before'] = $snapshotPaidBefore;
    $result['snapshot_pending_before'] = $snapshotPendingBefore;

    if ($execute) {
        $command = [PHP_BINARY, $baseDir . '/scripts/process-redsys-group.php', $dsOrder];
        if ($syncLegacy) {
            $command[] = '--sync-legacy';
        }

        $process = runJsonScript($command, $baseDir);
        $result['process'] = sanitize($process['json']);
        $result['checks']['process_exit_zero'] = $process['exit_code'] === 0;
        $result['checks']['process_ok'] = ($process['json']['ok'] ?? false) === true;

        $uuidFactura = trim((string) ($process['json']['uuid_factura'] ?? ''));
        $uuidPayment = trim((string) ($process['json']['uuid_payment'] ?? ''));
        $result['checks']['process_has_invoice_identity'] = $uuidFactura !== ''
            && trim((string) ($process['json']['num_visible'] ?? '')) !== '';
        $result['checks']['process_has_payment_identity'] = $uuidPayment !== '';

        $operationAfter = $uuidOperation === '' ? null : one(
            $db,
            'SELECT UUID_FACTURA, NET_AMOUNT FROM commercial_operation WHERE UUID_OPERATION = ?',
            [$uuidOperation]
        );
        $result['checks']['operation_linked_to_single_invoice'] =
            $operationAfter !== null
            && $uuidFactura !== ''
            && (string) ($operationAfter['UUID_FACTURA'] ?? '') === $uuidFactura
            && money($operationAfter['NET_AMOUNT'] ?? null) === $snapshotTotal;

        $invoice = $uuidFactura === '' ? null : one(
            $db,
            'SELECT TOTAL, ESTAT_FACTURA, ESTAT_COBRAMENT, SOURCE_CHANNEL
             FROM factura WHERE UUID_FACTURA = ?',
            [$uuidFactura]
        );
        $paymentStatus = strtoupper((string) ($invoice['ESTAT_COBRAMENT'] ?? ''));
        $result['checks']['invoice_represents_full_group_obligation'] =
            $invoice !== null
            && (string) ($invoice['ESTAT_FACTURA'] ?? '') === 'ISSUED'
            && in_array($paymentStatus, ['PENDING', 'PARTIAL', 'PAID'], true)
            && (string) ($invoice['SOURCE_CHANNEL'] ?? '') === 'REDSYS'
            && money($invoice['TOTAL'] ?? null) === $snapshotTotal;

        $linkEvidence = ($uuidOperation === '' || $uuidFactura === '')
            ? null
            : one(
                $db,
                'SELECT COUNT(*) AS CNT,
                        COUNT(DISTINCT oil.UUID_LINE) AS DISTINCT_LINES,
                        COALESCE(SUM(oil.LINKED_AMOUNT), 0) AS TOTAL
                 FROM operation_line_invoice_link oil
                 INNER JOIN commercial_operation_line col ON col.UUID_LINE = oil.UUID_LINE
                 INNER JOIN factura_linia fl ON fl.ID = oil.FACTURA_LINE_ID
                 WHERE col.UUID_OPERATION = ? AND fl.UUID_FACTURA = ?',
                [$uuidOperation, $uuidFactura]
            );
        $result['checks']['commercial_lines_materialised'] =
            $commercialLineCount > 0
            && (int) ($linkEvidence['CNT'] ?? 0) === $commercialLineCount
            && (int) ($linkEvidence['DISTINCT_LINES'] ?? 0) === $commercialLineCount
            && money($linkEvidence['TOTAL'] ?? null) === money($invoice['TOTAL'] ?? null);

        $payment = $uuidPayment === '' ? null : one(
            $db,
            'SELECT IMPORT, METODE, ESTAT, DS_ORDER
             FROM payment_transaction WHERE UUID_PAYMENT = ?',
            [$uuidPayment]
        );
        $result['checks']['current_redsys_charge_matches_intent'] =
            $payment !== null
            && (string) ($payment['METODE'] ?? '') === 'REDSYS'
            && (string) ($payment['ESTAT'] ?? '') === 'CONFIRMED'
            && (string) ($payment['DS_ORDER'] ?? '') === $dsOrder
            && money($payment['IMPORT'] ?? null) === money($intent['EXPECTED_AMOUNT'] ?? null);

        $result['checks']['group_operation_has_one_invoice'] =
            $operationAfter !== null
            && trim((string) ($operationAfter['UUID_FACTURA'] ?? '')) !== '';

        if ($syncLegacy) {
            $result['checks']['legacy_sync_executed'] =
                ($process['json']['legacy_sync_executed'] ?? false) === true;
        }
    }
} catch (Throwable $exception) {
    $result['checks']['database_verification'] = false;
    $result['error'] = $exception->getMessage();
}

finish($result);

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
        sanitize($result),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;
    exit($exitCode);
}

function runJsonScript(array $command, string $cwd): array
{
    $pipes = [];
    $process = proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $cwd,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        return [
            'exit_code' => 1,
            'json' => ['ok' => false, 'error' => 'Could not start verification command'],
        ];
    }

    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    $json = json_decode($stdout, true);
    if (!is_array($json)) {
        $json = [
            'ok' => false,
            'stdout_present' => trim($stdout) !== '',
            'stderr_present' => trim($stderr) !== '',
        ];
    }

    return ['exit_code' => $exitCode, 'json' => $json];
}

function one(\PDO $db, string $sql, array $params): ?array
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(\PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function scalarInt(\PDO $db, string $sql, array $params): int
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function money(mixed $value): ?string
{
    if (!is_numeric($value)) {
        return null;
    }
    return number_format((float) $value, 2, '.', '');
}

function sanitize(array $value): array
{
    $forbidden = [
        'secret', 'password', 'signature', 'merchant_key',
        'certificate_password', 'raw_payload', 'raw_payload_json', 'snapshot_json',
    ];

    $walk = static function ($item) use (&$walk, $forbidden) {
        if (!is_array($item)) {
            return $item;
        }
        $clean = [];
        foreach ($item as $key => $entry) {
            if (in_array(strtolower((string) $key), $forbidden, true)) {
                continue;
            }
            $clean[$key] = $walk($entry);
        }
        return $clean;
    };

    return $walk($value);
}
