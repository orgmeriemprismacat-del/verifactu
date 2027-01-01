<?php

namespace Prisma\Sif\Domain;

/**
 * Canonical compatibility policy for the executable public-web Alumne PrisMa rule.
 *
 * V2 deliberately follows the SQL behaviour that is actually executable today:
 * a merely related but unpaid invoice does not grant Alumne PrisMa eligibility.
 * The caller is responsible for excluding the enrollment being priced and for
 * freezing the evaluation timestamp.
 */
final class PrismaStudentDiscountPolicy
{
    public const RULE_VERSION = 'ALUMNE_PRISMA_WEB_LEGACY_V2';

    public const APPROVED_CHECKOUT_RULE_VERSION = 'ALUMNE_PRISMA_WEB_APPROVED_V1';

    /**
     * Payment honours an already approved WEB contract; this is not an
     * eligibility decision for a new inscription or a documentary review.
     */
    public function approvedCheckout(array $enrollment): array
    {
        if (!in_array($enrollment['TIPUS_DESC'] ?? null, [1, '1'], true)
            || !in_array($enrollment['VALID_DESC'] ?? null, [1, '1'], true)
            || !preg_match('/^[1-9][0-9]*$/D', (string) ($enrollment['ID'] ?? ''))
            || !preg_match('/^[1-9][0-9]*$/D', (string) ($enrollment['IDPAG'] ?? ''))
        ) {
            throw \Prisma\Sif\Exception\SifException::conflict('Alumne PrisMa WEB approval is missing');
        }
        return [
            'eligible' => true,
            'discount_type' => 'ALUMNE_PRISMA',
            'rule_version' => self::APPROVED_CHECKOUT_RULE_VERSION,
            'reason' => 'PERSISTED_WEB_APPROVAL',
            'evidence' => [
                'source_type' => 'LEGACY_INSCRIPCIO',
                'source_id' => (int) $enrollment['ID'],
                'idpag' => (int) $enrollment['IDPAG'],
                'approved_type' => 1,
                'approved_state' => 1,
            ],
        ];
    }

    public function evaluate(array $history): array
    {
        foreach ($history as $row) {
            if (!is_array($row)) {
                continue;
            }

            // SQL excludes NULL statuses: NULL != 'D' AND NULL != 'M' is
            // UNKNOWN, not TRUE. An empty non-NULL status remains compatible.
            $statusValue = array_key_exists('INSC_CURS', $row)
                ? $row['INSC_CURS']
                : ($row['INSC CURS'] ?? null);
            if ($statusValue === null) {
                continue;
            }
            $status = strtoupper(trim((string) $statusValue));
            if (in_array($status, ['D', 'M'], true)) {
                continue;
            }

            $amountDue = $this->number($row['A_PAGAR'] ?? null);
            $amountPaid = $this->number($row['PAGAMENT'] ?? null);
            $generated = $this->generatedEqualsOne($row['GENERAT'] ?? null);
            $observations = strtoupper((string) ($row['OBSERVACIONS'] ?? ''));

            // Only the history repository can attest a reconciled legacy gift.
            $isGift = $status === 'R' || strtoupper((string) ($row['TIPUS_INSC'] ?? '')) === 'R'
                || str_contains($observations, 'CURS REGAL');
            if ($isGift && (!in_array($row['GIFT_RECONCILED'] ?? null, [1, '1'], true)
                || !is_numeric($row['A_PAGAR'] ?? null) || $amountDue !== 0.0)) {
                continue;
            }

            $reason = null;
            if ($amountDue > 0.0 && $amountPaid > 0.0) {
                $reason = 'POSITIVE_PAYMENT';
            } elseif ($amountDue === 0.0 && $isGift) {
                $reason = 'GIFT_COURSE';
            } elseif ($generated) {
                $reason = 'GENERATED';
            }

            if ($reason !== null) {
                return [
                    'eligible' => true,
                    'discount_type' => 'ALUMNE_PRISMA',
                    'rule_version' => self::RULE_VERSION,
                    'reason' => $reason,
                    'evidence' => [
                        'source_type' => 'LEGACY_INSCRIPCIO',
                        'source_id' => isset($row['ID']) ? (int) $row['ID'] : null,
                    ],
                ];
            }
        }

        return [
            'eligible' => false,
            'discount_type' => 'ALUMNE_PRISMA',
            'rule_version' => self::RULE_VERSION,
            'reason' => 'NO_ELIGIBLE_HISTORY',
            'evidence' => null,
        ];
    }

    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function generatedEqualsOne(mixed $value): bool
    {
        // Mirror the executable WEB query: GENERAT = 1, not PHP truthiness.
        // PDO may expose MySQL's numeric flag as an int or numeric string.
        return $value === true || (is_numeric($value) && (float) $value === 1.0);
    }
}
