<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Final UC-018 legacy reconciliation.
 *
 * This runs only after the SIF redemption has committed. A failure here is
 * retriable: the SIF operation/entitlement/fund movement are idempotent and
 * the next request can safely attempt the same compare-and-set again.
 */
final class LegacyGiftUsageReconciler
{
    public function reconcile(
        \PDO $legacyDb,
        string $giftCode,
        int $enrollmentId,
        ?\PDO $sifDb = null
    ): array {
        $giftCode = trim($giftCode);
        if ($giftCode === '' || strlen($giftCode) > 200 || $enrollmentId < 1) {
            throw SifException::validation('Invalid legacy gift reconciliation input');
        }

        if (Cur010ProjectionScope::requested()) {
            if ($sifDb === null) {
                throw SifException::conflict('CUR010 gift reconciliation requires committed SIF context');
            }
            return Cur010ProjectionScope::run($sifDb, $legacyDb, [$enrollmentId],
                fn (\Closure $checkpoint): array => $this->reconcileOwned($legacyDb, $giftCode, $enrollmentId, $checkpoint, $sifDb),
                false);
        }
        return $this->reconcileOwned($legacyDb, $giftCode, $enrollmentId, static function (): void {});
    }

    private function reconcileOwned(\PDO $legacyDb, string $giftCode, int $enrollmentId, \Closure $checkpoint, ?\PDO $sifDb = null): array
    {
        if ($legacyDb->inTransaction()) {
            throw new \LogicException(
                'Legacy gift reconciliation must start its own transaction'
            );
        }

        if ($sifDb !== null) {
            $engine=$legacyDb->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal'");
            if (!$engine || $engine->fetchAll(\PDO::FETCH_COLUMN)!==['InnoDB'])
                throw SifException::conflict('CUR010 requires transactional legacy gift association');
        }
        if ($legacyDb->beginTransaction() !== true) {
            throw SifException::unavailable('Gift legacy reconciliation transaction not acknowledged');
        }
        try {
            $checkpoint();
            $statement = $legacyDb->prepare(
                'SELECT ID, USAT FROM regal WHERE CODI = ? FOR UPDATE'
            );
            $statement->execute([$giftCode]);
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);

            if (count($rows) !== 1) {
                throw SifException::conflict(
                    'Expected exactly one legacy gift during reconciliation'
                );
            }

            $giftId = (int) $rows[0]['ID'];
            $usedBy = $rows[0]['USAT'] ?? null;
            if ($sifDb !== null) {
                if ($giftId < 1 || (string)$giftId !== (string)$rows[0]['ID'] || !array_key_exists('USAT', $rows[0]))
                    throw SifException::conflict('Invalid committed gift source');
                $usedBy = Cur010SummaryWriteScope::giftEnrollment($usedBy);
                self::assertConsumed($sifDb, $giftCode, $giftId, $enrollmentId);
            }

            if ($usedBy !== null && $usedBy !== '' && (int) $usedBy !== 0) {
                if ((int) $usedBy !== $enrollmentId) {
                    throw SifException::conflict(
                        'Legacy gift is linked to another enrollment'
                    );
                }

                $checkpoint();
                if ($legacyDb->commit() !== true) {
                    throw SifException::unavailable('Gift legacy reconciliation commit uncertain; reconcile before retry');
                }

                $checkpoint();
                return [
                    'gift_id' => $giftId,
                    'enrollment_id' => $enrollmentId,
                    'status' => 'RECONCILED',
                    'idempotency_reused' => true,
                ];
            }

            $update = $legacyDb->prepare(
                'UPDATE regal
                 SET USAT = ?
                 WHERE CODI = ?
                   AND (USAT IS NULL OR USAT = 0)'
            );
            $update->execute([$enrollmentId, $giftCode]);

            if ($update->rowCount() !== 1 || $sifDb !== null) {
                $verify = $legacyDb->prepare(
                    'SELECT USAT FROM regal WHERE CODI = ? FOR UPDATE'
                );
                $verify->execute([$giftCode]);
                $current = $verify->fetchColumn();

                if ($current === false || ($sifDb !== null
                    ? Cur010SummaryWriteScope::giftEnrollment($current) !== $enrollmentId
                    : (int) $current !== $enrollmentId)) {
                    throw SifException::conflict(
                        'Legacy gift usage changed concurrently'
                    );
                }
            }

            $checkpoint();
            if ($legacyDb->commit() !== true) {
                throw SifException::unavailable('Gift legacy reconciliation commit uncertain; reconcile before retry');
            }

            $checkpoint();
            return [
                'gift_id' => $giftId,
                'enrollment_id' => $enrollmentId,
                'status' => 'RECONCILED',
                'idempotency_reused' => false,
            ];
        } catch (\Throwable $exception) {
            try {
                if ($legacyDb->inTransaction()) {
                    $legacyDb->rollBack();
                }
            } catch (\Throwable) {
                // Preserve the original transaction failure; no successful ACK.
            }
            throw $exception;
        }
    }

    /** Independent recovery must prove the original committed right, not just
     * accept a database handle or the destination supplied by a caller. */
    private static function assertConsumed(\PDO $sif, string $code, int $gift, int $id): void
    {
        $q=$sif->prepare("SELECT e.UUID_ENTITLEMENT
            FROM commercial_entitlement e
            JOIN commercial_operation p ON p.UUID_OPERATION=e.ORIGIN_UUID_OPERATION
            JOIN commercial_operation d ON d.UUID_OPERATION=e.CONSUMED_UUID_OPERATION
            JOIN commercial_entitlement_event ev ON ev.UUID_ENTITLEMENT=e.UUID_ENTITLEMENT AND ev.UUID_OPERATION=d.UUID_OPERATION
            JOIN enrollment_fund_movement m ON m.UUID_OPERATION=d.UUID_OPERATION AND m.UUID_PAYMENT=p.UUID_PAYMENT
            JOIN payment_transaction pt ON pt.UUID_PAYMENT=p.UUID_PAYMENT
            WHERE e.CODE_HASH=? AND e.ENTITLEMENT_TYPE='GIFT' AND e.STATUS='CONSUMED' AND e.CONSUMED_AT IS NOT NULL
              AND p.OPERATION_TYPE='GIFT_PURCHASE' AND p.SOURCE_TYPE='REGAL' AND p.SOURCE_ID=?
              AND p.STATUS IN ('PAID','INVOICED','COMPLETED') AND pt.ESTAT='CONFIRMED'
              AND d.SOURCE_TYPE='INSCRIPCIO' AND d.SOURCE_ID=? AND d.OPERATION_TYPE='ENROLLMENT' AND d.STATUS='COMPLETED'
              AND d.CLASSIFICATION='NON_BILLABLE' AND d.CLASSIFICATION_REASON='GIFT_REDEMPTION'
              AND ev.ACTION='CONSUME' AND ev.RESULT='SUCCESS' AND ev.TO_STATUS='CONSUMED'
              AND m.MOVEMENT_TYPE='COMPENSATION_ALLOCATION' AND m.ID_INSC_DESTI=? AND m.ID_INSC_ORIGEN IS NULL
              AND m.UUID_CREDIT IS NULL AND m.UUID_FACTURA IS NULL AND m.IMPORT>0 AND m.CURRENCY=e.CURRENCY
              AND m.IDEMPOTENCY_KEY=CONCAT('FUND|GIFT|ENTITLEMENT:',e.UUID_ENTITLEMENT,'|INSC:',?)
            LIMIT 2");
        if (!$q || !$q->execute([hash('sha256',$code),(string)$gift,(string)$id,$id,$id]))
            throw SifException::unavailable('Committed gift consumption evidence unavailable');
        $rows=$q->fetchAll(\PDO::FETCH_COLUMN);
        if (count($rows)!==1 || !CourseReceiptOwnershipJournal::uuid($rows[0]))
            throw SifException::conflict('Committed gift consumption does not match the WEB row');
        $journal=\Prisma\Sif\Repository\GiftRightTransferJournal::read($sif,$gift,$id,$rows[0]);
        if ($journal['pending']!==null || $journal['current']!==$id || $journal['last_ack']!==null
            || GiftRightCourseChange::pending($sif,$gift,$journal)!==null)
            throw SifException::conflict('Gift right subject to a different course-change owner');
    }
}
