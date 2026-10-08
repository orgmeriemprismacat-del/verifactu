<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoicePreflightEvidenceVerifier;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoicePreflightEvidenceVerifierTest
{
    public function testAcceptsPrivatePreproductionEvidenceForExactPayload(): void
    {
        $payloadHash = str_repeat('a', 64);
        $path = $this->writeEvidence($payloadHash, true, 'preproduction');

        try {
            $result = (new HistoricalInvoicePreflightEvidenceVerifier())
                ->verify($path, $payloadHash);

            Assert::same(true, $result['ok']);
            Assert::same($payloadHash, $result['payload_hash']);
            Assert::same('preproduction', $result['environment']);
            Assert::same(
                hash('sha256', (string) file_get_contents($path)),
                $result['evidence_hash']
            );
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsEvidenceThatDoesNotCoverExactPayload(): void
    {
        $path = $this->writeEvidence(str_repeat('a', 64), true, 'preproduction');

        try {
            $error = Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoicePreflightEvidenceVerifier())
                    ->verify($path, str_repeat('b', 64)),
                409
            );
            Assert::stringContainsString('not covered', $error->getMessage());
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsEvidenceOutsidePreproductionOrNotReady(): void
    {
        $payloadHash = str_repeat('c', 64);
        $wrongEnvironment = $this->writeEvidence($payloadHash, true, 'test');
        $notReady = $this->writeEvidence($payloadHash, false, 'preproduction');

        try {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoicePreflightEvidenceVerifier())
                    ->verify($wrongEnvironment, $payloadHash),
                409
            );
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoicePreflightEvidenceVerifier())
                    ->verify($notReady, $payloadHash),
                409
            );
        } finally {
            @unlink($wrongEnvironment);
            @unlink($notReady);
        }
    }

    private function writeEvidence(
        string $payloadHash,
        bool $ready,
        string $environment
    ): string {
        $path = sys_get_temp_dir()
            . '/uc011-preflight-evidence-'
            . bin2hex(random_bytes(6))
            . '.json';

        $document = [
            'ok' => true,
            'read_only' => true,
            'production_authorized' => false,
            'scope' => 'historical_invoice_preflight',
            'environment' => $environment,
            'ready_for_controlled_migration' => $ready,
            'checks' => [
                'source_rows_valid' => true,
                'existing_imports_unambiguous' => true,
                'existing_imports_consistent' => true,
                'candidate_payloads_complete' => true,
                'candidate_payloads_scope_exact' => true,
                'candidate_payloads_valid' => true,
                'single_issuer_mode' => true,
                'single_issuer_configured' => true,
                'document_storage_configured' => true,
                'legacy_mutation_guard_enabled' => true,
                'uc007_query_enabled' => true,
            ],
            'candidates' => [
                'results' => [[
                    'ok' => true,
                    'read_only' => true,
                    'legacy_id' => 9123,
                    'num_visible' => 'A2024/000123',
                    'payload_hash' => $payloadHash,
                ]],
            ],
        ];

        file_put_contents(
            $path,
            json_encode(
                $document,
                JSON_PRETTY_PRINT
                | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
            )
        );
        @chmod($path, 0600);

        return $path;
    }
}
