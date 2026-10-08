<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class RedsysGroupPreproductionScriptTest
{
    public function testScriptBuildsPreproductionGroupProcessor(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/scripts/process-redsys-group.php');

        if ($source === false) {
            Assert::fail('Could not read Redsys group preproduction script');
        }

        Assert::stringContainsString('/src/autoload.php', $source);
        Assert::stringContainsString('PHP_SAPI !== \'cli\'', $source);
        Assert::stringContainsString('SIF_ENV=production', $source);
        Assert::stringContainsString('ConnectionFactory::make($config)', $source);
        Assert::stringContainsString('ConnectionFactory::makeLegacy($config)', $source);
        Assert::stringContainsString('new RedsysGroupInvoiceService(', $source);
        Assert::stringContainsString('new LegacySyncService(new LegacySyncRepository())', $source);
        Assert::stringContainsString('new LegacyGroupSnapshotRepository()', $source);
        Assert::stringContainsString('new LegacyGroupInvoicePayloadBuilder()', $source);
        Assert::stringContainsString('new RedsysInvoicePayloadBuilder($notifications)', $source);
        Assert::stringContainsString('$service->issueFromValidatedNotification($sifDb, $legacyDb, $dsOrder)', $source);
        Assert::stringContainsString('--sync-legacy', $source);
        Assert::stringContainsString('syncAfterSifSuccess(', $source);
        Assert::stringContainsString("'GROUP_PAYMENT'", $source);
        Assert::stringContainsString('syncGroupPaymentProjection(', $source);
        Assert::stringContainsString("'paid_total'", $source);
        Assert::stringContainsString('legacy_sync_executed', $source);
        Assert::stringContainsString('JSON_PRETTY_PRINT', $source);

        if (str_contains($source, 'RedsysSignatureValidator')) {
            Assert::fail('Group processor must consume an already validated notification, not re-parse Redsys POST.');
        }
    }

    public function testVerifierUsesOneInvoiceMultiplePaymentsModel(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/verify-redsys-group-preproduction.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read Redsys group preproduction verifier');
        }

        Assert::stringContainsString("['operation']['uuid']", $source);
        Assert::stringContainsString("'GRUP_INVOICE'", $source);
        Assert::stringContainsString('snapshot_total', $source);
        Assert::stringContainsString('invoice_represents_full_group_obligation', $source);
        Assert::stringContainsString("['PENDING', 'PARTIAL', 'PAID']", $source);
        Assert::stringContainsString('current_redsys_charge_matches_intent', $source);
        Assert::stringContainsString('commercial_parties_staged', $source);
        Assert::stringContainsString('invoice_line_cardinality_matches_group', $source);
        Assert::stringContainsString('cumulative_payment_matches_staged_state', $source);
        Assert::stringContainsString('invoice_payment_status_matches_cumulative', $source);
        Assert::stringContainsString('single_fiscal_record_for_group_invoice', $source);
        Assert::stringContainsString('single_fiscal_queue_for_group_invoice', $source);
        Assert::stringContainsString('invoice_origin_is_compatible_with_group_flow', $source);
        Assert::stringContainsString('EMESA_ABANS_COBRAMENT', $source);
        Assert::stringContainsString('legacy_paid_projection_matches_sif', $source);
        Assert::stringContainsString('legacy_invoice_marker_complete', $source);
        Assert::stringContainsString('legacy_morosity_state_matches_payment', $source);

        if (str_contains($source, "SOURCE_TYPE'] ?? '') === 'GROUP_PAYMENT'")) {
            Assert::fail('Verifier must not use the superseded payment-as-obligation model.');
        }
    }
}
