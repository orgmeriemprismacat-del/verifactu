<?php
declare(strict_types=1);

/**
 * CLI-only DEV sync worker for internal SIF incident notifications.
 *
 * Run from a trusted host with configured HMAC secrets and access only to the
 * intended INTRANET database. Never publish this as a web/GET endpoint.
 * A full keyset pass starts at 0 every run: it catches resolution/reopen changes
 * even when they do not create a sif_incident_action record.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Source #597 alternate writer quarantined during consolidation.
// Canonical candidate uses sync_page; reconciliation remains at issue #819.
// This unconditional barrier precedes all dependencies, DB and HMAC access.
fwrite(STDERR, "Alternate incident projection is disabled; see issue #819.\n");
exit(2);

require dirname(__DIR__) . '/SifInternalApiClient.php';
require dirname(__DIR__) . '/SifIncidentNotificationProjection.php';

try {
    $dsn = trim((string) (getenv('INTRA_NOTIFICATION_DB_DSN') ?: ''));
    $dbUser = (string) (getenv('INTRA_NOTIFICATION_DB_USER') ?: '');
    $dbPass = (string) (getenv('INTRA_NOTIFICATION_DB_PASSWORD') ?: '');
    $actor = trim((string) (getenv('SIF_NOTIFICATION_SYNC_ACTOR_ID') ?: ''));
    $actorRoles = array_values(array_filter(array_map(
        'trim',
        explode(',', (string) (getenv('SIF_NOTIFICATION_SYNC_ACTOR_ROLES') ?: ''))
    )));
    $recipientRoleIds = array_values(array_filter(array_map(
        'trim',
        explode(',', (string) (getenv('INTRA_NOTIFICATION_RECIPIENT_ROLE_IDS') ?: ''))
    )));
    if ($dsn === '' || $actor === '' || $actorRoles === [] || $recipientRoleIds === []) {
        throw new RuntimeException('Incident notification sync configuration incomplete');
    }

    $db = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        throw new RuntimeException('MySQL is required for the notification inbox');
    }

    // Single-writer protection: concurrent full snapshots could otherwise
    // overwrite a more recent incident state with an older page.
    $lockStatement = $db->query("SELECT GET_LOCK('prisma_intra_sif_notif_sync_v1', 0)");
    if ((int) $lockStatement->fetchColumn() !== 1) {
        throw new RuntimeException('Incident notification sync already running');
    }

    // Do not silently duplicate previously projected UUID-keyed incidents.
    // The migration from UUID-origin to stable numeric origin requires an
    // explicit id-mapping review if older SIF_INCIDENT rows exist.
    $legacyProjected = (int) $db->query(
        "SELECT COUNT(*) FROM notificacions
         WHERE ORIGEN_SISTEMA = 'SIF'
           AND CATEGORIA = 'SIF_INCIDENT'
           AND ID_EVENT_ORIGEN NOT LIKE 'INCIDENT:%'"
    )->fetchColumn();
    if ($legacyProjected > 0) {
        throw new RuntimeException('Legacy incident projection origin mapping requires review');
    }

    $projector = new SifIncidentNotificationProjection($db, $recipientRoleIds);
    $api = new SifInternalApiClient();
    $afterId = 0;
    $totals = ['pages' => 0, 'processed' => 0, 'skipped' => 0, 'assigned' => 0];

    do {
        $page = $api->incidentNotificationProjectionPage($actor, $actorRoles, $afterId, 100);
        if ((int) ($page['_http_status'] ?? 0) !== 200
            || ($page['ok'] ?? false) !== true
            || !is_bool($page['has_more'] ?? null)
            || !is_int($page['next_after_id'] ?? null)
            || ($page['next_after_id'] ?? 0) < $afterId
        ) {
            throw new RuntimeException('SIF incident sync response invalid');
        }
        $result = $projector->applyPage($page);
        foreach ($result as $name => $value) {
            $totals[$name] += $value;
        }
        ++$totals['pages'];
        if ($totals['pages'] > 10000) {
            throw new RuntimeException('Incident sync page safety limit exceeded');
        }
        $newCursor = $page['next_after_id'];
        if ($page['has_more'] && $newCursor <= $afterId) {
            throw new RuntimeException('SIF incident pagination did not advance');
        }
        $afterId = $newCursor;
    } while ($page['has_more']);

    echo json_encode(['ok' => true] + $totals, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $e) {
    // Never expose secrets, request payloads, incident details or DB connection.
    fwrite(STDERR, "SIF notification sync failed; inspect protected application logs.\n");
    exit(1);
}
