<?php
declare(strict_types=1);
require_once __DIR__ . '/InvoiceReadDatabaseConnection.php';
final class ConnexioIntranet extends InvoiceReadDatabaseConnection
{
    protected function configurationPrefix(): string { return 'SIF_LEGACY_INTRANET_DB'; }
    protected function developmentDatabase(): string { return 'intra_dev'; }
    protected function testDatabase(): string { return 'sif_test_uc001_identity_intra'; }
}
