<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\HistoricalInvoiceCustodyProductionGate;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoiceCustodyProductionGateTest
{
    public function testGateBindsExactInvoiceDocumentIssuerAndRole(): void
    {
        $path = sys_get_temp_dir() . '/uc011-custody-gate-' . bin2hex(random_bytes(6)) . '.json';
        $uuid = '00000000-0000-4000-8000-000000000123';
        $hash = str_repeat('a', 64);
        $document = [
            'schema' => 'sif-historical-invoice-custody-release/v1',
            'approved' => true,
            'environment' => 'production',
            'release_id' => 'uc011-release-custody',
            'batch_id' => 'uc011-batch-custody',
            'issuer_nif' => 'G12345678',
            'uuid_factura' => $uuid,
            'document_type' => 'PDF',
            'document_hash' => $hash,
            'authorized_roles' => ['MIGRATION_OPERATOR'],
            'approved_by' => 'responsable-fiscal',
            'approved_at' => (new \DateTimeImmutable('-5 minutes'))->format(DATE_ATOM),
            'expires_at' => (new \DateTimeImmutable('+1 hour'))->format(DATE_ATOM),
        ];

        file_put_contents($path, json_encode($document, JSON_THROW_ON_ERROR));
        @chmod($path, 0600);

        try {
            $gate = new HistoricalInvoiceCustodyProductionGate(
                'production',
                true,
                'uc011-release-custody',
                $path
            );

            $checks = $gate->checks(
                'uc011-batch-custody',
                $uuid,
                'PDF',
                $hash,
                'G12345678',
                'MIGRATION_OPERATOR'
            );
            Assert::same(false, in_array(false, $checks, true));

            $gate->assertProductionAllowed(
                'uc011-batch-custody',
                $uuid,
                'PDF',
                $hash,
                'G12345678',
                'MIGRATION_OPERATOR'
            );

            Assert::throws(
                \RuntimeException::class,
                fn () => $gate->assertProductionAllowed(
                    'uc011-batch-custody',
                    $uuid,
                    'PDF',
                    str_repeat('b', 64),
                    'G12345678',
                    'MIGRATION_OPERATOR'
                )
            );
        } finally {
            @unlink($path);
        }
    }

    public function testGateFailsClosedForWrongEnvironmentOrExpiredApproval(): void
    {
        $path = sys_get_temp_dir() . '/uc011-custody-gate-' . bin2hex(random_bytes(6)) . '.json';
        $uuid = '00000000-0000-4000-8000-000000000124';
        $hash = str_repeat('c', 64);
        $document = [
            'schema' => 'sif-historical-invoice-custody-release/v1',
            'approved' => true,
            'environment' => 'production',
            'release_id' => 'uc011-release-custody-expired',
            'batch_id' => 'uc011-batch-custody-expired',
            'issuer_nif' => 'G12345678',
            'uuid_factura' => $uuid,
            'document_type' => 'PDF',
            'document_hash' => $hash,
            'authorized_roles' => ['MIGRATION_OPERATOR'],
            'approved_by' => 'responsable-fiscal',
            'approved_at' => (new \DateTimeImmutable('-2 hours'))->format(DATE_ATOM),
            'expires_at' => (new \DateTimeImmutable('-1 hour'))->format(DATE_ATOM),
        ];

        file_put_contents($path, json_encode($document, JSON_THROW_ON_ERROR));
        @chmod($path, 0600);

        try {
            $gate = new HistoricalInvoiceCustodyProductionGate(
                'test',
                true,
                'uc011-release-custody-expired',
                $path
            );

            Assert::throws(
                \RuntimeException::class,
                fn () => $gate->assertProductionAllowed(
                    'uc011-batch-custody-expired',
                    $uuid,
                    'PDF',
                    $hash,
                    'G12345678',
                    'MIGRATION_OPERATOR'
                )
            );
        } finally {
            @unlink($path);
        }
    }
}
