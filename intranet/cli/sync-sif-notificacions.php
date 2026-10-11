<?php
declare(strict_types=1);

/**
 * Execucio MANUAL o cron PHP CLI, mai per peticio web:
 * php intranet/cli/sync-sif-notificacions.php
 *
 * Fitxer stageable a la mateixa arrel de la intranet legacy on ja existeixen
 * ConnexioIntranet.php + SifInternalIncidentClient.php.
 * Fail-closed: no PROD, ni test ni PRE per defecte.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
if (!filter_var(getenv('INTRA_NOTIFICACIONS_SYNC_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    fwrite(STDERR, "ERROR: SIF notifications sync is disabled\n");
    exit(2);
}
$root = dirname(__DIR__);
chdir($root);
require_once $root . '/ConnexioIntranet.php';
require_once $root . '/SifInternalIncidentClient.php';
require_once $root . '/NotificationAudienceResolver.php';
require_once $root . '/SifIncidentSyncRunner.php';

$connection = null;
try {
    $expectedDb = trim((string) (getenv('INTRA_NOTIFICACIONS_EXPECTED_DB') ?: ''));
    if ($expectedDb !== 'intra_dev') {
        throw new RuntimeException('Only intra_dev is currently authorized for SIF notification sync');
    }

    $sourceEnv = strtolower(trim((string) (getenv('INTRA_NOTIFICACIONS_EXPECTED_SIF_ENV') ?: '')));
    if (!in_array($sourceEnv, ['dev', 'development'], true)) {
        throw new RuntimeException('Only development SIF source is currently authorized');
    }

    $url = trim((string) (getenv('SIF_INTERNAL_INCIDENTS_URL') ?: ''));
    $targetHost = strtolower(trim((string) (getenv('INTRA_NOTIFICACIONS_ALLOWED_SIF_HOST') ?: '')));
    $parts = parse_url($url);
    if ($targetHost === '' || !is_array($parts)
        || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || strtolower((string) ($parts['host'] ?? '')) !== $targetHost
        || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['fragment'])) {
        throw new RuntimeException('SIF endpoint host is not explicitly authorized');
    }

    $recipientRoles = NotificationAudienceResolver::parseRoleNames(
        (string) (getenv('INTRA_NOTIFICACIONS_SIF_ROLS') ?: '')
    );
    $signedRoleNames = NotificationAudienceResolver::parseRoleNames(
        (string) (getenv('SIF_INTERNAL_SYNC_ROLES') ?: '')
    );
    $signedActorId = trim((string) (getenv('SIF_INTERNAL_SYNC_ACTOR') ?: ''));
    if ($recipientRoles === [] || $signedRoleNames === [] || $signedActorId === '') {
        throw new RuntimeException('Recipient roles and SIF API identity must be explicitly configured');
    }

    $connection = new ConnexioIntranet();
    $connection->connectarBD();
    $db = $connection->connexio;
    if (!$db instanceof mysqli) {
        throw new RuntimeException('Missing intranet MySQLi connection');
    }
    $currentDb = (string) $db->query('SELECT DATABASE()')->fetch_row()[0];
    if (!hash_equals($expectedDb, $currentDb)) {
        throw new RuntimeException('Connected intranet database does not match DEV');
    }

    $recipients = NotificationAudienceResolver::usersWithRoles($db, $recipientRoles);
    $client = new SifInternalIncidentClient();
    $fetch = static function (int $afterId, int $limit) use ($client, $signedActorId, $signedRoleNames): array {
        $result = $client->request($signedActorId, $signedRoleNames, [
            'action' => 'sync_page',
            'after_id' => $afterId,
            'limit' => $limit,
        ]);
        if (($result['_http_status'] ?? 0) !== 200) {
            throw new RuntimeException('SIF signed incidents page request failed');
        }
        unset($result['_http_status']);
        return $result;
    };

    $result = SifIncidentSyncRunner::run($db, $fetch, $recipients, $sourceEnv);
    echo json_encode([
        'ok' => true,
        'pages' => $result['pages'],
        'projected' => $result['projected'],
        'last_id' => $result['last_id'],
        'recipient_count' => count($recipients),
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $error) {
    // No API tokens, SQL messages, recipient names, raw SIF payloads or fiscal data.
    fwrite(STDERR, "ERROR: SIF notification synchronization failed (see private application logs)\n");
    exit(1);
} finally {
    if ($connection instanceof ConnexioIntranet
        && $connection->connexio instanceof mysqli) {
        $connection->desconectarBD();
    }
}
