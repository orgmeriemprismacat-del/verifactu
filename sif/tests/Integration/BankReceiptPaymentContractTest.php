<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class BankReceiptPaymentContractTest
{
    public function testSignedBankReceiptEndpointKeepsIdentityAndAuditServerSide(): void
    {
        $root = dirname(__DIR__, 2);
        $api = file_get_contents($root . '/public/api/payments/bank-receipt.php');
        $config = file_get_contents($root . '/config/sif.php');

        if ($api === false || $config === false) {
            Assert::fail('Could not read bank receipt API contract files');
        }

        foreach ([
            'InternalApiAuthenticator',
            'bank_receipt_signed_path',
            'reconcile_roles',
            'BankReceiptPaymentService',
            'PaymentActionGateway',
            'PaymentActionEventRepository',
            'register($txDb, $payload)',
            "\$payload['created_by'] = (string) (\$actor['actor_id']",
            'external_receipt_type',
            'external_receipt_id',
        ] as $required) {
            Assert::stringContainsString($required, $api);
        }

        Assert::stringContainsString(
            'SIF_INTERNAL_BANK_RECEIPT_SIGNED_PATH',
            $config
        );
        Assert::stringContainsString(
            '/api/payments/bank-receipt.php',
            $config
        );

        foreach ([
            "\$payload['actor_id']",
            "\$payload['roles']",
            'SIF_INTERNAL_API_SECRET',
        ] as $browserControlled) {
            if (str_contains($api, $browserControlled)) {
                Assert::fail(
                    'Bank receipt endpoint must not accept identity/signing material from request JSON'
                );
            }
        }
    }

    public function testPreflightCoversReceiptIdentityAuditAndSchemaDependencies(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/preflight-bank-receipt.php'
        );
        if ($source === false) {
            Assert::fail('Could not read bank receipt preflight');
        }

        foreach ([
            'environment_not_production',
            'internal_api_key_configured',
            'internal_api_secret_configured',
            'bank_receipt_signed_path_configured',
            'payment_reconcile_roles_configured',
            'bank_receipt_service_present',
            'bank_receipt_endpoint_present',
            'payment_transaction_table',
            'payment_allocation_table',
            'payment_external_receipt_claim_table',
            'payment_action_event_table',
            'internal_api_request_table',
            'payment_payload_hash_version_column',
            'payment_bank_name_column',
            'payment_provider_ref_column',
            'production_authorized',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }
    }

    public function testGlobalGoNoGoRequiresBankReceiptCircuit(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/go-no-go-preproduction.php'
        );
        if ($source === false) {
            Assert::fail('Could not read global go/no-go script');
        }

        foreach ([
            'bank_receipt_reconciliation_circuit_present',
            'BankReceiptPaymentService.php',
            'public/api/payments/bank-receipt.php',
            'preflight-bank-receipt.php',
            'payment_external_receipt_claim',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }
    }
}
