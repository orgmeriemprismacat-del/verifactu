<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class EnrollmentPaymentFlowLockRepository
{
    public function lockInscription(\PDO $db, int $sourceId): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('Enrollment payment flow lock requires an active transaction.');
        }
        if ($sourceId < 1) {
            throw SifException::validation('Enrollment payment flow lock requires a positive source ID.');
        }

        // INSERT IGNORE is intentional: the first transaction creates the
        // coordination row; concurrent transactions wait on the same PK.
        try {
            $insert = $db->prepare(
                'INSERT IGNORE INTO enrollment_payment_flow_lock (SOURCE_TYPE, SOURCE_ID)
                 VALUES (?, ?)'
            );
            if ($insert === false || $insert->execute(['INSCRIPCIO', $sourceId]) !== true) {
                throw SifException::unavailable('Enrollment payment flow lock insert unavailable');
            }

            $stmt = $db->prepare(
                'SELECT SOURCE_ID
                 FROM enrollment_payment_flow_lock
                 WHERE SOURCE_TYPE = ? AND SOURCE_ID = ?
                 FOR UPDATE'
            );
            if ($stmt === false || $stmt->execute(['INSCRIPCIO', $sourceId]) !== true) {
                throw SifException::unavailable('Enrollment payment flow lock select unavailable');
            }

            $lockedId = $stmt->fetchColumn();
            // INSERT IGNORE may legitimately affect zero rows when the lock
            // already exists. The subsequent SELECT must nevertheless return
            // the exact locked enrollment; an absent/mismatched row is NO-GO.
            if ((!is_int($lockedId) && !is_string($lockedId))
                || (string) $lockedId !== (string) $sourceId) {
                throw SifException::unavailable('Enrollment payment flow lock unavailable');
            }
            // Shared cross-commit mutex: never pass FLOW while another
            // enrollment projector or FAC044 owner retains SIF.CURS.
            \Prisma\Sif\Service\TransitionalProjectionIngress::assertNoForeignOwner($db,$sourceId);
            \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertEnrollmentAvailable($db,$sourceId);
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Enrollment payment flow lock unavailable');
        }
    }

    public function lockRelations(\PDO $db, array $relations): void
    {
        $ids = [];

        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                continue;
            }
            if (strtoupper(trim((string) ($relation['source_type'] ?? ''))) !== 'INSCRIPCIO') {
                continue;
            }
            if (strtoupper(trim((string) ($relation['relation_type'] ?? 'ORIGIN'))) !== 'ORIGIN') {
                continue;
            }

            $raw = $relation['source_id'] ?? null;
            if (is_string($raw) && ctype_digit($raw)) {
                // PHP casts an overflowing decimal to PHP_INT_MAX. Never
                // alias a different enrollment to that existing lock row.
                $digits = ltrim($raw, '0');
                $max = (string) PHP_INT_MAX;
                if ($digits === '' || strlen($digits) > strlen($max)
                    || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
                    throw SifException::validation('Enrollment payment flow lock origin ID is out of range.');
                }
                $raw = (int) $digits;
            }
            if (!is_int($raw) || $raw < 1) {
                throw SifException::validation(
                    'Enrollment payment flow lock requires positive INSCRIPCIO origin IDs.'
                );
            }
            $ids[$raw] = true;
        }

        if ($ids === []) {
            throw SifException::validation(
                'Enrollment payment flow lock requires at least one INSCRIPCIO origin.'
            );
        }

        $ids = array_keys($ids);
        sort($ids, SORT_NUMERIC);

        // Always lock multi-enrollment operations in numeric order to avoid
        // deadlocks between overlapping UC-021 selections.
        foreach ($ids as $sourceId) {
            $this->lockInscription($db, (int) $sourceId);
        }
    }
}
