<?php
declare(strict_types=1);

/**
 * UC-014a PAY checkout gate. The browser supplies neither product availability
 * nor price. All money and product classification come from WEB authoritative
 * records and must be independently revalidated by the SIF intent service.
 */
final class TallerCanonicalPaymentGate
{
    /** @return array<string,mixed> */
    public static function assertCanPrepare(mysqli $db, array $posted): array
    {
        require_once __DIR__ . '/TallerLegacyAmountGuard.php';

        $idpag = (string) ($posted['idPag'] ?? '');
        if (preg_match('/^[1-9][0-9]*$/D', $idpag) !== 1
            || (string) (int) $idpag !== $idpag) {
            throw new RuntimeException('TALLER_IDPAG_INVALID');
        }

        $stmt = $db->prepare(
            "SELECT i.ID, i.CURS, i.A_PAGAR, i.PAGAMENT, i.FRACCIONAT,
                    i.TIPUS_DESC, i.VALID_DESC, f.TITOL, p.IMPORT
             FROM inscripcions i
             JOIN info_taller t
               ON t.CODI_CURS = i.CURS AND t.ANY = i.ANY AND t.MES = i.MES
             JOIN informacio f
               ON f.CODI_CURS = i.CURS
             JOIN preu p ON p.ID = t.ID_PREU
             WHERE i.IDPAG = ? AND i.TIPUS_INSC = 'T'
               AND i.`INSC CURS` IN ('0','1','M')
               AND t.ESTAT = 1 AND f.ESTAT = 1 AND f.TIPUS_CURS = 'T'
               AND t.DATAI >= CURRENT_DATE
               AND p.DATAI <= CURRENT_TIMESTAMP
               AND (p.DATAF IS NULL OR p.DATAF >= CURRENT_TIMESTAMP)
             LIMIT 2"
        );
        if (!$stmt) {
            throw new RuntimeException('TALLER_AVAILABILITY_QUERY_FAILED');
        }
        try {
            $stmt->bind_param('s', $idpag);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('TALLER_NOT_AVAILABLE_OR_AMBIGUOUS');
            }
            $stmt->bind_result($idInsc, $code, $totalRaw, $paidRaw, $fractional,
                $discountType, $discountStatus, $title, $activeTariff);
            if (!$stmt->fetch()) {
                throw new RuntimeException('TALLER_NOT_AVAILABLE');
            }
        } finally {
            $stmt->close();
        }

        if ((int) $idInsc <= 0 || trim((string) $title) === ''
            || (int) $fractional !== 0
            || (int) $discountType !== 0 || (int) $discountStatus !== 1) {
            throw new RuntimeException('TALLER_CHECKOUT_NOT_AUTHORIZED');
        }
        if (isset($posted['codiCurs'])
            && (!is_string($posted['codiCurs'])
                || !hash_equals((string) $code, $posted['codiCurs']))) {
            throw new RuntimeException('TALLER_COURSE_CODE_MISMATCH');
        }

        $total = TallerLegacyAmountGuard::cents((string) $totalRaw);
        $tariff = TallerLegacyAmountGuard::cents((string) $activeTariff);
        $paid = TallerLegacyAmountGuard::cents((string) ($paidRaw ?? '0'));
        if ($tariff <= 0 || $total !== $tariff || $paid < 0 || $paid >= $total) {
            throw new RuntimeException('TALLER_PRICE_OR_BALANCE_CONFLICT');
        }
        $due = $total - $paid;
        $requested = TallerLegacyAmountGuard::cents((string) ($posted['importPagare'] ?? ''));
        if ($requested !== $due) {
            throw new RuntimeException('TALLER_REQUESTED_AMOUNT_CONFLICT');
        }

        return [
            'idpag' => (int) $idpag,
            'enrollment_id' => (int) $idInsc,
            'course_code' => (string) $code,
            'course_title' => (string) $title,
            'total_amount' => TallerLegacyAmountGuard::euros($total),
            'already_paid_amount' => TallerLegacyAmountGuard::euros($paid),
            'payment_amount' => TallerLegacyAmountGuard::euros($due),
            'fractional' => false,
            'product_variant' => 'TALLER',
        ];
    }
}
