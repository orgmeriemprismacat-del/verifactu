<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class InvoiceBeforePaymentPreflightScriptTest
{
    public function testPreflightChecksInvoiceBeforePaymentReadinessOnlyInSif(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/scripts/preflight-invoice-before-payment.php');

        if ($source === false) {
            Assert::fail('Could not read invoice before payment preflight script');
        }

        Assert::stringContainsString('/src/autoload.php', $source);
        Assert::stringContainsString('PHP_SAPI !== \'cli\'', $source);
        Assert::stringContainsString('environment_not_production', $source);
        Assert::stringContainsString('sif_database_connectivity', $source);
        Assert::stringContainsString('factura_table', $source);
        Assert::stringContainsString('factura_linia_table', $source);
        Assert::stringContainsString('factura_registres_table', $source);
        Assert::stringContainsString('fiscal_queue_table', $source);
        Assert::stringContainsString('invoice_before_payment_coverage_table', $source);
        Assert::stringContainsString('InvoiceBeforePaymentCoverageAuditService', $source);
        Assert::stringContainsString('uc004_coverage_complete', $source);
        Assert::stringContainsString('uc004_coverage_not_orphaned', $source);
        Assert::stringContainsString('uc004_coverage_idempotency_matches', $source);
        Assert::stringContainsString('coverage_audit', $source);
        Assert::stringContainsString('payment_transaction_table', $source);
        Assert::stringContainsString('payment_allocation_table', $source);
        Assert::stringContainsString('fiscal_chain_state_seeded', $source);
        Assert::stringContainsString('internal_api_key_id_configured', $source);
        Assert::stringContainsString('internal_api_secret_strong', $source);
        Assert::stringContainsString('internal_api_clock_skew_bounded', $source);
        Assert::stringContainsString('uc004_signed_path_exact', $source);
        Assert::stringContainsString('uc004_document_signed_path_exact', $source);
        Assert::stringContainsString('uc004_write_roles_configured', $source);
        Assert::stringContainsString('/api/factures/before-payment.php', $source);
        Assert::stringContainsString('/api/factures/before-payment-document.php', $source);
        Assert::stringContainsString('strlen($secret) >= 32', $source);
        Assert::stringContainsString('issuer_identity_configured', $source);
        Assert::stringContainsString('issuer_fiscal_domicile_configured', $source);
        Assert::stringContainsString('document_root_writable', $source);
        Assert::stringContainsString('document_generator_version_configured', $source);
        Assert::stringContainsString('verifactu_qr_url_valid', $source);
        Assert::stringContainsString('verifactu_qr_size_valid', $source);
        Assert::stringContainsString('qrencode_available', $source);
        Assert::stringContainsString('zbarimg_available', $source);
        Assert::stringContainsString('dompdf_available', $source);
        Assert::stringContainsString("G00000000", $source);
        Assert::stringContainsString('JSON_PRETTY_PRINT', $source);

        if (str_contains($source, 'makeLegacy') || str_contains($source, 'redsys_merchant_key_configured')) {
            Assert::fail('Invoice before payment preflight must not require legacy or Redsys.');
        }

        if (str_contains($source, 'issueInvoice(') || str_contains($source, 'registerPayment(')) {
            Assert::fail('Invoice before payment preflight must not mutate fiscal or payment data.');
        }
    }
}
