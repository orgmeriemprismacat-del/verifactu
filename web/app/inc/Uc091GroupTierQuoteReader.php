<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc091GroupTierQuotePolicy.php');

/**
 * Read-only UC-091 adapter for the authoritative WEB tariff tables.
 *
 * This is NOT an enrollment or payment gate by itself: the caller must count
 * eligible members server-side, establish transactional consistency, preserve
 * the accepted quote and revalidate it before an immutable Redsys intent.
 */
final class Uc091GroupTierQuoteReader
{
    public static function preview(
        mysqli $db,
        string $courseCode,
        int $year,
        string $month,
        int $serverMemberCount,
        bool $lockTariffs = false
    ): array {
        // MES is an academic edition code, not necessarily a calendar
        // month. Mirror UC-118::assertSelectedEdition (1-2 ASCII
        // alphanumeric characters); do not coerce it to an integer.
        if (!preg_match('/^[A-Za-z0-9_-]{1,10}$/D', $courseCode)
            || $year < 2000 || $year > 2199
            || !preg_match('/^[A-Za-z0-9]{1,2}$/D', $month)
            || $serverMemberCount < 3 || $serverMemberCount > 2000
        ) {
            throw new InvalidArgumentException('Invalid UC-091 course or group scope');
        }

        if ($lockTariffs) {
            // An offer is locked only inside its enrollment transaction. Under
            // READ COMMITTED, missing/overlapping rows can race with inserts.
            $preflight = $db->prepare(
                "SELECT STATE, ISOLATION_LEVEL " .
                "FROM performance_schema.events_transactions_current " .
                "WHERE THREAD_ID = PS_CURRENT_THREAD_ID()"
            );
            if (!$preflight) {
                throw new RuntimeException('UC-091 locking preflight unavailable');
            }
            try {
                if (!$preflight->execute()) {
                    throw new RuntimeException('UC-091 locking preflight failed');
                }
                if (!$preflight->bind_result($transactionState, $isolation)) {
                    throw new RuntimeException('UC-091 locking preflight binding failed');
                }
                $first = $preflight->fetch();
                if ($first !== true || $preflight->errno !== 0
                    || strtoupper((string) $transactionState) !== 'ACTIVE'
                    || strtoupper(str_replace(' ', '-', (string) $isolation)) !== 'REPEATABLE-READ') {
                    throw new DomainException('UC-091 requires an active REPEATABLE READ enrollment transaction');
                }
                if ($preflight->fetch() !== null || $preflight->errno !== 0) {
                    throw new RuntimeException('UC-091 locking preflight incomplete');
                }
            } finally {
                $preflight->close();
            }
        }

        $query = $db->prepare('SELECT DATE_FORMAT(CURRENT_TIMESTAMP(), \'%Y-%m-%d %H:%i:%s\')');
        if (!$query) {
            throw new RuntimeException('UC-091 authoritative database clock unavailable');
        }
        try {
            if (!$query->execute()) {
                throw new RuntimeException('UC-091 database clock read failed');
            }
            if (!$query->bind_result($quotedAt)) {
                throw new RuntimeException('UC-091 database clock binding failed');
            }
            $clockRow = $query->fetch();
            if ($clockRow !== true || $query->errno !== 0 || !is_string($quotedAt)) {
                throw new RuntimeException('UC-091 database clock missing');
            }
            if ($query->fetch() !== null || $query->errno !== 0) {
                throw new RuntimeException('UC-091 database clock result incomplete');
            }
        } finally {
            $query->close();
        }

        $edition = $db->prepare(
            'SELECT c.ID_PREU, c.HORES, CAST(p.IMPORT AS CHAR) AS IMPORT, p.DATAI, p.DATAF
               FROM curs AS c
               INNER JOIN preu AS p ON p.ID = c.ID_PREU
              WHERE c.CURS = ? AND c.ANY = ? AND c.MES = ? AND c.PUBLIC = 1 AND c.ESTAT NOT IN (\'0\',\'T\') LIMIT 2'
            . ($lockTariffs ? ' FOR SHARE' : '')
        );
        if (!$edition) {
            throw new RuntimeException('UC-091 course price query unavailable');
        }
        try {
            if (!$edition->bind_param('sis', $courseCode, $year, $month)
                || !$edition->execute()) {
                throw new RuntimeException('UC-091 course price read failed');
            }
            if (!$edition->bind_result($priceId, $courseHours, $basePrice, $baseFrom, $baseTo)) {
                throw new RuntimeException('UC-091 course price binding failed');
            }
            $rows = [];
            while (($fetched = $edition->fetch()) === true) {
                $rows[] = [$priceId, $courseHours, $basePrice, $baseFrom, $baseTo];
            }
            if ($fetched !== null || $edition->errno !== 0) {
                throw new RuntimeException('UC-091 course price result incomplete');
            }
            if (count($rows) !== 1) {
                throw new DomainException('UC-091 course edition does not have one authoritative base price');
            }
        } finally {
            $edition->close();
        }
        [$priceId, $courseHours, $basePrice, $baseFrom, $baseTo] = $rows[0];
        if ((!is_string($priceId) && !is_int($priceId))
            || !preg_match('/^[1-9][0-9]*$/D', (string) $priceId)
            || (string) (int) $priceId !== (string) $priceId
            || !is_string($basePrice) || !is_string($baseFrom)
            || ($baseTo !== null && !is_string($baseTo))
        ) {
            throw new DomainException('UC-091 invalid authoritative base price row');
        }
        $priceId = (int) $priceId;

        // Read all versions for this ID_PREU, not an arbitrary first match.
        // The pure resolver rejects overlapping effective tiers.
        $tiers = $db->prepare(
            'SELECT ID_PREU, CURS, MES, NUM_ALUMN_MIN, NUM_ALUMN_MAX, CAST(PREU AS CHAR) AS PREU, DATAI, DATAF
               FROM descomptes_grup WHERE ID_PREU = ?
              ORDER BY NUM_ALUMN_MIN, NUM_ALUMN_MAX, DATAI LIMIT 2001'
            . ($lockTariffs ? ' FOR SHARE' : '')
        );
        if (!$tiers) {
            throw new RuntimeException('UC-091 group tier query unavailable');
        }
        try {
            if (!$tiers->bind_param('i', $priceId) || !$tiers->execute()) {
                throw new RuntimeException('UC-091 group tier read failed');
            }
            if (!$tiers->bind_result($rowId, $scopeCourse, $scopeEdition, $min, $max, $price, $from, $to)) {
                throw new RuntimeException('UC-091 group tier binding failed');
            }
            $tariffs = [];
            while (($fetched = $tiers->fetch()) === true) {
                $tariffs[] = [
                    'ID_PREU' => $rowId,
                    'CURS' => $scopeCourse,
                    'MES' => $scopeEdition,
                    'NUM_ALUMN_MIN' => $min,
                    'NUM_ALUMN_MAX' => $max,
                    'PREU' => $price,
                    'DATAI' => $from,
                    'DATAF' => $to,
                ];
                if (count($tariffs) > 2000) {
                    throw new DomainException('UC-091 tier catalog unexpectedly large');
                }
            }
            if ($fetched !== null || $tiers->errno !== 0) {
                throw new RuntimeException('UC-091 group tier result incomplete');
            }
        } finally {
            $tiers->close();
        }

        $quote = Uc091GroupTierQuotePolicy::resolve(
            $priceId, $serverMemberCount, $basePrice, $baseFrom, $baseTo,
            $tariffs, $quotedAt,
            ['course' => $courseCode, 'edition' => $month, 'hours' => $courseHours]
        );
        $quote['edition'] = [
            'course_code' => $courseCode,
            'year' => $year,
            'month' => $month,
            'id_preu' => $priceId,
        ];
        return $quote;
    }
}
