<?php
declare(strict_types=1);
require_once __DIR__ . '/InvoiceReadDatabaseConnection.php';
final class ConnexioWeb extends InvoiceReadDatabaseConnection
{
    protected function configurationPrefix(): string { return 'SIF_LEGACY_DB'; }
    protected function developmentDatabase(): string { return 'web_dev'; }
    protected function testDatabase(): string { return 'sif_test_uc001_identity_web'; }
}
