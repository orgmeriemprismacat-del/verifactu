<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-018: internal read-only evidence for recovery of an already committed gift.
 * NOT an authentication mechanism. The caller must enforce a dedicated recovery
 * permission and independently verify the recipient before supplying the exact documentary
 * evidence key. Never expose this service as an unauthenticated lookup or call redeem().
 */
final class GiftRedemptionConfirmationRecoveryReader
{
    /**
     * @return array{enrollment_id:int,status:string}|null No disclosure on mismatch.
     * Database errors propagate; the authenticated caller must fail closed.
     */
    public function findConfirmed(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $enrollmentId,
        string $verifiedRecipientDocumentKey
    ): ?array {
        if ($sifDb->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $legacyDb->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw new \RuntimeException('Gift confirmation recovery requires reliable database reads');
        }
        if ($enrollmentId < 1
            || preg_match('/^person:id:[a-f0-9]{64}$/D', $verifiedRecipientDocumentKey) !== 1) {
            return null;
        }

        $rows = self::legacyRows($legacyDb, $enrollmentId);
        $gift = self::uniqueEligibleGift($rows);
        if ($gift === null) {
            return null;
        }
        $identity = GiftRedemptionDocumentIdentity::fromRow($gift);
        $code = trim((string) $gift['CODI']);
        if ($code === '' || strlen($code) > 200
            || !hash_equals(GiftRedemptionDocumentIdentity::verificationKey($identity), $verifiedRecipientDocumentKey)) {
            return null;
        }
        $codeHash = hash('sha256', $code);
        $holderStmt = $sifDb->prepare("SELECT UUID_ENTITLEMENT,HOLDER_PARTY_KEY FROM commercial_entitlement
            WHERE CODE_HASH=? AND ENTITLEMENT_TYPE='GIFT' AND STATUS='CONSUMED' LIMIT 2");
        if (!$holderStmt || !$holderStmt->execute([$codeHash])) {
            throw new \RuntimeException('Gift holder evidence unavailable');
        }
        $holders = $holderStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($holders) !== 1
            || ($holders[0]['HOLDER_PARTY_KEY'] ?? null) === \Prisma\Sif\Repository\CommercialEntitlementRepository::unclaimedGiftHolderKey($codeHash)) {
            return null;
        }
        // A consumed right cannot still have an unclaimed holder. Bind the
        // exact right and destination used by documentary evidence below.
        $entitlementUuid = (string) $holders[0]['UUID_ENTITLEMENT'];
        $destinationKey = GiftRedemptionDocumentIdentity::operationKey($entitlementUuid, $enrollmentId);
        $holderKey = GiftRedemptionDocumentIdentity::resolvePartyKey($sifDb, $identity, $holders[0], $codeHash, $enrollmentId);

        // Require one fully committed SIF destination, its original confirmed
        // charge and its specific unreversed gift funding allocation.
        $stmt = $sifDb->prepare(
            "SELECT 1
               FROM commercial_entitlement e
               JOIN commercial_operation d ON d.UUID_OPERATION = e.CONSUMED_UUID_OPERATION
               JOIN commercial_operation o ON o.UUID_OPERATION = e.ORIGIN_UUID_OPERATION
               JOIN payment_transaction p ON p.UUID_PAYMENT = o.UUID_PAYMENT
               JOIN enrollment_fund_movement m ON m.UUID_OPERATION = d.UUID_OPERATION
                AND m.UUID_PAYMENT = o.UUID_PAYMENT
                AND m.ID_INSC_DESTI = ?
                AND m.MOVEMENT_TYPE = 'COMPENSATION_ALLOCATION'
                AND m.IDEMPOTENCY_KEY = CONCAT('FUND|GIFT|ENTITLEMENT:', e.UUID_ENTITLEMENT, '|INSC:', ?)
                AND m.IMPORT = e.FACE_VALUE AND m.CURRENCY = e.CURRENCY
              WHERE e.CODE_HASH = ? AND e.ENTITLEMENT_TYPE = 'GIFT'
                AND e.STATUS = 'CONSUMED' AND e.CONSUMED_AT IS NOT NULL AND e.HOLDER_PARTY_KEY = ?
                AND e.UUID_ENTITLEMENT = ? AND d.IDEMPOTENCY_KEY = ?
                AND e.FACE_VALUE = ? AND e.FACE_VALUE > 0
                AND d.OPERATION_TYPE = 'ENROLLMENT' AND d.SOURCE_TYPE = 'INSCRIPCIO'
                AND d.SOURCE_ID = ? AND d.STATUS = 'COMPLETED'
                AND d.CLASSIFICATION = 'NON_BILLABLE'
                AND d.CLASSIFICATION_REASON = 'GIFT_REDEMPTION'
                AND d.CURRENCY = e.CURRENCY AND d.GROSS_AMOUNT = e.FACE_VALUE
                AND d.DISCOUNT_AMOUNT = e.FACE_VALUE AND d.NET_AMOUNT = 0
                AND o.OPERATION_TYPE = 'GIFT_PURCHASE' AND o.SOURCE_TYPE = 'REGAL' AND o.SOURCE_ID = ?
                AND o.STATUS IN ('PAID', 'INVOICED', 'COMPLETED')
                AND o.UUID_FACTURA IS NOT NULL AND o.UUID_FACTURA <> ''
                AND p.TIPUS_MOVIMENT = 'CHARGE' AND p.ESTAT = 'CONFIRMED'
                AND p.IMPORT = e.FACE_VALUE
                AND (SELECT COUNT(*) FROM commercial_operation op
                      WHERE op.SOURCE_TYPE = 'REGAL' AND op.SOURCE_ID = o.SOURCE_ID) = 1
                AND (SELECT COUNT(*) FROM commercial_operation dp
                      WHERE dp.SOURCE_TYPE = 'INSCRIPCIO' AND dp.SOURCE_ID = d.SOURCE_ID
                        AND dp.CLASSIFICATION_REASON = 'GIFT_REDEMPTION') = 1
                AND (SELECT COUNT(*) FROM commercial_entitlement ce
                      LEFT JOIN commercial_operation cp ON cp.UUID_OPERATION = ce.ORIGIN_UUID_OPERATION
                      LEFT JOIN commercial_operation cd ON cd.UUID_OPERATION = ce.CONSUMED_UUID_OPERATION
                      WHERE ce.CODE_HASH = e.CODE_HASH
                         OR (cp.SOURCE_TYPE = 'REGAL' AND cp.SOURCE_ID = o.SOURCE_ID)
                         OR (cd.SOURCE_TYPE = 'INSCRIPCIO' AND cd.SOURCE_ID = d.SOURCE_ID)) = 1
                AND (SELECT COUNT(*) FROM commercial_entitlement_event ev
                      WHERE ev.UUID_ENTITLEMENT = e.UUID_ENTITLEMENT
                        AND ev.UUID_OPERATION = d.UUID_OPERATION AND ev.ACTION = 'CONSUME'
                        AND ev.RESULT = 'SUCCESS' AND ev.TO_STATUS = 'CONSUMED') = 1
                AND (SELECT COUNT(*) FROM commercial_operation_party pp
                      WHERE pp.UUID_OPERATION = d.UUID_OPERATION
                        AND pp.PARTY_ROLE = 'PARTICIPANT') = 1
                AND EXISTS (SELECT 1 FROM commercial_operation_party pp
                      WHERE pp.UUID_OPERATION = d.UUID_OPERATION
                        AND pp.PARTY_ROLE = 'PARTICIPANT' AND pp.PARTY_KEY = e.HOLDER_PARTY_KEY)
                AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement rev
                      WHERE rev.MOVEMENT_TYPE = 'REVERSAL'
                        AND rev.REVERSES_UUID_MOVEMENT = m.UUID_MOVEMENT)
              LIMIT 2"
        );
        $stmt->execute([
            $enrollmentId, $enrollmentId, hash('sha256', $code),
            $holderKey, $entitlementUuid, $destinationKey, (string) $gift['IMPORT'],
            (string) $enrollmentId, (string) $gift['ID'],
        ]);
        if (count($stmt->fetchAll(\PDO::FETCH_ASSOC)) !== 1) {
            return null;
        }

        // WEB and SIF are separate databases. Reject a changed relationship
        // or eligibility snapshot rather than returning a stale confirmation.
        if (self::uniqueEligibleGift(self::legacyRows($legacyDb, $enrollmentId)) !== $gift) {
            return null;
        }
        return ['enrollment_id' => $enrollmentId, 'status' => 'CONFIRMED'];
    }

    private static function legacyRows(\PDO $db, int $enrollmentId): array
    {
        // Count all links first. A second non-eligible gift must not disappear
        // because of the commercial/academic predicates on the selected row.
        $stmt = $db->prepare(
            "SELECT r.ID, r.CODI, r.IMPORT, i.DNI, i.TIPUS_DOCUMENT, i.PAIS_EMISSOR_DOCUMENT, i.TIPUS_INSC, i.`INSC CURS` AS INSC_CURS,
                    i.A_PAGAR, i.pag_observacions, i.OBSERVACIONS,
                    CASE WHEN i.TIPUS_INSC IN ('I','R') AND i.A_PAGAR = 0
                        AND BINARY i.pag_observacions = BINARY r.CODI
                        AND (UPPER(COALESCE(i.`INSC CURS`, '')) = 'R'
                            OR UPPER(COALESCE(i.TIPUS_INSC, '')) = 'R'
                            OR UPPER(COALESCE(i.OBSERVACIONS, '')) LIKE '%CURS REGAL%')
                    THEN 1 ELSE 0 END AS ELIGIBLE
               FROM regal r
               INNER JOIN inscripcions i ON i.ID = r.USAT
              WHERE r.USAT = ?
              LIMIT 2"
        );
        $stmt->execute([$enrollmentId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function uniqueEligibleGift(array $rows): ?array
    {
        if (count($rows) !== 1 || !is_array($rows[0])
            || !in_array($rows[0]['ELIGIBLE'] ?? null, [1, '1'], true)) {
            return null;
        }
        return $rows[0];
    }
}
