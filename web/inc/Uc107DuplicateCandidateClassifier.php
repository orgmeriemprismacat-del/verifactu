<?php

declare(strict_types=1);

/**
 * UC-107 read-only candidate classifier. This class NEVER authorizes an enrollment,
 * reuses an operation, or treats IDPAG/email as a person identifier.
 * Rows MUST include the actual INSC CURS academic status from WEB.
 * Callers must fetch rows from an authorized server-side read model.
 */
final class Uc107DuplicateCandidateClassifier
{
    public static function classify(array $request, array $existingRows): array
    {
        foreach (['dni', 'curs', 'any', 'mes'] as $field) {
            if (!isset($request[$field]) || !is_scalar($request[$field]) || trim((string) $request[$field]) === '') {
                throw new InvalidArgumentException('UC107_INVALID_' . strtoupper($field));
            }
        }
        $identity = static function (array $row): string {
            foreach (['dni', 'curs', 'any', 'mes'] as $field) {
                if (!isset($row[$field]) || !is_scalar($row[$field]) || trim((string) $row[$field]) === '') {
                    throw new InvalidArgumentException('UC107_INVALID_ROW');
                }
            }
            $year = trim((string) $row['any']);
            if (!preg_match('/^[0-9]{4}$/D', $year)) {
                throw new InvalidArgumentException('UC107_INVALID_YEAR');
            }
            return implode("\x1f", [
                strtoupper(trim((string) $row['dni'])),
                strtoupper(trim((string) $row['curs'])),
                $year,
                strtoupper(trim((string) $row['mes'])),
            ]);
        };
        $wanted = $identity($request);
        $matching = 0;
        foreach ($existingRows as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('UC107_INVALID_ROW');
            }
            // DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01: preserve the
            // original SQL predicate INSC CURS IN ('0', '1').
            // Do not classify D/M/other historical states as duplicates.
            $academicStatus = $row['INSC CURS'] ?? $row['insc_curs'] ?? null;
            if (!is_string($academicStatus) && !is_int($academicStatus)) {
                // A caller that omits the status cannot safely decide.
                throw new InvalidArgumentException('UC107_ROW_STATUS_REQUIRED');
            }
            if (!in_array((string) $academicStatus, ['0', '1'], true)) {
                continue;
            }
            if ($identity($row) === $wanted) {
                ++$matching;
            }
        }
        return [
            'status' => $matching > 0 ? 'REVIEW_REQUIRED' : 'NO_MATCH_OBSERVED',
            'candidate_count' => $matching,
            'enrollment_authorized' => false,
            'payment_authorized' => false,
            'invoice_authorized' => false,
        ];
    }
}
