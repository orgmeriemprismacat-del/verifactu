<?php
declare(strict_types=1);

/**
 * UC-081 / issue #819: strictly read-only, private development CLI.
 * Inspect the historical incident notification identities before any cutover.
 * Does NOT run SifIncidentSyncRunner, alter data, or authorize a writer.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$environment = (string) (getenv('SIF_ENV') ?: '');
$report = [
    'ok' => false,
    'scope' => 'uc081-notification-origin-inventory',
    'read_only' => true,
    'environment' => $environment,
    'status' => 'ENVIRONMENT_BLOCKED',
    'error_code' => 'UC081_ORIGIN_PREFLIGHT_ENVIRONMENT_BLOCKED',
    'activation_authorized' => false,
    'production_authorized' => false,
];
if ($environment !== 'development') {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(2);
}

$connection = null;
try {
    if (!extension_loaded('mysqli')) {
        throw new RuntimeException('MySQLi is unavailable');
    }
    // Use only the canonical SELECT-only INTRANET identity reader, forced to
    // SIF_ENV=development and the exact intra_dev schema by its own gates.
    require_once dirname(__DIR__) . '/ConnexioIntranet.php';
    require_once dirname(__DIR__) . '/SifIncidentNotificationOriginGuard.php';
    $connection = new ConnexioIntranet();
    $connection->connectarBD();

    $stmt = $connection->prepare(
        'SELECT ID_EVENT_ORIGEN, UUID_INCIDENCIA_SIF FROM notificacions '
        . 'WHERE ORIGEN_SISTEMA = ? AND CATEGORIA IN (?, ?) '
        . 'ORDER BY ID ASC LIMIT 1001'
    );
    $source = 'SIF';
    $canonical = 'SIF_INCIDENCIA';
    $alternate = 'SIF_INCIDENT';
    $stmt->bind_param('sss', $source, $canonical, $alternate);
    if ($stmt->execute() !== true) {
        throw new RuntimeException('Incident notification inventory query failed');
    }
    $stmt->bind_result($eventOrigin, $incidentUuid);
    $rows = [];
    while ($stmt->fetch() === true) {
        $rows[] = [
            'ID_EVENT_ORIGEN' => $eventOrigin,
            'UUID_INCIDENCIA_SIF' => $incidentUuid,
        ];
        if (count($rows) > 1000) {
            break;
        }
    }
    $connection->closeStmt();

    $inventory = SifIncidentNotificationOriginGuard::inspect($rows, count($rows) > 1000);
    $report = array_merge($report, $inventory);
    $report['ok'] = true; // Only the inventory query succeeded, NOT an activation.
    $report['status'] = $inventory['review_required']
        ? 'REVIEW_REQUIRED'
        : 'INVENTORY_COMPATIBLE_PENDING_APPROVAL';
    unset($report['error_code']);
} catch (Throwable) {
    // Never expose origin values, SQL errors, table paths, host, credentials
    // or historical notification content in stdout/stderr.
    $report['status'] = 'QUERY_FAILED';
    $report['error_code'] = 'UC081_ORIGIN_PREFLIGHT_READ_FAILED';
} finally {
    if ($connection instanceof ConnexioIntranet) {
        try {
            $connection->desconectarBD();
        } catch (Throwable) {
            // Do not leak SQL/connection details or override the result.
        }
    }
}

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit(($report['ok'] ?? false) === true && ($report['review_required'] ?? true) === false ? 0 : 2);
