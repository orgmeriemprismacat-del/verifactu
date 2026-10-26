<?php
declare(strict_types=1);

require_once __DIR__ . '/NotificationAudienceResolver.php';
require_once __DIR__ . '/SifIncidentSyncRunner.php';
require_once __DIR__ . '/SifIncidentNotificationOriginGuard.php';

/**
 * Bootstrap compartit entre execucio CLI i peticio administrativa dev.
 * Totes les garanties de BD/entorn/host/rols es fan abans de la primera escriptura.
 * Cap secret no s'inclou en el repositori.
 */
final class SifIncidentSyncApplication
{
    public static function run(mysqli $db): array
    {
        if (!filter_var(getenv('INTRA_NOTIFICACIONS_SYNC_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('SIF notification synchronization is disabled');
        }
        $expectedDb = trim((string) (getenv('INTRA_NOTIFICACIONS_EXPECTED_DB') ?: ''));
        if ($expectedDb !== 'intra_dev') {
            throw new RuntimeException('SIF notification synchronization is authorized only in intra_dev');
        }
        $result = $db->query('SELECT DATABASE()');
        if ($result === false) {
            throw new RuntimeException('Cannot determine intranet database');
        }
        $row = $result->fetch_row();
        $result->free();
        $dbName = (string) ($row[0] ?? '');
        if ($dbName !== $expectedDb) {
            throw new RuntimeException('Connected intranet database is not the approved DEV target');
        }
        $sourceEnv = strtolower(trim((string) (getenv('INTRA_NOTIFICACIONS_EXPECTED_SIF_ENV') ?: '')));
        if (!in_array($sourceEnv, ['dev','development'], true)) {
            throw new RuntimeException('Only SIF development environment is enabled');
        }

        $url = trim((string) (getenv('SIF_INTERNAL_INCIDENTS_URL') ?: ''));
        $host = strtolower(trim((string) (getenv('INTRA_NOTIFICACIONS_ALLOWED_SIF_HOST') ?: '')));
        $signedPath = trim((string) (
            getenv('SIF_INTERNAL_INCIDENT_SIGNED_PATH') ?: '/api/incidents/manage.php'
        ));
        $parts = parse_url($url);
        if ($host === '' || !is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== $host
            || (string) ($parts['path'] ?? '') !== $signedPath
            // An explicit port could silently route the signed request to
            // an unintended service despite an exact HTTPS host/path match.
            || isset($parts['port'])
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['fragment']) || isset($parts['query'])) {
            throw new RuntimeException('Unapproved SIF notification synchronization endpoint');
        }

        $audienceRoles = NotificationAudienceResolver::parseRoleNames(
            (string) (getenv('INTRA_NOTIFICACIONS_SIF_ROLS') ?: '')
        );
        $signedRoles = NotificationAudienceResolver::parseRoleNames(
            (string) (getenv('SIF_INTERNAL_SYNC_ROLES') ?: '')
        );
        $actorId = trim((string) (getenv('SIF_INTERNAL_SYNC_ACTOR') ?: ''));
        if ($audienceRoles === [] || $signedRoles === []
            || $actorId === '' || strlen($actorId) > 120) {
            throw new RuntimeException('Missing configured SIF sync actor or recipient audience');
        }
        $recipients = NotificationAudienceResolver::usersWithRoles($db, $audienceRoles);

        // Runtime legacy component already present in intranet actual, not in this overlay.
        $clientPath = __DIR__ . '/SifInternalApiClient.php';
        if (!is_file($clientPath)) {
            throw new RuntimeException('SIF signed client missing from intranet runtime');
        }
        require_once $clientPath;
        $client = new SifInternalApiClient();
        $fetch = static function (int $afterId, int $limit) use ($client, $actorId, $signedRoles): array {
            $response = $client->incidentSyncPage($actorId, $signedRoles, $afterId, $limit);
            if (($response['_http_status'] ?? null) !== 200) {
                throw new RuntimeException('SIF sync page request failed');
            }
            unset($response['_http_status']);
            return $response;
        };

        // Issue #819: inspect the UUID/numeric origin mapping while holding
        // the runner's advisory lock, before the first projection. A conflict
        // fails closed, never migrates data or enables a production writer.
        $summary = SifIncidentSyncRunner::run(
            $db,
            $fetch,
            $recipients,
            $sourceEnv,
            afterLockPreflight: static function (mysqli $lockedDb): void {
                SifIncidentNotificationOriginGuard::assertCompatible($lockedDb);
            }
        );
        $summary['recipient_count'] = count($recipients);
        return $summary;
    }
}
