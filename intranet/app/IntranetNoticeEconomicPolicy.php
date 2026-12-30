<?php
declare(strict_types=1);

/**
 * Read-only status for ordinary course communications from WEB.inscripcions.
 * This is a commercial reminder, NOT a fiscal debt determination.
 * SIF remains authoritative for confirmed receipts and special cases.
 */
final class IntranetNoticeEconomicPolicy
{
    /**
     * The reader must return exactly one WEB enrollment and an explicit
     * shared-idpag result. Never accept an arbitrary browser-provided row.
     */
    public static function assess(int $idInsc, array $row): array
    {
        if ($idInsc <= 0
            || (int) ($row['ID'] ?? 0) !== $idInsc
            || !array_key_exists('A_PAGAR', $row)
            || !array_key_exists('PAGAMENT', $row)
            || !array_key_exists('TIPUS_INSC', $row)
            || !array_key_exists('INSC CURS', $row)
            || !array_key_exists('IDPAG', $row)
            || !array_key_exists('idpag_shared', $row)) {
            return self::review('WEB_ENROLLMENT_NOT_VERIFIED');
        }

        // Ordinary single-course enrollments only. A group, pack, withdrawal,
        // cancelled/changed course or shared payer requires its own workflow.
        if (!in_array($row['ENTITAT'] ?? null, [null, ''], true)
            || !in_array($row['TIPUS_INSC'], [null, '', 'I'], true)) {
            return self::review('SPECIAL_ENROLLMENT_REVIEW_REQUIRED');
        }
        if (!in_array((string) $row['INSC CURS'], ['0', '1', 'M'], true)) {
            return self::review('ENROLLMENT_STATUS_REVIEW_REQUIRED');
        }
        if (!is_bool($row['idpag_shared']) || $row['idpag_shared']) {
            return self::review('SHARED_PAYMENT_SCOPE_REVIEW_REQUIRED');
        }

        $due = self::parseCents($row['A_PAGAR']);
        // The original WEB model represents a not-yet-paid enrollment with
        // PAGAMENT = 0, NULL or empty; NEVER interpret a missing A_PAGAR as 0.
        $paid = in_array($row['PAGAMENT'], [null, ''], true)
            ? 0 : self::parseCents($row['PAGAMENT']);
        if ($due === null || $paid === null || $paid > $due) {
            return self::review('WEB_PAYMENT_VALUES_INCONSISTENT');
        }

        $rawIdpag = $row['IDPAG'];
        if ($rawIdpag !== null && $rawIdpag !== ''
            && (!is_string($rawIdpag) && !is_int($rawIdpag)
                || preg_match('/^(0|[1-9][0-9]{0,9})$/D', (string) $rawIdpag) !== 1
                || (float) $rawIdpag > 2147483647)) {
            return self::review('WEB_IDPAG_INVALID');
        }
        $canOpenSecretaryLink = $rawIdpag !== null && $rawIdpag !== ''
            && (int) $rawIdpag > 0;
        $outstanding = $due - $paid;
        $paymentState = $due === 0 ? 'NO_PAYMENT_REQUIRED'
            : ($outstanding === 0 ? 'PAID' : ($paid === 0 ? 'UNPAID' : 'PARTIAL'));

        return [
            'status' => $outstanding > 0 ? 'PENDING' : 'COVERED',
            'payment_state' => $paymentState,
            'amount_due' => self::money($outstanding),
            'amount_applied' => self::money($paid),
            'payment_instructions_allowed' => $outstanding > 0,
            'staff_payment_link_available' => $outstanding > 0 && $canOpenSecretaryLink,
            'source' => 'WEB_INSCRIPCIONS',
            'reason' => $outstanding > 0 ? 'WEB_COMMERCIAL_BALANCE_PENDING' : 'WEB_COMMERCIAL_BALANCE_COVERED',
        ];
    }

    private static function parseCents(mixed $value): ?int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^([0-9]{1,9})(?:\.([0-9]{1,2}))?$/D', (string) $value, $m) !== 1) {
            return null;
        }
        return (int) $m[1] * 100
            + (int) str_pad($m[2] ?? '', 2, '0', STR_PAD_RIGHT);
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function review(string $reason): array
    {
        return [
            'status' => 'REVIEW',
            'payment_state' => 'REVIEW',
            'amount_due' => null,
            'amount_applied' => null,
            'payment_instructions_allowed' => false,
            'staff_payment_link_available' => false,
            'source' => 'WEB_INSCRIPCIONS',
            'reason' => $reason,
        ];
    }
}
