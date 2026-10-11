<?php
declare(strict_types=1);

require_once __DIR__ . '/SifIncidentNotificationBridge.php';

/**
 * Full-scan reversible: recorre totes les files per ID en ordre ascendent.
 * No assumeix que "list limit=20" sigui exhaustiu.
 *
 * @param callable(int,int):array<string,mixed> $fetchSignedPage
 *        Caller autentica la crida HTTP amb HMAC a l'API SIF.
 */
final class SifIncidentSyncRunner
{
    public static function run(
        mysqli $db,
        callable $fetchSignedPage,
        array $authorizedUserIds,
        string $expectedSourceEnvironment,
        int $pageSize = 50,
        int $maxPages = 10000
    ): array {
        $expectedSourceEnvironment = strtolower(trim($expectedSourceEnvironment));
        if (!in_array($expectedSourceEnvironment, ['dev', 'development', 'test', 'pre', 'preproduction', 'production'], true)) {
            throw new DomainException('Unknown expected SIF source environment');
        }
        if ($authorizedUserIds === []) {
            throw new DomainException('Missing authorized recipients');
        }
        if ($pageSize < 1 || $pageSize > 100 || $maxPages < 1 || $maxPages > 10000) {
            throw new DomainException('Invalid SIF sync limits');
        }
        if (!$db->set_charset('utf8mb4')) {
            throw new RuntimeException('Cannot select UTF-8 for SIF sync');
        }

        // MySQL advisory lock scoped to connection; no sync in parallel.
        $stmt = $db->prepare("SELECT GET_LOCK('prisma_intra_sif_notificacions_v1', 0)");
        $stmt->execute();
        $stmt->bind_result($locked);
        $success = $stmt->fetch() && (int) $locked === 1;
        $stmt->close();
        if (!$success) {
            throw new RuntimeException('SIF notifications sync lock is unavailable');
        }

        $after = 0;
        $pages = 0;
        $processed = 0;
        try {
            do {
                $response = $fetchSignedPage($after, $pageSize);
                if (!is_array($response) || ($response['ok'] ?? null) !== true
                    || !array_key_exists('has_more', $response)
                    || !is_bool($response['has_more'])
                    || !is_array($response['incidents'] ?? null)
                    || !is_int($response['next_after_id'] ?? null)) {
                    throw new DomainException('Invalid signed SIF synchronization response');
                }

                $sourceEnvironment = strtolower(trim((string) ($response['source_environment'] ?? '')));
                $expected = in_array($expectedSourceEnvironment, ['dev', 'development'], true)
                    ? ['dev', 'development'] : (in_array($expectedSourceEnvironment, ['pre', 'preproduction'], true)
                        ? ['pre', 'preproduction'] : [$expectedSourceEnvironment]);
                if (!in_array($sourceEnvironment, $expected, true)) {
                    throw new DomainException('SIF source environment mismatch');
                }

                $incidents = $response['incidents'];
                $count = count($incidents);
                if ($count > $pageSize || ($response['has_more'] && $count === 0)) {
                    throw new DomainException('SIF synchronization page exceeds bounds');
                }

                // No side effects before validation of identifiers and order.
                $last = $after;
                foreach ($incidents as $row) {
                    $rowId = is_array($row)
                        ? filter_var($row['ID'] ?? null, FILTER_VALIDATE_INT, [
                            'options' => ['min_range' => 1],
                        ])
                        : false;
                    if ($rowId === false || $rowId <= $last) {
                        throw new DomainException('Unordered or repeated SIF incident ID');
                    }
                    $last = (int) $rowId;
                }

                if (($count > 0 && $response['next_after_id'] !== $last)
                    || ($count === 0 && $response['next_after_id'] !== $after)) {
                    throw new DomainException('SIF synchronization cursor did not match page');
                }
                $result = SifIncidentNotificationBridge::projectAuthorizedPage(
                    $db, $response, $authorizedUserIds
                );
                $processed += (int) $result['projected'];
                $pages++;
                $after = $response['next_after_id'];
                $more = $response['has_more'];
                if ($more && $pages >= $maxPages) {
                    throw new RuntimeException('SIF synchronization page cap reached');
                }
            } while ($more);

            return [
                'ok' => true,
                'complete' => true,
                'pages' => $pages,
                'projected' => $processed,
                'last_id' => $after,
            ];
        } finally {
            $release = $db->query("SELECT RELEASE_LOCK('prisma_intra_sif_notificacions_v1')");
            if ($release !== false) {
                $release->close();
            }
        }
    }
}
