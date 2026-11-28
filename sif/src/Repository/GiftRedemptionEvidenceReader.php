<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

/** UC-018 / #2030: read-only reconciliation, never authorization to redeem. */
final class GiftRedemptionEvidenceReader
{
    public const VERIFIED = 'CONSUMED_VERIFIED';
    public const HISTORICAL = 'HISTORICAL_WEB_ONLY';
    public const REVIEW = 'REVIEW';

    private static function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt || !$stmt->execute($params)) throw new \RuntimeException('Gift evidence unavailable');
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** IDs are scoped to a selected enrollment by the authenticated INTRANET caller.
     * Independently check the WEB association, without sending code or personal data.
     */
    public function read(\PDO $web, \PDO $sif, int $enrollment, int $gift): string
    {
        if ($enrollment <= 0 || $gift <= 0) throw new \InvalidArgumentException('Invalid gift evidence scope');
        $legacy = self::rows($web, "SELECT r.ID, r.CODI FROM regal r
            INNER JOIN inscripcions i ON r.USAT = i.ID
            WHERE i.ID = ? AND i.TIPUS_INSC IN ('I','R') LIMIT 2", [$enrollment]);
        if (count($legacy) !== 1 || (string) $legacy[0]['ID'] !== (string) $gift) return self::REVIEW;
        $code = trim((string) ($legacy[0]['CODI'] ?? ''));
        if ($code === '' || strlen($code) > 200) return self::REVIEW;
        $hash = hash('sha256', $code);
        unset($legacy, $code);
        // Inspect both directions. An inconsistent origin or destination is not
        // a historic absence; never pick an arbitrary matching entitlement.
        $rows = self::rows($sif, "SELECT e.ENTITLEMENT_TYPE, e.CODE_HASH, e.STATUS AS RIGHT_STATUS,
            e.CONSUMED_AT, p.OPERATION_TYPE AS PURCHASE_TYPE, p.SOURCE_TYPE AS PURCHASE_SOURCE,
            p.SOURCE_ID AS PURCHASE_ID, p.STATUS AS PURCHASE_STATUS,
            d.OPERATION_TYPE AS DEST_TYPE, d.SOURCE_TYPE AS DEST_SOURCE,
            d.SOURCE_ID AS DEST_ID, d.STATUS AS DEST_STATUS,
            d.CLASSIFICATION AS DEST_CLASS, d.CLASSIFICATION_REASON AS DEST_REASON,
            (SELECT COUNT(*) FROM commercial_operation_party cp
                WHERE cp.UUID_OPERATION = d.UUID_OPERATION AND cp.PARTY_ROLE = 'PARTICIPANT') AS PARTY_COUNT,
            (SELECT COUNT(*) FROM commercial_operation_party cp
                WHERE cp.UUID_OPERATION = d.UUID_OPERATION AND cp.PARTY_ROLE = 'PARTICIPANT'
                  AND cp.PARTY_KEY = e.HOLDER_PARTY_KEY) AS HOLDER_MATCH,
            (SELECT COUNT(*) FROM commercial_entitlement_event ev
                WHERE ev.UUID_ENTITLEMENT = e.UUID_ENTITLEMENT AND ev.UUID_OPERATION = d.UUID_OPERATION
                  AND ev.ACTION = 'CONSUME' AND ev.RESULT = 'SUCCESS' AND ev.TO_STATUS = 'CONSUMED') AS CONSUME_COUNT
            FROM commercial_entitlement e
            LEFT JOIN commercial_operation p ON p.UUID_OPERATION = e.ORIGIN_UUID_OPERATION
            LEFT JOIN commercial_operation d ON d.UUID_OPERATION = e.CONSUMED_UUID_OPERATION
            WHERE e.CODE_HASH = ? OR (p.SOURCE_TYPE = 'REGAL' AND p.SOURCE_ID = ?)
               OR (d.SOURCE_TYPE = 'INSCRIPCIO' AND d.SOURCE_ID = ?) LIMIT 2",
            [$hash, (string) $gift, (string) $enrollment]);
        $dest = self::rows($sif, "SELECT UUID_OPERATION FROM commercial_operation
            WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?
              AND CLASSIFICATION_REASON = 'GIFT_REDEMPTION' LIMIT 2", [(string) $enrollment]);
        $result = self::classify($rows, count($dest), $gift, $enrollment, $hash);
        // Cross-database reads are not atomic. Recheck the unique WEB link and code
        // before reporting any evidence; a changed projection needs review.
        $again = self::rows($web, "SELECT r.ID, r.CODI FROM regal r
            INNER JOIN inscripcions i ON r.USAT = i.ID
            WHERE i.ID = ? AND i.TIPUS_INSC IN ('I','R') LIMIT 2", [$enrollment]);
        if (count($again) !== 1 || (string) $again[0]['ID'] !== (string) $gift
            || !hash_equals($hash, hash('sha256', trim((string) $again[0]['CODI'])))) return self::REVIEW;
        return $result;
    }

    public static function classify(array $rows, int $destinationCount, int $gift, int $enrollment, string $hash): string
    {
        if ($rows === [] && $destinationCount === 0) return self::HISTORICAL;
        if (count($rows) !== 1 || $destinationCount !== 1) return self::REVIEW;
        $r = $rows[0];
        return ($r['ENTITLEMENT_TYPE'] ?? null) === 'GIFT'
            && hash_equals($hash, (string) ($r['CODE_HASH'] ?? ''))
            && ($r['RIGHT_STATUS'] ?? null) === 'CONSUMED'
            && !empty($r['CONSUMED_AT'])
            && ($r['PURCHASE_TYPE'] ?? null) === 'GIFT_PURCHASE'
            && ($r['PURCHASE_SOURCE'] ?? null) === 'REGAL'
            && (string) ($r['PURCHASE_ID'] ?? '') === (string) $gift
            && in_array($r['PURCHASE_STATUS'] ?? null, ['PAID','INVOICED','COMPLETED'], true)
            && ($r['DEST_TYPE'] ?? null) === 'ENROLLMENT'
            && ($r['DEST_SOURCE'] ?? null) === 'INSCRIPCIO'
            && (string) ($r['DEST_ID'] ?? '') === (string) $enrollment
            && ($r['DEST_STATUS'] ?? null) === 'COMPLETED'
            && ($r['DEST_CLASS'] ?? null) === 'NON_BILLABLE'
            && ($r['DEST_REASON'] ?? null) === 'GIFT_REDEMPTION'
            && (int) ($r['PARTY_COUNT'] ?? 0) === 1
            && (int) ($r['HOLDER_MATCH'] ?? 0) === 1
            && (int) ($r['CONSUME_COUNT'] ?? 0) === 1
            ? self::VERIFIED : self::REVIEW;
    }
}
