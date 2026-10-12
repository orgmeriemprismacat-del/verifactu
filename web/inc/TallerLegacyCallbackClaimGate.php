<?php
declare(strict_types=1);

/**
 * At-most-once *entry* for the sandbox legacy callback, not proof of fiscal
 * completion. A crash after this insert requires human review, never replay.
 */
final class TallerLegacyCallbackClaimGate
{
    public static function claim(mysqli $db, string $order, int $idpag, int $cents, string $paramsSha256): void
    {
        self::validate($order, $idpag, $cents, $paramsSha256);
        $nameResult = $db->query('SELECT DATABASE() AS current_db');
        $row = $nameResult instanceof mysqli_result ? $nameResult->fetch_assoc() : null;
        if ($nameResult instanceof mysqli_result) $nameResult->free();
        $database = is_array($row) ? (string) ($row['current_db'] ?? '') : '';
        if (!in_array($database, ['web_dev', 'gestio_dev', 'web_test', 'gestio_test'], true)) {
            throw new RuntimeException('TALLER_CALLBACK_CLAIM_DATABASE_NOT_ALLOWED');
        }
        $stmt = $db->prepare(
            "INSERT INTO taller_legacy_callback_claim
                 (DS_ORDER, IDPAG, AMOUNT_CENTS, PARAMETERS_SHA256, STATUS)
             VALUES (?, ?, ?, ?, 'CLAIMED_REVIEW_IF_INTERRUPTED')"
        );
        if (!$stmt) throw new RuntimeException('TALLER_CALLBACK_CLAIM_TABLE_NOT_READY');
        try {
            $stmt->bind_param('siis', $order, $idpag, $cents, $paramsSha256);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                throw new RuntimeException('TALLER_CALLBACK_ALREADY_CLAIMED');
            }
        } catch (mysqli_sql_exception $e) {
            // Includes unique constraint DS_ORDER, missing schema and DB errors.
            // Never retry legacy payment side effects automatically.
            throw new RuntimeException('TALLER_CALLBACK_CLAIM_REQUIRES_REVIEW', 0, $e);
        } finally {
            $stmt->close();
        }
    }

    public static function validate(string $order, int $idpag, int $cents, string $paramsSha256): void
    {
        if (!preg_match('/^[0-9]{4,12}$/D', $order)
            || $idpag <= 0 || $cents <= 0 || $cents > 999999999
            || !preg_match('/^[a-f0-9]{64}$/D', $paramsSha256)) {
            throw new RuntimeException('TALLER_CALLBACK_CLAIM_IDENTITY_INVALID');
        }
    }
}
