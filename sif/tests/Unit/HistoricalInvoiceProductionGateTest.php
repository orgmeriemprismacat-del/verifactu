<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\HistoricalInvoiceProductionGate;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoiceProductionGateTest
{
    public function testGateAllowsOnlyApprovedExactBatchPayloadIssuerAndRole(): void
    {
        $path = sys_get_temp_dir() . '/uc011-gate-' . bin2hex(random_bytes(6)) . '.json';
        $payloadHash = str_repeat('a', 64);
        $evidenceHash = str_repeat('d', 64);
        $document = [
            'schema' => 'sif-historical-invoice-production-release/v1',
            'approved' => true,
            'environment' => 'production',
            'release_id' => 'uc011-release-20261008',
            'batch_id' => 'uc011-batch-20261008',
            'issuer_nif' => 'G12345678',
            'payload_hashes' => [$payloadHash],
            'preflight_evidence_hash' => $evidenceHash,
            'authorized_roles' => ['MIGRATION_OPERATOR'],
            'approved_by' => 'responsable-fiscal',
            'approved_at' => (new \DateTimeImmutable('-5 minutes'))->format(DATE_ATOM),
            'expires_at' => (new \DateTimeImmutable('+1 hour'))->format(DATE_ATOM),
        ];

        file_put_contents($path, json_encode($document, JSON_THROW_ON_ERROR));
        @chmod($path, 0600);

        try {
            $gate = new HistoricalInvoiceProductionGate(
                'production',
                true,
                'uc011-release-20261008',
                $path
            );

            $checks = $gate->checks(
                'uc011-batch-20261008',
                $payloadHash,
                $evidenceHash,
                'G12345678',
                'MIGRATION_OPERATOR'
            );
            Assert::same(false, in_array(false, $checks, true));

            $gate->assertProductionAllowed(
                'uc011-batch-20261008',
                $payloadHash,
                $evidenceHash,
                'G12345678',
                'MIGRATION_OPERATOR'
            );

            Assert::throws(
                \RuntimeException::class,
                fn () => $gate->assertProductionAllowed(
                    'uc011-batch-20261008',
                    str_repeat('b', 64),
                    $evidenceHash,
                    'G12345678',
                    'MIGRATION_OPERATOR'
                )
            );
        } finally {
            @unlink($path);
        }
    }

    public function testGateRejectsValuesThatExceedPersistenceBounds(): void
    {
        $path = sys_get_temp_dir() . '/uc011-gate-' . bin2hex(random_bytes(6)) . '.json';
        $payloadHash = str_repeat('f', 64);
        $evidenceHash = str_repeat('1', 64);
        $longRole = str_repeat('R', 81);
        $document = [
            'schema' => 'sif-historical-invoice-production-release/v1',
            'approved' => true,
            'environment' => 'production',
            'release_id' => 'uc011-release-bounds',
            'batch_id' => 'uc011-batch-bounds',
            'issuer_nif' => str_repeat('N', 21),
            'payload_hashes' => [$payloadHash],
            'preflight_evidence_hash' => $evidenceHash,
            'authorized_roles' => [$longRole],
            'approved_by' => 'responsable-fiscal',
            'approved_at' => (new \DateTimeImmutable('-5 minutes'))->format(DATE_ATOM),
            'expires_at' => (new \DateTimeImmutable('+1 hour'))->format(DATE_ATOM),
        ];

        file_put_contents($path, json_encode($document, JSON_THROW_ON_ERROR));
        @chmod($path, 0600);

        try {
            $gate = new HistoricalInvoiceProductionGate(
                'production',
                true,
                'uc011-release-bounds',
                $path
            );

            $checks = $gate->checks(
                'uc011-batch-bounds',
                $payloadHash,
                $evidenceHash,
                str_repeat('N', 21),
                $longRole
            );

            Assert::same(false, $checks['issuer_nif_length_valid']);
            Assert::same(false, $checks['actor_role_length_valid']);

            Assert::throws(
                \RuntimeException::class,
                fn () => $gate->assertProductionAllowed(
                    'uc011-batch-bounds',
                    $payloadHash,
                    $evidenceHash,
                    str_repeat('N', 21),
                    $longRole
                )
            );
        } finally {
            @unlink($path);
        }
    }

    public function testGateFailsClosedWhenProductionDisabledOrGateExpired(): void
    {
        $path = sys_get_temp_dir() . '/uc011-gate-' . bin2hex(random_bytes(6)) . '.json';
        $payloadHash = str_repeat('c', 64);
        $evidenceHash = str_repeat('e', 64);
        $document = [
            'schema' => 'sif-historical-invoice-production-release/v1',
            'approved' => true,
            'environment' => 'production',
            'release_id' => 'uc011-release-disabled',
            'batch_id' => 'uc011-batch-disabled',
            'issuer_nif' => 'G12345678',
            'payload_hashes' => [$payloadHash],
            'preflight_evidence_hash' => $evidenceHash,
            'authorized_roles' => ['MIGRATION_OPERATOR'],
            'approved_by' => 'responsable-fiscal',
            'approved_at' => (new \DateTimeImmutable('-2 hours'))->format(DATE_ATOM),
            'expires_at' => (new \DateTimeImmutable('-1 hour'))->format(DATE_ATOM),
        ];

        file_put_contents($path, json_encode($document, JSON_THROW_ON_ERROR));
        @chmod($path, 0600);

        try {
            $gate = new HistoricalInvoiceProductionGate(
                'production',
                false,
                'uc011-release-disabled',
                $path
            );

            Assert::throws(
                \RuntimeException::class,
                fn () => $gate->assertProductionAllowed(
                    'uc011-batch-disabled',
                    $payloadHash,
                    $evidenceHash,
                    'G12345678',
                    'MIGRATION_OPERATOR'
                )
            );
        } finally {
            @unlink($path);
        }
    }
}
