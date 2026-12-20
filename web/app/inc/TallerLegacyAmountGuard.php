<?php
declare(strict_types=1);

/**
 * Defense in depth for historical TALLER forms, sandbox only.
 * This is NOT the SIF intent/confirmation/idempotency contract.
 */
final class TallerLegacyAmountGuard
{
    public static function cents(string $value): int
    {
        $value = trim($value);
        if (!preg_match('/^[0-9]{1,7}(?:[.,][0-9]{1,2})?$/D', $value)) {
            throw new RuntimeException('INVALID_TALLER_MONEY');
        }
        $parts = preg_split('/[.,]/', $value);
        $whole = (int) $parts[0];
        $decimals = isset($parts[1]) ? (int) str_pad($parts[1], 2, '0') : 0;
        return $whole * 100 + $decimals;
    }

    public static function euros(int $cents): string
    {
        if ($cents < 0) {
            throw new RuntimeException('INVALID_TALLER_CENTS');
        }
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** @return array<string, mixed> */
    public static function authorize(mysqli $connection, array $posted): array
    {
        $rawId = $posted['idPag'] ?? null;
        if (!is_string($rawId) && !is_int($rawId)) {
            throw new RuntimeException('TALLER_IDPAG_REQUIRED');
        }
        $idPag = filter_var((string) $rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($idPag)) {
            throw new RuntimeException('INVALID_TALLER_IDPAG');
        }

        $stmt = $connection->prepare(
            "SELECT CURS, A_PAGAR, PAGAMENT, FRACCIONAT, VALID_DESC
             FROM inscripcions
             WHERE IDPAG=? AND TIPUS_INSC='T' AND (`INSC CURS`='0' OR `INSC CURS`='1' OR `INSC CURS`='M')
             AND NOT EXISTS (SELECT 1 FROM inscripcions sibling WHERE sibling.IDPAG=inscripcions.IDPAG AND sibling.ID<>inscripcions.ID)
             LIMIT 2"
        );
        if (!$stmt) {
            throw new RuntimeException('TALLER_ENROLLMENT_QUERY_FAILED');
        }
        try {
            $stmt->bind_param('i', $idPag);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('TALLER_ENROLLMENT_NOT_UNIQUE');
            }
            $stmt->bind_result($code, $totalRaw, $paidRaw, $fractionalRaw, $validDiscountRaw);
            if (!$stmt->fetch()) {
                throw new RuntimeException('TALLER_ENROLLMENT_NOT_FOUND');
            }
        } finally {
            $stmt->close();
        }

        $course = (string) $code;
        if ($course === '' || $course === 'JASOM' || (string) $validDiscountRaw !== '1') {
            // JASOM has a separate academic approval gate; legacy TALLER cannot skip it.
            throw new RuntimeException('TALLER_NOT_AUTHORIZED');
        }
        if (!is_string($posted['codiCurs'] ?? null) || $posted['codiCurs'] !== $course) {
            throw new RuntimeException('TALLER_COURSE_MISMATCH');
        }

        $total = self::cents((string) $totalRaw);
        $paid = self::cents((string) ($paidRaw ?? '0'));
        $remaining = $total - $paid;
        if ($total <= 0 || $remaining <= 0) {
            throw new RuntimeException('TALLER_NO_BALANCE');
        }

        $fractional = (string) $fractionalRaw !== '0';
        if (($posted['frac'] ?? null) !== ($fractional ? '1' : '0')) {
            throw new RuntimeException('TALLER_FRACTIONAL_MISMATCH');
        }
        if (!is_string($posted['importPagare'] ?? null)) {
            throw new RuntimeException('TALLER_AMOUNT_REQUIRED');
        }
        $requested = self::cents($posted['importPagare']);
        if ($requested <= 0 || $requested > $remaining || (!$fractional && $requested !== $remaining)) {
            throw new RuntimeException('TALLER_AMOUNT_NOT_ALLOWED');
        }

        return [
            'idpag' => $idPag,
            'course_code' => $course,
            'total_amount' => self::euros($total),
            'already_paid_amount' => self::euros($paid),
            'payment_amount' => self::euros($requested),
            'payment_cents' => $requested,
            'fractional' => $fractional,
        ];
    }
}
