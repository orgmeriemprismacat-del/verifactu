<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class Uc002PaymentEvidenceScriptTest
{
    public function testEvidenceVerifierIsReadOnlyAndCoversUc002Ledgers(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/verify-uc002-payment-evidence.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-002 evidence verifier');
        }

        foreach ([
            "/src/autoload.php",
            "PHP_SAPI !== 'cli'",
            'SIF_UC002_EVIDENCE_ALLOW_PRODUCTION',
            '--uuid-payment=',
            '--reference=',
            '--ds-order=',
            'payment_transaction',
            'payment_allocation',
            'payment_external_receipt_claim',
            'RECEIPT_TYPE',
            'RECEIPT_VALUE',
            'uniquePaymentRows',
            'enrollment_fund_movement',
            'payment_action_event',
            'internal_api_request',
            'factura_registres',
            'allocation_sum_matches_payment',
            'has_external_receipt_claim_when_expected',
            'has_requested_payment_event',
            'has_success_terminal_payment_event',
            'all_audited_requests_have_replay_claim',
            'fund_attribution_present_when_required',
            'fund_sum_matches_payment_when_present',
            'fund_targets_match_invoice_lines',
            'FISCAL_REGISTER_COUNT',
            'UC002_PAYMENT',
            'JSON_PRETTY_PRINT',
        ] as $expected) {
            Assert::stringContainsString($expected, $source);
        }

        foreach (['INSERT ', 'UPDATE ', 'DELETE ', 'TRUNCATE ', 'REPLACE '] as $mutation) {
            if (stripos($source, $mutation) !== false) {
                Assert::fail(
                    'UC-002 evidence verifier must remain read-only: '
                    . trim($mutation)
                );
            }
        }
    }
}
