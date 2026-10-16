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
        $statement = $connection->prepare('SELECT UUID_FACTURA, VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH
            FROM sif_legacy_summary_state WHERE SOURCE_TYPE = ? AND SOURCE_ID = ?');
        if ($statement === false || $statement->bind_param('si', $type, $id) === false
            || $statement->execute() === false || $statement->store_result() === false) {
            throw new RuntimeException('SIF_SUMMARY_UNAVAILABLE', 503);
        }
        $count = $statement->num_rows; // native mysqli_stmt exposes a property, not a method
        if ($count === 0) return null; // No SIF projection: retain the caller's historical path.
        if ($count !== 1) throw new RuntimeException('SIF_SUMMARY_INVOICE_AMBIGUOUS', 409);
        if ($statement->bind_result($invoice, $revision, $number, $state, $hash) === false
            || $statement->fetch() === false) {
            throw new RuntimeException('SIF_SUMMARY_UNAVAILABLE', 503);
        }
        if (!is_string($invoice) || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $invoice) !== 1
            || !ctype_digit((string) $revision) || strlen((string) $revision) > 18 || (int) $revision < 1
            || !is_string($number) || trim($number) === '' || strlen($number) > 120
            || !in_array($state, ['PENDING', 'PARTIAL', 'PAID', 'OVERPAID', 'REFUNDED', 'PARTIALLY_REFUNDED'], true)
            || !is_string($hash) || !hash_equals(hash('sha256', json_encode([$number, $state], JSON_THROW_ON_ERROR)), $hash)) {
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
