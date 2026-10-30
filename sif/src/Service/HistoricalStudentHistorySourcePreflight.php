<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-011: preflight the whole legacy enrollment export before publishing a batch.
 * An enrollment ID is globally unique, regardless of DNI or legacy grouping.
 * This is read-only and never creates a payment or a fiscal record.
 */
final class HistoricalStudentHistorySourcePreflight
{
    /**
     * @param iterable<array<string, mixed>> $rows Frozen CSV rows, in source order.
     * @return array{enrollments:int, student_groups:int, invalid_identity_rows:int}
     */
    public static function inspect(iterable $rows): array
    {
        $seenEnrollmentIds = [];
        $closedSubjects = [];
        $previousSubject = null;
        $previousId = null;
        $enrollments = 0;
        $studentGroups = 0;
        $invalidIdentityRows = 0;
        $currentGroupRows = 0;

        foreach ($rows as $row) {
            if (!is_array($row) || array_is_list($row)) {
                throw new \InvalidArgumentException('INVALID_SOURCE_ENROLLMENT_ROW');
            }
            $id = self::canonicalId($row['ID'] ?? null);
            if (isset($seenEnrollmentIds[$id])) {
                throw new \InvalidArgumentException('DUPLICATE_SOURCE_ENROLLMENT_ID');
            }
            $seenEnrollmentIds[$id] = true;
            $enrollments++;

            $dniRaw = $row['DNI'] ?? null;
            if (!is_string($dniRaw)) {
                throw new \InvalidArgumentException('INVALID_SOURCE_ENROLLMENT_ROW');
            }
            $dni = strtoupper(trim($dniRaw));
            $validDni = preg_match('/^[A-Z0-9]{5,15}$/D', $dni) === 1;
            $subject = $validDni ? 'DNI|' . $dni : 'INVALID_ID|' . $id;
            if (!$validDni) $invalidIdentityRows++;

            if ($subject !== $previousSubject) {
                if ($previousSubject !== null) $closedSubjects[$previousSubject] = true;
                if (isset($closedSubjects[$subject])) {
                    throw new \InvalidArgumentException('INPUT_NOT_GROUPED_BY_STUDENT');
                }
                $studentGroups++;
                $currentGroupRows = 0;
            } elseif ($previousId !== null && $id <= $previousId) {
                // GESTIO SELECT contract is ORDER BY UPPER(TRIM(DNI)), ID.
                throw new \InvalidArgumentException('SOURCE_ENROLLMENT_IDS_NOT_ORDERED');
            }
            $currentGroupRows++;
            if ($currentGroupRows > 20000) {
                throw new \InvalidArgumentException('UNBOUNDED_STUDENT_INSCRIPTIONS');
            }
            $previousSubject = $subject;
            $previousId = $id;
        }

        if ($enrollments === 0) {
            throw new \InvalidArgumentException('EMPTY_SOURCE_ENROLLMENT_EXPORT');
        }
        return [
            'enrollments' => $enrollments,
            'student_groups' => $studentGroups,
            'invalid_identity_rows' => $invalidIdentityRows,
        ];
    }

    /** Fail closed instead of silently losing a SIF/lifecycle origin. */
    public static function requireKnownId(mixed $raw, array $sourceIds): int
    {
        $id = self::canonicalId($raw);
        if (!isset($sourceIds[$id])) {
            throw new \InvalidArgumentException('ORPHAN_SOURCE_ENROLLMENT_LINK');
        }
        return $id;
    }

    /** Canonical decimal ID used consistently for both GESTIO and SIF links. */
    public static function canonicalId(mixed $raw): int
    {
        if (!is_int($raw) && !(is_string($raw) && ctype_digit($raw))) {
            throw new \InvalidArgumentException('INVALID_SOURCE_ENROLLMENT_ID');
        }
        $digits = ltrim((string) $raw, '0');
        if ($digits === '' || strlen($digits) > 18) {
            throw new \InvalidArgumentException('INVALID_SOURCE_ENROLLMENT_ID');
        }
        $id = (int) $digits;
        if ($id < 1) {
            throw new \InvalidArgumentException('INVALID_SOURCE_ENROLLMENT_ID');
        }
        return $id;
    }
}
