<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceMaterialEvidenceVerifier;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoiceMaterialEvidenceVerifierTest
{
    public function testLoadsApprovedPrivateMaterialEvidenceWithoutExposingReviewer(): void
    {
        $path = $this->writeEvidence();
        try {
            $result = (new HistoricalInvoiceMaterialEvidenceVerifier())->load($path);

            Assert::same(true, $result['ok']);
            Assert::same('preproduction', $result['environment']);
            Assert::same(
                hash('sha256', (string) file_get_contents($path)),
                $result['evidence_hash']
            );
            Assert::same(9123, $result['items'][9123]['legacy_id']);
            Assert::same('MATCH', $result['items'][9123]['fiscal_review']);
            Assert::same('MATCH', $result['items'][9123]['source_material_review']);
            Assert::same(str_repeat('c', 64), $result['items'][9123]['legacy_material_hash']);
            Assert::same(
                hash('sha256', 'revision-fiscal-uc011-9123'),
                $result['items'][9123]['review_reference_hash']
            );

            $encoded = json_encode($result, JSON_UNESCAPED_SLASHES);
            Assert::same(false, str_contains((string) $encoded, 'responsable-fiscal@example.test'));
            Assert::same(false, str_contains((string) $encoded, 'revision-fiscal-uc011-9123'));
        } finally {
            @unlink($path);
        }
    }

    public function testMaterialEvidenceMustMatchRequestedRuntimeEnvironment(): void
    {
        $production = $this->writeEvidence([
            'environment' => 'production',
        ]);

        try {
            $result = (new HistoricalInvoiceMaterialEvidenceVerifier())
                ->load($production, 'production');
            Assert::same(true, $result['ok']);
            Assert::same('production', $result['environment']);

            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoiceMaterialEvidenceVerifier())
                    ->load($production, 'preproduction'),
                409
            );
        } finally {
            @unlink($production);
        }
    }

    public function testRejectsUnapprovedOrFutureDatedEvidence(): void
    {
        $unapproved = $this->writeEvidence(['approved' => false]);
        $future = $this->writeEvidence([
            'approved_at' => (new \DateTimeImmutable('+1 hour'))->format(DATE_ATOM),
        ]);

        try {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoiceMaterialEvidenceVerifier())->load($unapproved),
                409
            );
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoiceMaterialEvidenceVerifier())->load($future),
                409
            );
        } finally {
            @unlink($unapproved);
            @unlink($future);
        }
    }

    public function testRejectsIncompleteMaterialItem(): void
    {
        $path = $this->writeEvidence([
            'items' => [[
                'legacy_id' => 9123,
                'num_visible' => 'A2024/000123',
                'uuid_factura' => '00000000-0000-4000-8000-000000000001',
                'source_document_hash' => str_repeat('a', 64),
                'legacy_material_hash' => str_repeat('c', 64),
                'sif_material_hash' => str_repeat('b', 64),
                'fiscal_review' => 'PENDING',
                'source_material_review' => 'MATCH',
                'review_reference' => 'revision-fiscal-uc011-9123',
            ]],
        ]);

        try {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoiceMaterialEvidenceVerifier())->load($path),
                422
            );
        } finally {
            @unlink($path);
        }
    }

    private function writeEvidence(array $overrides = []): string
    {
        $path = sys_get_temp_dir()
            . '/uc011-material-evidence-'
            . bin2hex(random_bytes(6))
            . '.json';

        $document = array_replace_recursive([
            'schema' => 'sif-historical-invoice-material-evidence/v1',
            'approved' => true,
            'environment' => 'preproduction',
            'approved_by' => 'responsable-fiscal@example.test',
            'approved_at' => (new \DateTimeImmutable('-5 minutes'))->format(DATE_ATOM),
            'items' => [[
                'legacy_id' => 9123,
                'num_visible' => 'A2024/000123',
                'uuid_factura' => '00000000-0000-4000-8000-000000000001',
                'source_document_hash' => str_repeat('a', 64),
                'legacy_material_hash' => str_repeat('c', 64),
                'sif_material_hash' => str_repeat('b', 64),
                'fiscal_review' => 'MATCH',
                'source_material_review' => 'MATCH',
                'review_reference' => 'revision-fiscal-uc011-9123',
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
