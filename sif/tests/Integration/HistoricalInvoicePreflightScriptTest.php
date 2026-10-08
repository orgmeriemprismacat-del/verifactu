<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoicePreflightScriptTest
{
    public function testPreflightIsReadOnlyAndChecksCutoverDependencies(): void
    {
        $root = dirname(__DIR__, 2);
        $source = file_get_contents(
            $root . '/scripts/preflight-historical-invoices.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read historical invoice preflight script');
        }

        Assert::stringContainsString('PHP_SAPI', $source);
        Assert::stringContainsString('SIF_ENV=production', $source);
        Assert::stringContainsString('ConnectionFactory::makeLegacy($config)', $source);
        Assert::stringContainsString('HistoricalInvoiceInventoryService', $source);
        Assert::stringContainsString('HistoricalInvoiceMaterialEvidenceVerifier', $source);
        Assert::stringContainsString('--material-evidence-file=', $source);
        Assert::stringContainsString('HistoricalInvoiceCandidatePreflightService', $source);
        Assert::stringContainsString('HistoricalInvoicePayloadBuilderFactory::fromConfig($config)', $source);
        Assert::stringContainsString('single_issuer_mode', $source);
        Assert::stringContainsString('single_issuer_configured', $source);
        Assert::stringContainsString('--payload-file=', $source);
        Assert::stringContainsString('--evidence-file=', $source);
        Assert::stringContainsString('writePrivateEvidenceFile', $source);
        Assert::stringContainsString('promotion evidence can only be written in preproduction', $source);
        Assert::stringContainsString('chmod($temporary, 0600)', $source);
        Assert::stringContainsString('evidence target already exists', $source);
        Assert::stringContainsString('outside the SIF release tree', $source);
        Assert::stringContainsString('candidate_payloads_complete', $source);
        Assert::stringContainsString('candidate_payloads_scope_exact', $source);
        Assert::stringContainsString('candidate_payloads_match_legacy_source', $source);
        Assert::stringContainsString('legacy_material_hash', $source);
        Assert::stringContainsString('candidateMatchesLegacySource', $source);
        Assert::stringContainsString('unexpected_legacy_ids', $source);
        Assert::stringContainsString('candidate_payloads_valid', $source);
        Assert::stringContainsString("candidate['payload_hash']", $source);
        Assert::stringContainsString("hash('sha256', $rawCandidatePayload)", $source);
        Assert::stringContainsString('operationally_reconciled', $source);
        Assert::stringContainsString('materially_reconciled', $source);
        Assert::stringContainsString('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS', $source);
        Assert::stringContainsString('SIF_UC007_QUERY_ENABLED', $source);
        Assert::stringContainsString('ready_for_controlled_migration', $source);
        Assert::stringContainsString('ready_to_close_reconciliation', $source);
        Assert::stringContainsString("'read_only' => true", $source);
        Assert::stringContainsString("'production_authorized' => false", $source);

        foreach ([
            'importHistoricalInvoice(',
            'INSERT INTO historical_invoice_legacy_coverage',
            'issueInvoice(',
            'registerPayment(',
            'INSERT INTO factura',
            'UPDATE factures',
            'DELETE FROM factures',
        ] as $forbidden) {
            Assert::same(false, str_contains($source, $forbidden));
        }
    }
}
