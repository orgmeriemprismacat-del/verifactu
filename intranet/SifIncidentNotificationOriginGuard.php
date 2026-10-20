<?php
declare(strict_types=1);

/**
 * Read-only preflight for the existing UUID-keyed SIF incident notification writer.
 * This never migrates historical identities or approves activation of a writer.
 */
final class SifIncidentNotificationOriginGuard
{
    private const MAX_ROWS = 1000;
    private const UUID = '/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D';

    /**
     * @param array<int,mixed> $rows Minimal SELECT projection: ID_EVENT_ORIGEN, UUID_INCIDENCIA_SIF.
     * @return array<string,mixed> Privacy-safe counts and reason codes; no identifiers.
     */
    public static function inspect(array $rows, bool $truncated = false): array
    {
        $problems = [];
        $uuidOrigins = 0;
        $numericOrigins = 0;
        $seenOrigins = [];
        $seenUuid = [];

        if ($truncated || count($rows) > self::MAX_ROWS) {
            $problems['TOO_MANY_OR_UNBOUNDED_ROWS'] = true;
        }
        foreach ($rows as $row) {
            if (!is_array($row) || array_diff_key($row, [
                'ID_EVENT_ORIGEN' => true, 'UUID_INCIDENCIA_SIF' => true,
            ]) !== []) {
                $problems['UNRECOGNIZED_ROW'] = true;
                continue;
            }
            $origin = $row['ID_EVENT_ORIGEN'] ?? null;
            $uuid = $row['UUID_INCIDENCIA_SIF'] ?? null;
            if (!is_string($origin) || $origin === '' || strlen($origin) > 140) {
                $problems['INVALID_ORIGIN'] = true;
                continue;
            }
            if (isset($seenOrigins[$origin])) {
                $problems['DUPLICATE_ORIGIN'] = true;
            }
            $seenOrigins[$origin] = true;

            if (preg_match('/^INCIDENT:[1-9][0-9]*$/D', $origin) === 1) {
                ++$numericOrigins;
                $problems['LEGACY_NUMERIC_ORIGIN'] = true;
            } elseif (preg_match(self::UUID, $origin) === 1) {
                ++$uuidOrigins;
            } else {
                $problems['UNKNOWN_ORIGIN_FORMAT'] = true;
            }

            if (!is_string($uuid) || preg_match(self::UUID, $uuid) !== 1) {
                $problems['MISSING_OR_INVALID_UUID'] = true;
                continue;
            }
            if (isset($seenUuid[$uuid])) {
                $problems['DUPLICATE_UUID'] = true;
            }
            $seenUuid[$uuid] = true;
            if ($origin !== $uuid) {
                $problems['ORIGIN_UUID_MISMATCH'] = true;
            }
        }
        return [
            'identity_compatible' => $problems === [],
            'review_required' => $problems !== [],
            'scanned' => count($rows),
            'uuid_origins' => $uuidOrigins,
            'numeric_origins' => $numericOrigins,
            'reason_codes' => array_keys($problems),
            'activation_authorized' => false,
        ];
    }

    /**
     * Inspect BOTH persisted category values: the canonical NotificacionsService
     * uses SIF_INCIDENCIA, while the alternative #597 projection uses
     * SIF_INCIDENT. Excluding either one would permit mixed-origin duplication.
     * Fail closed before the canonical sync runner can write any rows.
     */
    public static function assertCompatible(mysqli $db): void
    {
        $result = $db->query(
            "SELECT ID_EVENT_ORIGEN, UUID_INCIDENCIA_SIF
             FROM notificacions
             WHERE ORIGEN_SISTEMA = 'SIF'
               AND CATEGORIA IN ('SIF_INCIDENCIA', 'SIF_INCIDENT')
             ORDER BY ID ASC LIMIT 1001"
        );
        if ($result === false) {
            throw new RuntimeException('Incident projection identity inspection unavailable');
        }
        $rows = [];
        try {
            while (($row = $result->fetch_assoc()) !== null) {
                $rows[] = $row;
                if (count($rows) > self::MAX_ROWS) break;
            }
        } finally {
            $result->free();
        }
        $report = self::inspect($rows, count($rows) > self::MAX_ROWS);
        if (!$report['identity_compatible']) {
            throw new RuntimeException('SIF incident projection origins require reconciliation before synchronization');
        }
    }
}
