<?php
declare(strict_types=1);

/**
 * CLI DEV, never a web-accessible cron URL.
 * Requires the legacy runtime overlays in the same intranet installation.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
$root = dirname(__DIR__);
chdir($root);
require_once $root . '/ConnexioIntranet.php';
require_once $root . '/SifIncidentSyncApplication.php';
require_once $root . '/app/IntranetRuntimeEnvironment.php';

$connection = null;
$exitCode = 0;
try {
    IntranetRuntimeEnvironment::load();
    $connection = new ConnexioIntranet();
    $connection->connectarBD();
    if (!$connection->connexio instanceof mysqli) {
        throw new RuntimeException('Invalid intranet MySQLi connection');
    }
    $summary = SifIncidentSyncApplication::run($connection->connexio);
    echo json_encode([
        'ok' => true,
        'pages' => $summary['pages'],
        'projected' => $summary['projected'],
        'last_id' => $summary['last_id'],
        'recipient_count' => $summary['recipient_count'],
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: the DEV SIF notification synchronization failed.\n");
    $exitCode = 1;
} finally {
    if ($connection instanceof ConnexioIntranet
        && $connection->connexio instanceof mysqli) {
        $connection->desconectarBD();
    }
}
exit($exitCode);
