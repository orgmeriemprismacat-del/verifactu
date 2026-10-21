<?php
declare(strict_types=1);

require_once __DIR__ . '/SifIncidentNotificationBridge.php';

/**
 * Full-scan reversible: recorre totes les files per ID en ordre ascendent.
 * No assumeix que "list limit=20" sigui exhaustiu.
 *
 * @param callable(int,int):array<string,mixed> $fetchSignedPage
 *        Caller autentica la crida HTTP amb HMAC a l'API SIF.
 * @param null|callable(mysqli):void $afterLockPreflight
 *        Optional read-only check while holding the canonical sync lock.
 */
final class SifIncidentSyncRunner
{
    public static function run(
        mysqli $db,
        callable $fetchSignedPage,
        array $authorizedUserIds,
        string $expectedSourceEnvironment,
        int $pageSize = 50,
        int $maxPages = 10000,
        ?callable $afterLockPreflight = null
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
            // Validate origin mapping under this exact advisory lock, before
            // a single remote fetch or INTRANET projection; exceptions release
            // the lock through the pre-existing finally clause.
            if ($afterLockPreflight !== null) {
                $afterLockPreflight($db);
            }
            do {
                $response = $fetchSignedPage($after, $pageSize);
                self::validatePage($response, $after, $pageSize, $expectedSourceEnvironment);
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
    /**
     * Valida paginacio i entorn abans de qualsevol escrit al MySQL de la intranet.
     * Contracte pur, sense connexions a SIF ni a cap base de dades.
     */
    public static function validatePage(
        mixed $response,
        int $afterId,
        int $pageSize,
        string $expectedEnvironment
    ): void {
        if (!is_array($response) || ($response['ok'] ?? null) !== true
            || !is_bool($response['has_more'] ?? null)
            || !is_array($response['incidents'] ?? null)
            || !is_int($response['next_after_id'] ?? null)
            || !is_int($response['count'] ?? null)) {
            throw new DomainException('Invalid signed SIF synchronization response');
        }
        $expectedEnvironment = strtolower(trim($expectedEnvironment));
        $environment = strtolower(trim((string) ($response['source_environment'] ?? '')));
        $allowed = in_array($expectedEnvironment, ['dev','development'], true)
            ? ['dev','development']
            : (in_array($expectedEnvironment, ['pre','preproduction'], true)
                ? ['pre','preproduction'] : [$expectedEnvironment]);
        if (!in_array($environment, $allowed, true)) {
            throw new DomainException('SIF source environment mismatch');
        }

        $rows = $response['incidents'];
        $count = count($rows);
        if ($count !== $response['count'] || $count > $pageSize
            || ($response['has_more'] && $count === 0)) {
            throw new DomainException('SIF sync page count and pagination are inconsistent');
        }
        $last = $afterId;
        foreach ($rows as $row) {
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
        if ($response['next_after_id'] !== $last) {
            throw new DomainException('SIF sync cursor did not match page');
        }

        // Fail the entire page on legacy NULL UUID, confidential unexpected
        // fields or invalid status/version before any rows are imported.
        SifIncidentNotificationBridge::normalizeAuthorizedPage($response);
    }

}
