<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;

final class InvoiceIssuePreproductionVerificationTest
{
    public function testVerifierRequiresInvoiceUuidBeforeTouchingDatabase(): void
    {
        $result = ScriptRunner::run(
            'scripts/verify-invoice-issue-preproduction.php',
            ['SIF_ENV' => 'test']
        );

        Assert::same(1, $result['exit_code']);
        Assert::same('', $result['stderr']);

        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['checks']['uuid_factura_valid']);
        Assert::same(
            'php sif/scripts/verify-invoice-issue-preproduction.php UUID_FACTURA',
            $json['usage']
        );
    }

    public function testVerifierIsReadOnlyAndChecksUc001EvidenceChain(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/verify-invoice-issue-preproduction.php'
        );
        if ($source === false) {
            Assert::fail('Could not read UC-001 preproduction verifier');
        }

        foreach ([
            'uc-001-invoice-issue-preproduction-verification',
            'preflight-invoice-issue.php',
            'invoice_present',
            'single_alta_record_present',
            'single_fiscal_queue_item_present',
            'single_alta_control_present',
            'issue_audit_present',
            'operational_event_present',
            'fiscal_year_matches_issue_date',
            'visible_number_matches_series_and_year',
            'central_fiscal_snapshot_present',
            'native_aeat_record_present',
            'caller_native_aeat_fields_absent',
            'fiscal_snapshot_hash_valid',
            'internal_fiscal_hash_valid',
            'queue_payload_matches_immutable_record',
            'PayloadIdempotencyValidator',
            'HashCalculator',
            'production_authorized',
        ] as $expected) {
            Assert::stringContainsString($expected, $source);
        }

        foreach ([
            'issueInvoice(',
            'registerPayment(',
            'INSERT INTO',
            'UPDATE factura',
            'UPDATE fiscal_',
            'DELETE FROM',
        ] as $mutation) {
            if (str_contains($source, $mutation)) {
                Assert::fail('UC-001 verifier must remain read-only: ' . $mutation);
            }
        }
    }

    public function testVerifierSanitizesPersonalAndSensitiveEvidence(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/verify-invoice-issue-preproduction.php'
        );
        if ($source === false) {
            Assert::fail('Could not read UC-001 preproduction verifier');
        }

        foreach ([
            "str_contains($normalized, 'secret')",
            "str_contains($normalized, 'password')",
            "str_contains($normalized, 'signature')",
            "str_contains($normalized, 'raw_payload')",
            "str_contains($normalized, 'billing')",
            "str_contains($normalized, 'nif')",
            "str_contains($normalized, 'email')",
        ] as $guard) {
            Assert::stringContainsString($guard, $source);
        }
    }
}
