<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceReconciliationEvidenceVerifier;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoiceReconciliationEvidenceVerifierTest
{
    public function testAcceptsEvidenceOnlyWhenBoundToExactMaterialEvidence(): void
    {
        [$report, $material, $materialHash] = $this->files();

        try {
            $result = (new HistoricalInvoiceReconciliationEvidenceVerifier())
                ->verify($report, $material, 'preproduction');

            Assert::same(true, $result['ok']);
            Assert::same('preproduction', $result['environment']);
            Assert::same(1, $result['item_count']);
            Assert::same($materialHash, $result['material_evidence_hash']);
            Assert::same($materialHash, $result['verified_material_evidence_hash']);
            Assert::same(true, $result['checks']['fully_reconciled']);
            Assert::same(true, $result['checks']['material_evidence_file_hash_match']);
            Assert::same(true, $result['checks']['items_bound_to_material_evidence']);
        } finally {
            @unlink($report);
            @unlink($material);
        }
    }

    public function testRejectsFinalReportThatDoesNotCoverExactMaterialItemSet(): void
    {
        [$report, $material] = $this->files([], [
            'items' => [
                [
                    'legacy_id' => 9123,
                    'num_visible' => 'A2024/000123',
                    'uuid_factura' => '00000000-0000-4000-8000-000000000001',
                    'source_document_hash' => str_repeat('a', 64),
                    'legacy_material_hash' => str_repeat('b', 64),
                    'sif_material_hash' => str_repeat('c', 64),
                    'fiscal_review' => 'MATCH',
                    'source_material_review' => 'MATCH',
                    'review_reference' => 'revision-fiscal-uc011-9123',
                ],
                [
                    'legacy_id' => 9124,
                    'num_visible' => 'A2024/000124',
                    'uuid_factura' => '00000000-0000-4000-8000-000000000002',
                    'source_document_hash' => str_repeat('d', 64),
                    'legacy_material_hash' => str_repeat('e', 64),
                    'sif_material_hash' => str_repeat('f', 64),
                    'fiscal_review' => 'MATCH',
                    'source_material_review' => 'MATCH',
                    'review_reference' => 'revision-fiscal-uc011-9124',
                ],
            ],
        ]);

        try {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoiceReconciliationEvidenceVerifier())
                    ->verify($report, $material, 'preproduction'),
                409
            );
        } finally {
            @unlink($report);
            @unlink($material);
        }
    }

    public function testRejectsCrossEnvironmentIncompleteOrDifferentMaterialEvidence(): void
    {
        [$report, $material] = $this->files();

        try {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoiceReconciliationEvidenceVerifier())
                    ->verify($report, $material, 'production'),
                409
            );
        } finally {
            @unlink($report);
            @unlink($material);
        }

        [$incomplete, $incompleteMaterial] = $this->files([
            'fully_reconciled' => false,
            'materially_reconciled' => false,
        ]);

        try {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoiceReconciliationEvidenceVerifier())
                    ->verify($incomplete, $incompleteMaterial, 'preproduction'),
                409
            );
        } finally {
            @unlink($incomplete);
            @unlink($incompleteMaterial);
        }

        [$mismatched, $originalMaterial] = $this->files();
        [, $differentMaterial] = $this->files([], [
            'items' => [[
                'legacy_id' => 9123,
                'num_visible' => 'A2024/000123',
                'uuid_factura' => '00000000-0000-4000-8000-000000000001',
                'source_document_hash' => str_repeat('f', 64),
                'legacy_material_hash' => str_repeat('b', 64),
                'sif_material_hash' => str_repeat('c', 64),
                'fiscal_review' => 'MATCH',
                'source_material_review' => 'MATCH',
                'review_reference' => 'revision-fiscal-different',
            ]],
        ]);

        try {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoiceReconciliationEvidenceVerifier())
                    ->verify($mismatched, $differentMaterial, 'preproduction'),
                409
            );
        } finally {
            @unlink($mismatched);
            @unlink($originalMaterial);
            @unlink($differentMaterial);
        }
    }

    private function files(
        array $reportOverrides = [],
        array $materialOverrides = []
    ): array {
        $materialPath = sys_get_temp_dir()
            . '/uc011-material-for-final-'
            . bin2hex(random_bytes(6))
            . '.json';

        $materialDocument = array_replace_recursive([
            'schema' => 'sif-historical-invoice-material-evidence/v1',
            'approved' => true,
            'environment' => 'preproduction',
            'approved_by' => 'responsable-fiscal',
            'approved_at' => (new \DateTimeImmutable('-2 minutes'))->format(DATE_ATOM),
            'items' => [[
                'legacy_id' => 9123,
                'num_visible' => 'A2024/000123',
                'uuid_factura' => '00000000-0000-4000-8000-000000000001',
                'source_document_hash' => str_repeat('a', 64),
                'legacy_material_hash' => str_repeat('b', 64),
                'sif_material_hash' => str_repeat('c', 64),
                'fiscal_review' => 'MATCH',
                'source_material_review' => 'MATCH',
                'review_reference' => 'revision-fiscal-uc011-9123',
            ]],
        ], $materialOverrides);

        $materialRaw = json_encode(
            $materialDocument,
            JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
        );
        file_put_contents($materialPath, $materialRaw);
        @chmod($materialPath, 0600);
        $materialHash = hash('sha256', $materialRaw);

        $reportPath = sys_get_temp_dir()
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

        $reportDocument = array_replace_recursive([
            'schema' => 'sif-historical-invoice-reconciliation-evidence/v1',
            'ok' => true,
            'read_only' => true,
            'production_authorized' => false,
            'scope' => 'historical_invoice_inventory',
            'environment' => 'preproduction',
            'checked_at' => (new \DateTimeImmutable('-1 minute'))->format(DATE_ATOM),
            'material_evidence_enabled' => true,
            'material_evidence_hash' => $materialHash,
            'operationally_reconciled' => true,
            'materially_reconciled' => true,
            'fully_reconciled' => true,
            'summary' => [
                'total' => 1,
                'imported_match' => 1,
                'blocking' => 0,
                'not_imported' => 0,
                'mismatch' => 0,
                'ambiguous' => 0,
                'invalid_legacy' => 0,
                'documents_unverified' => 0,
                'document_evidence_missing' => 0,
            ],
            'items' => [[
                'legacy_id' => 9123,
                'num_visible' => 'A2024/000123',
                'uuid_factura' => '00000000-0000-4000-8000-000000000001',
                'legacy_material_hash' => str_repeat('b', 64),
                'sif_material_hash' => str_repeat('c', 64),
                'status' => 'IMPORTED_MATCH',
                'materially_reconciled' => true,
                'material_evidence' => [
                    'evidence_hash' => $materialHash,
                    'source_document_hash' => str_repeat('a', 64),
                    'legacy_material_hash' => str_repeat('b', 64),
                    'matches_current_sif' => true,
                    'source_document_verified' => true,
                ],
                'reconciliation' => $reconciliation,
            ]],
        ], $reportOverrides);

        file_put_contents(
            $reportPath,
            json_encode(
                $reportDocument,
                JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
            )
        );
        @chmod($reportPath, 0600);

        return [$reportPath, $materialPath, $materialHash];
    }
}
