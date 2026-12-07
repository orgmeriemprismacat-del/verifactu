<?php

declare(strict_types=1);

/** Read-only WEB projection. Payment/academic authorization always remains at SIF. */
final class SifLegacySummaryReader
{
    public static function read(object $connection, string $type, int $id): ?array
    {
        if (!in_array($type, ['REGAL', 'INSCRIPCIO'], true) || $id < 1) {
            throw new RuntimeException('SIF_SUMMARY_SOURCE_INVALID', 422);
        }
        // mysqli in strict reporting mode *throws* on a missing table, invalid
        // statement, broken connection, or failed fetch. Never expose database
        // diagnostics or silently fall back to a stale legacy paid marker.
        // Keep business-level 409 validation outside this transport boundary.
        try {
            $statement = $connection->prepare('SELECT UUID_FACTURA, VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH
                FROM sif_legacy_summary_state WHERE SOURCE_TYPE = ? AND SOURCE_ID = ?');
            if ($statement === false || $statement->bind_param('si', $type, $id) === false
                || $statement->execute() === false || $statement->store_result() === false) {
                throw new RuntimeException('SIF_SUMMARY_UNAVAILABLE', 503);
            }
            $count = $statement->num_rows; // mysqli_stmt property, not a method
            $readOk = $count === 1
                ? $statement->bind_result($invoice, $revision, $number, $state, $hash) !== false
                    && $statement->fetch() === true
                : false;
        } catch (\Throwable) {
            throw new RuntimeException('SIF_SUMMARY_UNAVAILABLE', 503);
        }
        if ($count === 0) {
            // No current state is not proof that this source was never projected.
            // If immutable history survives a lost state row, the old FACT_REL
            // must not be allowed to resurrect a stale paid state. This read
            // remains on the same WEB connection; it does not write or call SIF.
            try {
                $history = $connection->prepare('SELECT 1 FROM sif_legacy_summary_history
                    WHERE SOURCE_TYPE = ? AND SOURCE_ID = ? LIMIT 1');
                if ($history === false || $history->bind_param('si', $type, $id) === false
                    || $history->execute() === false || $history->store_result() === false) {
                    throw new RuntimeException('SIF_SUMMARY_UNAVAILABLE', 503);
                }
                $hasHistory = $history->num_rows > 0;
            } catch (\Throwable) {
                throw new RuntimeException('SIF_SUMMARY_UNAVAILABLE', 503);
            }
            if ($hasHistory) {
                throw new RuntimeException('SIF_SUMMARY_STATE_MISSING', 409);
            }
            return null; // Only truly untracked sources may use the historical path.
        }
        if ($count !== 1) throw new RuntimeException('SIF_SUMMARY_INVOICE_AMBIGUOUS', 409);
        if (!$readOk) throw new RuntimeException('SIF_SUMMARY_UNAVAILABLE', 503);
        // Corrupt UTF-8 in the recorded number/state also fails closed without
        // leaking the json_encode exception or treating the row as absent.
        try {
            $observedHash = hash('sha256', json_encode([$number, $state], JSON_THROW_ON_ERROR));
        } catch (\Throwable) {
            throw new RuntimeException('SIF_SUMMARY_CORRUPT', 409);
        }
        if (!is_string($invoice) || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $invoice) !== 1
            || !ctype_digit((string) $revision) || strlen((string) $revision) > 18 || (int) $revision < 1
            || !is_string($number) || trim($number) === '' || strlen($number) > 120
            || !in_array($state, ['PENDING', 'PARTIAL', 'PAID', 'OVERPAID', 'REFUNDED', 'PARTIALLY_REFUNDED'], true)
            || !is_string($hash) || !hash_equals($observedHash, $hash)) {
            throw new RuntimeException('SIF_SUMMARY_CORRUPT', 409);
        }
        return ['uuid_factura' => $invoice, 'revision' => (int) $revision,
            'num_visible' => $number, 'estat_cobrament' => $state];
    }

    public static function paid(array $summary): bool
    {
        return in_array($summary['estat_cobrament'], ['PAID', 'OVERPAID'], true);
    }
}
