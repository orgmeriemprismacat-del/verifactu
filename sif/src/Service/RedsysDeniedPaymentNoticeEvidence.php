<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Signed, non-payment Redsys evidence for the dedicated negative mail lane.
 * One SELECT contract is shared by producer and pre-SMTP consumer.
 */
final class RedsysDeniedPaymentNoticeEvidence
{
    /**
     * @return list<array<string,mixed>>
     * No invoices/CHARGE are created or updated here.
     */
    public function scan(\PDO $db, string $startAt, int $limit = 20, bool $apply = false): array
    {
        if ($limit < 1 || $limit > 30) {
            throw SifException::validation('Denied-payment mail scan limit invalid');
        }
        return $this->rows($db, $this->sql($apply) . "
             AND (
                SELECT COUNT(DISTINCT o.TEMPLATE_CODE)
                  FROM notification_outbox o
                 WHERE o.CORRELATION_ID = CONCAT('REDSYS|', i.DS_ORDER)
                   AND BINARY o.IDEMPOTENCY_KEY = BINARY CONCAT(
                       CASE WHEN i.SOURCE_TYPE = 'CURS'
                            THEN 'NOTIFY|COURSE_LEGACY|'
                            ELSE 'NOTIFY|REDSYS_DENIED|' END,
                       o.TEMPLATE_CODE, '|ORDER:', i.DS_ORDER)
                   AND (
                     (i.SOURCE_TYPE = 'CURS' AND o.TEMPLATE_CODE IN
                       ('COURSE_TPV_DENEGAT_GESTIO','COURSE_TPV_DENEGAT_RESGUARD','COURSE_TPV_DENEGAT_COMPRADOR'))
                     OR (i.SOURCE_TYPE = 'PACK' AND o.TEMPLATE_CODE IN
                       ('PACK_TPV_DENEGAT_GESTIO','PACK_TPV_DENEGAT_RESGUARD','PACK_TPV_DENEGAT_COMPRADOR'))
                     OR (i.SOURCE_TYPE = 'GRUP' AND o.TEMPLATE_CODE IN
                       ('GROUP_TPV_DENEGAT_GESTIO','GROUP_TPV_DENEGAT_RESGUARD','GROUP_TPV_DENEGAT_RESPONSABLE'))
                     OR (i.SOURCE_TYPE = 'REGAL' AND o.TEMPLATE_CODE IN
                       ('GIFT_TPV_DENEGAT_COMPRADOR','GIFT_TPV_DENEGAT_RESGUARD'))
                   )
             ) < CASE WHEN i.SOURCE_TYPE = 'REGAL' THEN 2 ELSE 3 END
             ORDER BY n.ID ASC LIMIT " . $limit, [$startAt]);
    }

    /** @return array<string,mixed>|null */
    public function one(\PDO $db, string $order, string $startAt): ?array
    {
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw SifException::validation('Denied-payment message has invalid bank order');
        }
        $rows = $this->rows(
            $db, $this->sql() .
                ' AND n.DS_ORDER = ? AND BINARY n.DS_ORDER = BINARY ? LIMIT 2',
            [$startAt, $order, $order]
        );
        if (count($rows) > 1) {
            throw SifException::conflict('Multiple signed bank refusals for same order');
        }
        return $rows[0] ?? null;
    }

    private function sql(bool $apply = false): string
    {
        if (getenv('SIF_ENV') === 'production' && !RedsysDeniedPaymentNoticePolicy::environmentAllowed()) {
            throw SifException::forbidden('Denied-payment evidence environment unavailable');
        }
        $types = implode(',',array_map(static fn(string $type): string => "'".$type."'", RedsysDeniedPaymentNoticePolicy::types($apply)));
        if ($types === '') throw SifException::forbidden('No authorized denied-payment lane');
        return "SELECT n.ID AS BANK_ID, n.DS_ORDER, n.STATUS AS BANK_STATUS,
                    n.SIGNATURE_VALID, n.RESPONSE_CODE, n.IMPORT AS BANK_AMOUNT,
                    n.PAYLOAD_HASH, n.CURRENCY_CODE, n.TERMINAL,
                    n.RAW_PAYLOAD_JSON AS SIGNED_CALLBACK_JSON,
                    i.IDPAG, i.SOURCE_TYPE, i.SOURCE_ID, i.SNAPSHOT_JSON,
                    i.STATUS AS INTENT_STATUS,
                    i.EXPECTED_AMOUNT, i.CURRENCY AS INTENT_CURRENCY,
                    i.TERMINAL AS INTENT_TERMINAL, i.CREATED_AT AS INTENT_CREATED_AT,
                    e.PAYLOAD_HASH AS EVIDENCE_HASH, e.STATUS AS EVIDENCE_STATUS,
                    e.RESPONSE_CODE AS EVIDENCE_RESPONSE, e.IMPORT AS EVIDENCE_AMOUNT
              FROM redsys_notifications n
              JOIN redsys_payment_intent i
                ON i.DS_ORDER = n.DS_ORDER
               AND BINARY i.DS_ORDER = BINARY n.DS_ORDER
              JOIN redsys_signed_callback_evidence e
                ON e.DS_ORDER = n.DS_ORDER
               AND BINARY e.DS_ORDER = BINARY n.DS_ORDER
               AND BINARY e.PAYLOAD_HASH = BINARY n.PAYLOAD_HASH
             WHERE i.SOURCE_TYPE IN (" . $types . ")
               AND i.CREATED_AT >= ?
               AND (i.SOURCE_TYPE <> 'REGAL' OR (
                   i.IDPAG IS NULL
                   AND i.STATUS IN ('PENDING','CANCELLED')
                   AND NOT EXISTS (
                     SELECT 1 FROM fact_rels f
                     WHERE f.SOURCE_TYPE='REGAL' AND f.SOURCE_ID=i.SOURCE_ID
                   )
                   AND NOT EXISTS (
                     SELECT 1 FROM commercial_operation o
                     WHERE o.SOURCE_TYPE='REGAL' AND o.SOURCE_ID=i.SOURCE_ID
                       AND (o.OPERATION_TYPE<>'GIFT_PURCHASE' OR o.UUID_FACTURA IS NOT NULL
                         OR o.UUID_PAYMENT IS NOT NULL OR o.STATUS NOT IN ('READY_FOR_PAYMENT','INTENT_CREATED'))
                   )
                   AND NOT EXISTS (
                     SELECT 1 FROM redsys_payment_intent other
                     WHERE other.SOURCE_TYPE='REGAL' AND other.SOURCE_ID=i.SOURCE_ID
                       AND other.UUID_INTENT<>i.UUID_INTENT
                       AND (other.CREATED_AT>=i.CREATED_AT OR other.STATUS<>'CANCELLED' OR NOT EXISTS (
                         SELECT 1 FROM redsys_notifications oldn
                         JOIN redsys_signed_callback_evidence olde
                           ON BINARY olde.DS_ORDER=BINARY oldn.DS_ORDER
                          AND BINARY olde.PAYLOAD_HASH=BINARY oldn.PAYLOAD_HASH
                         WHERE BINARY oldn.DS_ORDER=BINARY other.DS_ORDER
                           AND oldn.STATUS='ERROR' AND oldn.SIGNATURE_VALID=1
                           AND olde.STATUS='CAPTURED' AND olde.RESPONSE_CODE=oldn.RESPONSE_CODE
                           AND olde.IMPORT=oldn.IMPORT
                           AND (CAST(oldn.RESPONSE_CODE AS UNSIGNED) BETWEEN 101 AND 299
                                OR oldn.RESPONSE_CODE IN ('9754','9915'))
                           AND NOT EXISTS (
                               SELECT 1 FROM redsys_signed_callback_evidence conflict
                               WHERE BINARY conflict.DS_ORDER=BINARY oldn.DS_ORDER
                                 AND (conflict.STATUS<>'CAPTURED' OR BINARY conflict.PAYLOAD_HASH<>BINARY oldn.PAYLOAD_HASH)
                           )
                           AND NOT EXISTS (SELECT 1 FROM redsys_callback_queue oldq WHERE oldq.UUID_INTENT=other.UUID_INTENT)
                       ))
                   )
                   AND NOT EXISTS (
                     SELECT 1 FROM redsys_payment_intent anyi
                     JOIN payment_transaction p ON BINARY p.DS_ORDER=BINARY anyi.DS_ORDER
                     WHERE anyi.SOURCE_TYPE='REGAL' AND anyi.SOURCE_ID=i.SOURCE_ID
                   )
               ))
               AND n.STATUS = 'ERROR' AND n.SIGNATURE_VALID = 1
               AND e.STATUS = 'CAPTURED'
               AND (CAST(n.RESPONSE_CODE AS UNSIGNED) BETWEEN 101 AND 299
                    OR n.RESPONSE_CODE IN ('9754','9915'))
               AND NOT EXISTS (
                   SELECT 1 FROM redsys_signed_callback_evidence e2
                    WHERE e2.DS_ORDER = n.DS_ORDER
                      AND BINARY e2.DS_ORDER = BINARY n.DS_ORDER
                      AND (e2.STATUS <> 'CAPTURED'
                           OR BINARY e2.PAYLOAD_HASH <> BINARY n.PAYLOAD_HASH)
               )
               AND NOT EXISTS (
                   SELECT 1 FROM payment_transaction p
                    WHERE p.DS_ORDER = n.DS_ORDER
                      AND BINARY p.DS_ORDER = BINARY n.DS_ORDER
               )
               AND NOT EXISTS (
                   SELECT 1 FROM course_payment_fiscal_link l
                    WHERE l.DS_ORDER = n.DS_ORDER
                      AND BINARY l.DS_ORDER = BINARY n.DS_ORDER
               )
               AND NOT EXISTS (
                   SELECT 1 FROM redsys_callback_queue cq
                    WHERE cq.UUID_INTENT = i.UUID_INTENT
               )";
    }

    private function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw SifException::unavailable('Signed denied-payment evidence query failed');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $state = $stmt->errorCode();
        if (!is_array($rows) || ($state !== null && $state !== ''
            && !in_array($state, ['00000','02000'], true))) {
            throw SifException::unavailable('Signed denied-payment evidence fetch failed');
        }
        return $rows;
    }
}
