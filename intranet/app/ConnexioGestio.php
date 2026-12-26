<?php
declare(strict_types=1);
require_once __DIR__ . '/InvoiceReadDatabaseConnection.php';

/** Historical reader only: never issue fiscal documents in GESTIO. */
final class ConnexioGestio extends InvoiceReadDatabaseConnection
{
    protected function configurationPrefix(): string { return 'SIF_LEGACY_HISTORY_DB'; }
    protected function developmentDatabase(): string { return 'gestio_dev'; }
    protected function testDatabase(): string { return 'sif_test_uc001_history_gestio'; }

    /** Attest the actual selected historical schema; no fallback or legacy write. */
    protected function initializeReadConnection(mysqli $connection, string $database): void
    {
        $stage = 'SCHEMA';
        try {
            $result = $connection->query('SELECT DATABASE()');
            if ($result === false) throw new RuntimeException('SCHEMA');
            try { $actual = $result->fetch_row()[0] ?? null; }
            finally { $result->free(); }
            if ($actual !== $database) throw new RuntimeException('SCHEMA');
            $stage = 'READ_ONLY';
            if ($connection->query('SET SESSION TRANSACTION READ ONLY') !== true) {
                throw new RuntimeException('READ_ONLY');
            }
        } catch (Throwable) {
            error_log('INTRA_GESTIO_HISTORY_' . $stage . '_FAILED');
            throw new RuntimeException('INTRA_GESTIO_HISTORY_' . $stage . '_FAILED', 503);
        }
    }
}
