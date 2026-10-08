<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class InvoiceQueryPreflightScriptTest
{
    public function testPreflightChecksUc007AndUc080ReadinessWithoutMutatingData(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/preflight-invoice-query.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-007 invoice query preflight script');
        }

        foreach ([
            "PHP_SAPI !== 'cli'",
            'environment_declared',
            'environment_supported',
            'supportedEnvironment',
            'invoice_full_read_roles_configured',
            'invoice_any_read_role_configured',
            'invoice_read_role_sets_disjoint',
            'invoice_query_max_results_valid',
            'internal_api_key_id_configured',
            'internal_api_secret_configured',
            'internal_api_secret_strong',
            'invoice_read_roles_not_placeholders',
            'invoice_read_roles_fit_audit_schema',
            'rolesFitAuditSchema',
            'configuredValue',
            'rolesAreConfigured',
            'internal_api_clock_skew_valid',
            'internal_api_replay_retention_valid',
            'invoice_query_signed_path_configured',
            'document_signed_path_configured',
            'document_root_configured',
            'document_root_exists',
            'document_root_readable',
            'document_root_writable',
            'document_root_outside_public_root',
            'documentRootIsPrivate',
            'document_max_bytes_valid',
            'sif_database_connectivity',
            'factura_table',
            'factura_linia_table',
            'fact_rels_table',
            'factura_rectificacio_table',
            'payment_transaction_table',
            'payment_allocation_table',
            'factura_registres_table',
            'factura_documents_table',
            'fiscal_document_access_table',
            'internal_api_request_table',
            "'scope' => 'uc-007-sif-readiness'",
            "'read_only' => true",
            'internal_api_request_request_id_unique',
            'uniqueSingleColumnIndex',
            'factura_documents_hash_column',
            'factura_documents_storage_ref_column',
            'fact_rels_visible_alumne_column',
            'rectification_original_column',
            'rectification_rectifying_column',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        foreach ([
            'INSERT INTO ',
            'UPDATE ',
            'DELETE FROM ',
            'issueInvoice(',
            'registerPayment(',
            'append(',
            'file_put_contents(',
            'unlink(',
            'mkdir(',
        ] as $mutation) {
            if (str_contains($source, $mutation)) {
                Assert::fail('UC-007 preflight must remain read-only: ' . $mutation);
            }
        }

        if (str_contains($source, "\$result['secret']")) {
            Assert::fail('UC-007 preflight must never expose the internal API secret.');
        }

        Assert::stringContainsString("'configured_role_counts'", $source);
        Assert::stringContainsString("'ready' => \$failed === []", $source);
    }
}
