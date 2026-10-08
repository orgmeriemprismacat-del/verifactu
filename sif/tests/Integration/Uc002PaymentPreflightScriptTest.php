<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class Uc002PaymentPreflightScriptTest
{
    public function testPreflightCoversUc002RuntimeDependencies(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/preflight-uc002-payment.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-002 preflight script');
        }

        foreach ([
            "/src/autoload.php",
            "PHP_SAPI !== 'cli'",
            'environment_is_validation',
            'internal_api_key_id_configured',
            'internal_api_secret_configured',
            'payment_signed_path_configured',
            'payment_write_roles_configured',
            'database_connectivity',
            'schema_verified',
            'fiscal_chain_state_seeded',
            'factura_table',
            'factura_linia_table',
            'fact_rels_table',
            'factura_registres_table',
            'payment_transaction_table',
            'payment_allocation_table',
            'payment_external_receipt_claim_table',
            'internal_api_request_table',
            'payment_action_event_table',
            'enrollment_fund_movement_table',
            'external_receipt_claim_unique_key',
            'external_receipt_claim_delete_cascade',
            'enrollment_fund_idempotency_unique_key',
            'UC002_PREFLIGHT',
            'JSON_PRETTY_PRINT',
        ] as $expected) {
            Assert::stringContainsString($expected, $source);
        }

        if (str_contains($source, 'makeLegacy')
            || str_contains($source, 'SIF_LEGACY_DB_')
        ) {
            Assert::fail(
                'UC-002 preflight for an existing SIF invoice must not require the legacy DB'
            );
        }

        if (str_contains($source, 'issueInvoice(')) {
            Assert::fail('UC-002 preflight must never issue an invoice');
        }
    }
}
