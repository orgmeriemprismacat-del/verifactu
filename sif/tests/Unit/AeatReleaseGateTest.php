<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\{AeatReleaseGate, ClientCertificate, EvidenceStore, SoapTransport};
use Prisma\Sif\Tests\Support\Assert;

final class AeatReleaseGateTest
{
    public function testProductionGateFailsClosedUntilAllReleaseConditionsMatch(): void
    {
        $dir = sys_get_temp_dir() . '/aeat-release-gate-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        $gateFile = $dir . '/release.json';
        $releaseId = 'REL-20261004-abcdef12';

        try {
            file_put_contents($gateFile, json_encode([
                'schema' => 'sif-aeat-production-release/v1',
                'approved' => true,
                'environment' => 'production',
                'endpoint' => SoapTransport::PRODUCTION_ENDPOINT,
                'release_id' => $releaseId,
            ], JSON_THROW_ON_ERROR));
            if (PHP_OS_FAMILY !== 'Windows') {
                chmod($gateFile, 0600);
            }

            Assert::throws(
                \RuntimeException::class,
                fn () => (new AeatReleaseGate('preproduction', true, $releaseId, $gateFile))
                    ->assertProductionAllowed(SoapTransport::PRODUCTION_ENDPOINT)
            );
            Assert::throws(
                \RuntimeException::class,
                fn () => (new AeatReleaseGate('production', false, $releaseId, $gateFile))
                    ->assertProductionAllowed(SoapTransport::PRODUCTION_ENDPOINT)
            );
            Assert::throws(
                \RuntimeException::class,
                fn () => (new AeatReleaseGate('production', true, 'REL-OTHER-0001', $gateFile))
                    ->assertProductionAllowed(SoapTransport::PRODUCTION_ENDPOINT)
            );

            $gate = new AeatReleaseGate('production', true, $releaseId, $gateFile);
            $gate->assertProductionAllowed(SoapTransport::PRODUCTION_ENDPOINT);
            Assert::same($releaseId, $gate->releaseId());

            $evidenceDir = sys_get_temp_dir() . '/aeat-release-evidence-' . bin2hex(random_bytes(8));
            mkdir($evidenceDir, 0700);
            try {
                $transport = new SoapTransport(
                    new ClientCertificate('/nonexistent', ''),
                    new EvidenceStore($evidenceDir),
                    SoapTransport::PRODUCTION_ENDPOINT,
                    null,
                    $gate
                );
                Assert::same(true, $transport instanceof SoapTransport);
            } finally {
                rmdir($evidenceDir);
            }
        } finally {
            if (is_file($gateFile)) {
                unlink($gateFile);
            }
            if (is_dir($dir)) {
                rmdir($dir);
            }
        }
    }

    public function testProductionTransportCannotBeConstructedWithoutReleaseGate(): void
    {
        $dir = sys_get_temp_dir() . '/aeat-prod-transport-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        try {
            Assert::throws(
                \InvalidArgumentException::class,
                fn () => new SoapTransport(
                    new ClientCertificate('/nonexistent', ''),
                    new EvidenceStore($dir),
                    SoapTransport::PRODUCTION_ENDPOINT
                )
            );
        } finally {
            rmdir($dir);
        }
    }

    public function testProductionGateRevocationStopsAlreadyConstructedTransport(): void
    {
        $gateDir = sys_get_temp_dir() . '/aeat-release-revoke-' . bin2hex(random_bytes(8));
        $evidenceDir = sys_get_temp_dir() . '/aeat-release-revoke-evidence-' . bin2hex(random_bytes(8));
        mkdir($gateDir, 0700);
        mkdir($evidenceDir, 0700);
        $gateFile = $gateDir . '/release.json';
        $releaseId = 'REL-20261004-revoke01';

        try {
            $approved = [
                'schema' => 'sif-aeat-production-release/v1',
                'approved' => true,
                'environment' => 'production',
                'endpoint' => SoapTransport::PRODUCTION_ENDPOINT,
                'release_id' => $releaseId,
            ];
            file_put_contents($gateFile, json_encode($approved, JSON_THROW_ON_ERROR));
            if (PHP_OS_FAMILY !== 'Windows') {
                chmod($gateFile, 0600);
            }

            $gate = new AeatReleaseGate('production', true, $releaseId, $gateFile);
            $transport = new SoapTransport(
                new ClientCertificate('/nonexistent', ''),
                new EvidenceStore($evidenceDir),
                SoapTransport::PRODUCTION_ENDPOINT,
                null,
                $gate
            );

            $approved['approved'] = false;
            file_put_contents($gateFile, json_encode($approved, JSON_THROW_ON_ERROR));
            if (PHP_OS_FAMILY !== 'Windows') {
                chmod($gateFile, 0600);
            }

            $exception = Assert::throws(\RuntimeException::class, fn () => $transport->send([]));
            Assert::same('AEAT production release gate is closed.', $exception->getMessage());
        } finally {
            if (is_file($gateFile)) {
                unlink($gateFile);
            }
            if (is_dir($gateDir)) {
                rmdir($gateDir);
            }
            if (is_dir($evidenceDir)) {
                rmdir($evidenceDir);
            }
        }
    }

    public function testPermissionRevocationStopsAlreadyConstructedTransport(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return; // POSIX permissions are not the Windows release policy.
        }

        $dir = sys_get_temp_dir() . '/aeat-release-permissions-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        $gateFile = $dir . '/release.json';
        $releaseId = 'REL-20261016-permissions';

        try {
            file_put_contents($gateFile, json_encode([
                'schema' => 'sif-aeat-production-release/v1',
                'approved' => true,
                'environment' => 'production',
                'endpoint' => SoapTransport::PRODUCTION_ENDPOINT,
                'release_id' => $releaseId,
            ], JSON_THROW_ON_ERROR));
            Assert::same(true, chmod($gateFile, 0600));
            $gate = new AeatReleaseGate('production', true, $releaseId, $gateFile);
            $transport = new SoapTransport(
                new ClientCertificate('/nonexistent', ''),
                new EvidenceStore($dir),
                SoapTransport::PRODUCTION_ENDPOINT,
                null,
                $gate
            );

            foreach ([0640, 0644] as $permissions) {
                // Do not clear PHP's caches here: the authorization boundary
                // must refresh metadata itself on an already used instance.
                Assert::same(true, chmod($gateFile, $permissions));
                Assert::same(false, $gate->checks(SoapTransport::PRODUCTION_ENDPOINT)['release_gate_file_private']);
                $error = Assert::throws(\RuntimeException::class, fn () => $transport->send([]));
                Assert::same('AEAT production release gate is closed.', $error->getMessage());

                Assert::same(true, chmod($gateFile, 0600));
                $gate->assertProductionAllowed(SoapTransport::PRODUCTION_ENDPOINT);
            }
            Assert::same(['release.json'], array_values(array_diff(scandir($dir), ['.', '..'])));
        } finally {
            if (is_file($gateFile)) {
                unlink($gateFile);
            }
            rmdir($dir);
        }
    }
}
