<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceReconciliationEvidenceVerifier;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoiceReconciliationEvidenceVerifierTest
{
    public function testAcceptsPrivateFullyReconciledEvidenceForExpectedEnvironment(): void
    {
        $path = $this->writeEvidence();

        try {
            $result = (new HistoricalInvoiceReconciliationEvidenceVerifier())
                ->verify($path, 'preproduction');

            Assert::same(true, $result['ok']);
            Assert::same('preproduction', $result['environment']);
            Assert::same(1, $result['item_count']);
            Assert::same(str_repeat('a', 64), $result['material_evidence_hash']);
            Assert::same(true, $result['checks']['fully_reconciled']);
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsCrossEnvironmentOrIncompleteReconciliation(): void
    {
        $path = $this->writeEvidence();

        try {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoiceReconciliationEvidenceVerifier())
                    ->verify($path, 'production'),
                409
            );
        } finally {
            @unlink($path);
        }

        $incomplete = $this->writeEvidence([
            'fully_reconciled' => false,
            'materially_reconciled' => false,
        ]);

        try {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoiceReconciliationEvidenceVerifier())
                    ->verify($incomplete, 'preproduction'),
                409
            );
        } finally {
            @unlink($incomplete);
        }
    }

    private function writeEvidence(array $overrides = []): string
    {
        $path = sys_get_temp_dir()
            . '/uc011-final-reconciliation-'
            . bin2hex(random_bytes(6))
            . '.json';

        $reconciliation = [];
        foreach ([
            'identity',
            'recipient',
            'economic',
            'relations',
            'governance',
            'documents',
            'fiscal',
            'source_material',
        ] as $dimension) {
            $reconciliation[$dimension] = ['status' => 'MATCH'];
        }

        $document = array_replace_recursive([
            'schema' => 'sif-historical-invoice-reconciliation-evidence/v1',
            'ok' => true,
            'read_only' => true,
            'production_authorized' => false,
            'scope' => 'historical_invoice_inventory',
            'environment' => 'preproduction',
            'checked_at' => (new \DateTimeImmutable('-1 minute'))->format(DATE_ATOM),
            'material_evidence_enabled' => true,
            'material_evidence_hash' => str_repeat('a', 64),
            'operationally_reconciled' => true,
            'materially_reconciled' => true,
            'fully_reconciled' => true,
            'summary' => [
                'blocking' => 0,
                'not_imported' => 0,
                'mismatch' => 0,
                'ambiguous' => 0,
                'invalid_legacy' => 0,
                'documents_unverified' => 0,
            ],
            'items' => [[
                'status' => 'IMPORTED_MATCH',
                'materially_reconciled' => true,
                'reconciliation' => $reconciliation,
            ]],
        ], $overrides);

        file_put_contents(
            $path,
            json_encode($document, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
        );
        @chmod($path, 0600);

        return $path;
    }
}
