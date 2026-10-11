<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\{AeatReleaseGate, SerialWorker, SoapTransport};
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Contract\AeatTransport;

/**
 * Pure PHP checks of SOAP destination vs submission ledger identity.
 * The PDO stub never opens a connection; no SOAP, DB or filesystem I/O.
 */
final class AeatSubmissionLedgerContextTest
{
    public function testTestTransportIsOnlyCompatibleWithPreproductionLedger(): void
    {
        $transport = self::fakeSoapTransport('test', null);
        Assert::same(
            ['environment' => 'preproduction', 'release_id' => null],
            $transport->submissionLedgerContext()
        );

        $db = self::inertPdo();
        Assert::same(
            true,
            new SerialWorker($db, $transport) instanceof SerialWorker
        );
        Assert::throws(
            \InvalidArgumentException::class,
            static fn () => new SerialWorker($db, $transport, 3, 60, 3600, 'production', 'REL-20261009-UNIT')
        );
        Assert::throws(
            \InvalidArgumentException::class,
            static fn () => new SerialWorker($db, $transport, 3, 60, 3600, 'preproduction', 'REL-20261009-UNIT')
        );
    }

    public function testProductionSoapRejectsMissingOrDifferentLedgerRelease(): void
    {
        $releaseId = 'REL-20261009-UNIT';
        $transport = self::fakeSoapTransport('production', $releaseId);
        Assert::same(
            ['environment' => 'production', 'release_id' => $releaseId],
            $transport->submissionLedgerContext()
        );

        $db = self::inertPdo();
        foreach ([
            ['preproduction', null],
            ['production', null],
            ['production', 'REL-20261009-WRONG'],
        ] as [$environment, $release]) {
            Assert::throws(
                \InvalidArgumentException::class,
                static fn () => new SerialWorker($db, $transport, 3, 60, 3600, $environment, $release)
            );
        }

        Assert::same(
            true,
            new SerialWorker($db, $transport, 3, 60, 3600, 'production', $releaseId) instanceof SerialWorker
        );
    }

    public function testInjectedTransportsMustAlsoHaveValidLedgerContext(): void
    {
        $transport = new class implements AeatTransport {
            public function send(array $payload): array
            {
                throw new \LogicException('No transport send is allowed in this unit test.');
            }
        };
        $db = self::inertPdo();

        Assert::same(true, new SerialWorker($db, $transport) instanceof SerialWorker);
        foreach ([
            ['development', null],
            ['production', null],
            ['preproduction', 'REL-20261009-NOT-ALLOWED'],
        ] as [$environment, $release]) {
            Assert::throws(
                \InvalidArgumentException::class,
                static fn () => new SerialWorker($db, $transport, 3, 60, 3600, $environment, $release)
            );
        }
    }

    private static function inertPdo(): \PDO
    {
        return new class extends \PDO {
            public function __construct() {}
        };
    }

    private static function fakeSoapTransport(string $mode, ?string $releaseId): SoapTransport
    {
        // Reflection bypasses only the constructor's certificate/release-file
        // dependencies: it never exercises the production authorization gate.
        // Actual gate and send() coverage belong to AeatSecurityTest.
        $reflection = new \ReflectionClass(SoapTransport::class);
        $transport = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('targetEnvironment')->setValue($transport, $mode);
        $gate = $releaseId === null
            ? null
            : new AeatReleaseGate('production', true, $releaseId, '/unused-test-gate-file');
        $reflection->getProperty('releaseGate')->setValue($transport, $gate);
        return $transport;
    }
}
