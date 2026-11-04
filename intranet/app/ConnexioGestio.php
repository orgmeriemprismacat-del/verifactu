<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/InvoiceReadDatabaseConnection.php';

/** Historical reader only: never issue fiscal documents in GESTIO. */
final class ConnexioGestio extends InvoiceReadDatabaseConnection
{
    protected function configurationPrefix(): string { return 'SIF_LEGACY_HISTORY_DB'; }
    protected function developmentDatabase(): string { return 'gestio_dev'; }
    protected function testDatabase(): string { return 'sif_test_uc001_history_gestio'; }
}
