<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
try {
    require_once $root . '/app/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV') !== 'development' || getenv('INTRA_ERROR_NOTIFICATIONS_SYNC_ENABLED') !== '1'
        || getenv('INTRA_NOTIFICACIONS_EXPECTED_DB') !== 'intra_dev') throw new RuntimeException('ERROR_SYNC_DISABLED');
    require_once $root . '/app/ConnexioIntranet.php';
    require_once $root . '/app/IntranetErrorNotificationProducer.php';
    require_once $root . '/app/ApplicationErrorNotificationImporter.php';
    require_once $root . '/app/WebErrorNotificationClient.php';
    $connection = new ConnexioIntranet();
    $connection->connectarBD();
    $db = $connection->connexio;
    if (!$db instanceof mysqli) throw new RuntimeException('ERROR_SYNC_DATABASE_UNAVAILABLE');
    $result = $db->query('SELECT DATABASE()');
    $database = $result->fetch_row()[0] ?? null; $result->free();
    if ($database !== 'intra_dev') throw new RuntimeException('ERROR_SYNC_WRONG_DATABASE');
    // Resolve once from current apartats roles before any publication/cursor move.
    $recipients = NotificationAudienceResolver::usersAllowedByApartat($db);
    $directory = ApplicationErrorNotificationJournal::directory($root);
    $summaries = [];
    foreach (['INTRANET','WEB'] as $origin) {
        if ($origin === 'WEB' && getenv('INTRA_ERROR_NOTIFICATIONS_WEB_SYNC_ENABLED') !== '1') continue;
        $fetch = $origin === 'WEB' ? WebErrorNotificationClient::fetch(...)
            : static fn(array $cursor): array => ApplicationErrorNotificationJournal::page($root, $cursor['stream'], $cursor['offset']);
        $summaries[$origin] = ApplicationErrorNotificationImporter::run($directory, $origin, $fetch,
            static fn(array $event): int => IntranetErrorNotificationProducer::publishKnownError($db,
                $origin, $event['event_id'], $event['code'], $event['severity'], $event['occurred_at'], $recipients));
    }
    echo json_encode(['ok' => true, 'sources' => $summaries], JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, "ERROR: application notification synchronization failed; cursors retain uncommitted events.\n");
    exit(1);
} finally {
    if (isset($connection) && $connection->connexio instanceof mysqli) $connection->desconectarBD();
}
