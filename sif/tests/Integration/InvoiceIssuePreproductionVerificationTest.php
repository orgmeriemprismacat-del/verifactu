<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\ScriptRunner;
use Prisma\Sif\Tests\Support\TestDatabase;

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
            'previous_fiscal_hash_link_valid',
            'previous_fiscal_record_control_link_valid',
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

    public function testVerifierDetectsTamperedVisibleNumberAndBrokenFiscalChain(): void
    {
        $db = TestDatabase::fresh();
        $service = IssueInvoiceTest::serviceFor($db);
        $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC001|PREFLIGHT|FIRST',
            'source_channel' => 'INTRANET',
        ]));
        $second = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC001|PREFLIGHT|SECOND',
            'source_channel' => 'INTRANET',
            'lines' => [['source_id' => 11]],
            'relations' => [[
                'source_id' => 11,
                'idpag' => 124,
                'ds_order' => '999998',
                'factura_relacionada' => 501,
            ]],
        ]));
        $uuid = $second['uuid_factura'];
        $normal = $this->verifyInvoice($uuid);
        Assert::same(true, $normal['checks']['visible_number_matches_series_and_year']);
        Assert::same(true, $normal['checks']['previous_fiscal_hash_link_valid']);
        Assert::same(true, $normal['checks']['previous_fiscal_record_control_link_valid']);
        Assert::same(false, array_key_exists('errors', $normal['preflight']));

        // The old prefix-only check would have incorrectly accepted this.
        $db->prepare('UPDATE factura SET NUM_VISIBLE = ? WHERE UUID_FACTURA = ?')
            ->execute(['A2026/999999', $uuid]);
        $tamperedNumber = $this->verifyInvoice($uuid);
        Assert::same(false, $tamperedNumber['checks']['visible_number_matches_series_and_year']);
        $db->prepare('UPDATE factura SET NUM_VISIBLE = ? WHERE UUID_FACTURA = ?')
            ->execute([$second['num_visible'], $uuid]);

        // Recompute the *current* record hash to prove that a locally valid
        // hash is insufficient if HASH_FACT_ANT differs from the predecessor.
        $stmt = $db->prepare('SELECT PAYLOAD_JSON FROM factura_registres WHERE UUID_FACTURA = ?');
        $stmt->execute([$uuid]);
        $payload = json_decode((string) $stmt->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        $tamperedPreviousHash = str_repeat('a', 64);
        $tamperedCurrentHash = (new HashCalculator())->calculate($payload, $tamperedPreviousHash);
        $db->prepare('UPDATE factura_registres SET HASH_FACT_ANT = ?, HASH_FACT = ? WHERE UUID_FACTURA = ?')
            ->execute([$tamperedPreviousHash, $tamperedCurrentHash, $uuid]);
        $brokenChain = $this->verifyInvoice($uuid);
        Assert::same(true, $brokenChain['checks']['internal_fiscal_hash_valid']);
        Assert::same(false, $brokenChain['checks']['previous_fiscal_hash_link_valid']);

        // Independently reject a missing PREVIOUS_REGISTRE_ID even if the
        // record's own hash can still be recalculated.
        $db->prepare(
            'UPDATE factura_registre_control SET PREVIOUS_REGISTRE_ID = NULL
             WHERE FACTURA_REGISTRE_ID = (
                 SELECT ID FROM factura_registres WHERE UUID_FACTURA = ?
             )'
        )->execute([$uuid]);
        $brokenControlLink = $this->verifyInvoice($uuid);
        Assert::same(false, $brokenControlLink['checks']['previous_fiscal_record_control_link_valid']);
    }

    private function verifyInvoice(string $uuid): array
    {
        $result = ScriptRunner::run(
            'scripts/verify-invoice-issue-preproduction.php',
            ['SIF_ENV' => 'test'],
            [$uuid]
        );
        Assert::same('', $result['stderr']);

        return json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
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
            "str_contains(\$normalized, 'secret')",
            "str_contains(\$normalized, 'password')",
            "str_contains(\$normalized, 'signature')",
            "str_contains(\$normalized, 'raw_payload')",
            "str_contains(\$normalized, 'billing')",
            "str_contains(\$normalized, 'nif')",
            "str_contains(\$normalized, 'email')",
        ] as $guard) {
            Assert::stringContainsString($guard, $source);
        }
    }
}
