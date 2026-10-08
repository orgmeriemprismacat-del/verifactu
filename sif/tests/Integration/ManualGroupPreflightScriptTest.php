<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class ManualGroupPreflightScriptTest
{
    public function testScriptChecksManualGroupCommercialReadinessWithoutIssuingInvoices(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/scripts/preflight-manual-group.php');

        if ($source === false) {
            Assert::fail('Could not read manual group preflight script');
        }

        Assert::stringContainsString('/src/autoload.php', $source);
        Assert::stringContainsString('PHP_SAPI !== \'cli\'', $source);
        Assert::stringContainsString('environment_not_production', $source);
        Assert::stringContainsString('legacy_db_configured', $source);
        Assert::stringContainsString('sif_database_connectivity', $source);
        Assert::stringContainsString('legacy_database_connectivity', $source);
        Assert::stringContainsString('payment_transaction', $source);
        Assert::stringContainsString('payment_allocation', $source);
        Assert::stringContainsString('commercial_operation', $source);
        Assert::stringContainsString('commercial_operation_party', $source);
        Assert::stringContainsString('commercial_operation_line', $source);
        Assert::stringContainsString('operation_line_invoice_link', $source);
        Assert::stringContainsString('GroupInvoiceCommercialStager.php', $source);
        Assert::stringContainsString('inscripcions', $source);
        Assert::stringContainsString('respGrups', $source);
        Assert::stringContainsString('curs', $source);
        Assert::stringContainsString('fiscal_chain_state', $source);
        Assert::stringContainsString('JSON_PRETTY_PRINT', $source);

        if (str_contains($source, 'new ManualGroupInvoiceService(')
            || str_contains($source, 'issueInvoice(')
        ) {
            Assert::fail('Manual group preflight must not construct the invoice orchestrator.');
        }

        if (str_contains($source, 'SIF_REDSYS_MERCHANT_KEY')) {
            Assert::fail('Manual group preflight must not require Redsys readiness.');
        }
    }
}
