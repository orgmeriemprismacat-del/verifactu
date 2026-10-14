<?php
declare(strict_types=1);

/**
 * UC-014a: serialize same-person/same-edition legacy workshop registration.
 * This protects the remaining legacy INSERT under the WEB POST + CSRF
 * transport. The caller must supply the unmodified price string; never pass a float.
 */
final class TallerRegistrationPreflight
{
    public static function assertEligible(mysqli $db, string $code, string $document, string $quotedPrice): string
    {
        require_once __DIR__ . '/TallerLegacyAmountGuard.php';

        $code = trim($code);
        $document = strtoupper((string) preg_replace('/[\\s.\\-]+/u', '', trim($document)));
        if ($code === '' || strlen($code) > 40
            || preg_match('/^[A-Z0-9]{5,30}$/D', $document) !== 1) {
            throw new RuntimeException('TALLER_REGISTRATION_IDENTITY_INVALID');
        }

        // Only the active edition and active price are authoritative.
        $stmt = $db->prepare(
            "SELECT t.ANY, t.MES, p.IMPORT
             FROM info_taller t
             JOIN informacio i ON i.CODI_CURS = t.CODI_CURS
             JOIN preu p ON p.ID = t.ID_PREU
             WHERE t.CODI_CURS = ? AND t.ESTAT = 1
               AND t.DATAI >= CURRENT_DATE
               AND i.ESTAT = 1 AND i.TIPUS_CURS = 'T'
               AND p.DATAI <= CURRENT_TIMESTAMP
               AND (p.DATAF IS NULL OR p.DATAF >= CURRENT_TIMESTAMP)
             LIMIT 2"
        );
        if (!$stmt) throw new RuntimeException('TALLER_REGISTRATION_PRICE_QUERY_FAILED');
        try {
            $stmt->bind_param('s', $code);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('TALLER_REGISTRATION_OFFER_UNAVAILABLE');
            }
            $stmt->bind_result($year, $month, $tariff);
            if (!$stmt->fetch()) throw new RuntimeException('TALLER_REGISTRATION_OFFER_NOT_FOUND');
        } finally {
            $stmt->close();
        }
        $trusted = TallerLegacyAmountGuard::cents((string) $tariff);
        $submitted = TallerLegacyAmountGuard::cents($quotedPrice);
        if ($trusted <= 0 || $trusted !== $submitted) {
            throw new RuntimeException('TALLER_REGISTRATION_BROWSER_PRICE_MISMATCH');
        }

        // Identical submissions cannot independently insert two enrollments
        // even before a unique WEB constraint is introduced. The mysqli
        // connection retains the lock until it closes at request completion.
        $lockKey = 'SIF.TALLER.REG.' . substr(hash('sha256', $document . '|' . $code . '|' . $year . '|' . $month), 0, 40);
        $stmt = $db->prepare('SELECT GET_LOCK(?, 10)');
        if (!$stmt) throw new RuntimeException('TALLER_REGISTRATION_LOCK_QUERY_FAILED');
        try {
            $stmt->bind_param('s', $lockKey);
            $stmt->execute();
            $stmt->bind_result($locked);
            if (!$stmt->fetch() || (int) $locked !== 1) {
                throw new RuntimeException('TALLER_REGISTRATION_LOCK_NOT_ACQUIRED');
            }
        } finally {
            $stmt->close();
        }

        $stmt = $db->prepare(
            "SELECT ID FROM inscripcions
             WHERE UPPER(REPLACE(REPLACE(REPLACE(DNI, ' ', ''), '-', ''), '.', '')) = ?
               AND CURS = ? AND `ANY` = ? AND MES = ?
               AND TIPUS_INSC = 'T' AND UPPER(`INSC CURS`) <> 'D'
             LIMIT 1"
        );
        if (!$stmt) throw new RuntimeException('TALLER_REGISTRATION_DUPLICATE_QUERY_FAILED');
        try {
            $stmt->bind_param('ssis', $document, $code, $year, $month);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 0) {
                throw new RuntimeException('TALLER_REGISTRATION_ALREADY_EXISTS');
            }
        } finally {
            $stmt->close();
        }
        return $lockKey;
    }
}
