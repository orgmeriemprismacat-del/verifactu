<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Final UC-018 legacy reconciliation, only after the SIF consume commits.
 * Usage and activation share one legacy transaction. Retrying never creates
 * another enrollment and never rewrites an already active historical row.
 */
final class LegacyGiftUsageReconciler
{
    public const PENDING_MARKER = 'REGAL SIF PENDENT';

    public static function isGiftEnrollment(array $row): bool
    {
        $marker = (string) ($row['OBSERVACIONS'] ?? '');
        if ($marker === self::PENDING_MARKER) {
            return array_key_exists('INSC_CURS', $row) && $row['INSC_CURS'] === null;
        }
        return stripos($marker, 'CURS REGAL') !== false;
    }

    /** Read-only release fence, required BEFORE staging/consuming at SIF. */
    public static function assertTransactionalStorage(\PDO $legacyDb): void
    {
        $q = $legacyDb->query(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('regal','inscripcions')"
        );
        if ($q === false) {
            throw SifException::unavailable('Gift storage preflight unavailable');
        }
        $engines = [];
        foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $name = $row['TABLE_NAME'] ?? null;
            if (!in_array($name, ['regal','inscripcions'], true)
                || isset($engines[$name])
                || strcasecmp((string) ($row['ENGINE'] ?? ''), 'InnoDB') !== 0
            ) {
                throw SifException::unavailable('Gift storage is not transactional');
            }
            $engines[$name] = true;
        }
        if (count($engines) !== 2) {
            throw SifException::unavailable('Gift storage is not transactional');
        }
    }

    public function reconcile(
        \PDO $legacyDb,
        string $giftCode,
        int $enrollmentId
    ): array {
        $giftCode = trim($giftCode);
        if ($giftCode === '' || strlen($giftCode) > 200 || $enrollmentId < 1) {
            throw SifException::validation('Invalid legacy gift reconciliation input');
        }
        if ($legacyDb->inTransaction()) {
            throw new \LogicException('Legacy gift reconciliation must start its own transaction');
        }

        self::assertTransactionalStorage($legacyDb);
        if (!$legacyDb->beginTransaction()) {
            throw SifException::unavailable('Gift reconciliation transaction unavailable');
        }
        try {
            $statement = $legacyDb->prepare(
                'SELECT ID, USAT FROM regal WHERE CODI = ? FOR UPDATE'
            );
            if (!$statement || !$statement->execute([$giftCode])) {
                throw SifException::unavailable('Gift reconciliation lookup unavailable');
            }
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) !== 1) {
                throw SifException::conflict('Expected exactly one legacy gift during reconciliation');
            }
            $giftId = (int) $rows[0]['ID'];
            $usedBy = $rows[0]['USAT'] ?? null;

            $enrollmentQuery = $legacyDb->prepare(
                'SELECT ID, pag_observacions, A_PAGAR, OBSERVACIONS, `INSC CURS` AS INSC_CURS
                 FROM inscripcions WHERE ID = ? FOR UPDATE'
            );
            if (!$enrollmentQuery || !$enrollmentQuery->execute([$enrollmentId])) {
                throw SifException::unavailable('Gift enrollment reconciliation lookup unavailable');
            }
            $enrollment = $enrollmentQuery->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($enrollment)
                || (int) $enrollment['ID'] !== $enrollmentId
                || trim((string) $enrollment['pag_observacions']) !== $giftCode
                || !is_numeric($enrollment['A_PAGAR'])
                || (float) $enrollment['A_PAGAR'] !== 0.0
                || !self::isGiftEnrollment($enrollment)
            ) {
                throw SifException::conflict('Gift enrollment cannot be reconciled');
            }
            $activate = $enrollment['OBSERVACIONS'] === self::PENDING_MARKER;
            $alreadyLinked = $usedBy !== null && $usedBy !== '' && (int) $usedBy !== 0;
            if ($alreadyLinked && (int) $usedBy !== $enrollmentId) {
                throw SifException::conflict('Legacy gift is linked to another enrollment');
            }

            if (!$alreadyLinked) {
                $update = $legacyDb->prepare(
                    'UPDATE regal SET USAT = ?
                     WHERE ID = ? AND CODI = ? AND (USAT IS NULL OR USAT = 0)'
                );
                if (!$update || !$update->execute([$enrollmentId, $giftId, $giftCode])
                    || $update->rowCount() !== 1
                ) {
                    throw SifException::conflict('Legacy gift usage changed concurrently');
                }
            }

            if ($activate) {
                $activation = $legacyDb->prepare(
                    "UPDATE inscripcions SET OBSERVACIONS = 'CURS REGAL', `INSC CURS` = '0'
                     WHERE ID = ? AND pag_observacions = ? AND A_PAGAR = 0
                       AND OBSERVACIONS = ? AND `INSC CURS` IS NULL"
                );
                if (!$activation || !$activation->execute([$enrollmentId, $giftCode, self::PENDING_MARKER])
                    || $activation->rowCount() !== 1
                ) {
                    throw SifException::conflict('Gift enrollment activation changed concurrently');
                }
            }

            if (!$legacyDb->commit()) {
                throw SifException::unavailable('Gift reconciliation commit uncertain');
            }
            return [
                'gift_id' => $giftId,
                'enrollment_id' => $enrollmentId,
                'status' => 'RECONCILED',
                'idempotency_reused' => $alreadyLinked && !$activate,
            ];
        } catch (\Throwable $exception) {
            if ($legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $exception;
        }
    }
}
