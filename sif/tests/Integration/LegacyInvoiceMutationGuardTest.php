<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class LegacyInvoiceMutationGuardTest
{
    public function testUc007QueryFlagActivatesLegacyMutationGuard(): void
    {
        $this->withFlags('1', '0', function (): void {
            $guard = $this->guard();

            try {
                $guard->assertLegacyMutationAllowed(null, 'invalid');
                Assert::fail('UC-007 query flag must activate the legacy mutation guard.');
            } catch (\InvalidArgumentException $exception) {
                Assert::same(422, $exception->getCode());
            }
        });
    }

    public function testExplicitBlockFailsClosedWhenUc007QueryIsDisabled(): void
    {
        $this->withFlags('0', '1', function (): void {
            $guard = $this->guard();

            try {
                $guard->assertLegacyMutationAllowed(null, 'invalid');
                Assert::fail('Explicit legacy mutation block must not bypass UC-007 query readiness.');
            } catch (\RuntimeException $exception) {
                Assert::same(503, $exception->getCode());
                Assert::stringContainsString(
                    'consulta UC-007 està desactivada',
                    $exception->getMessage()
                );
            }
        });
    }

    public function testMalformedSuccessfulSifResponseFailsClosed(): void
    {
        require_once dirname(__DIR__, 3)
            . '/codi-drive/intranet-actual/SifInternalApiClient.php';
        require_once dirname(__DIR__, 3)
            . '/codi-drive/intranet-actual/SifLegacyInvoiceMutationGuard.php';

        $client = new class extends \SifInternalApiClient {
            public function __construct()
            {
            }

            public function searchInvoices(string $actorId, array $roles, array $criteria, int $limit = 50): array
            {
                return [
                    '_http_status' => 200,
                    'ok' => false,
                    'error' => 'synthetic malformed success',
                ];
            }
        };
        $user = new class {
            public function getUsuari(): object
            {
                return new class {
                    public function get(): string
                    {
                        return 'operator-test';
                    }
                };
            }

            public function getRols(): array
            {
                return ['FACTURACIO'];
            }
        };

        $this->withFlags('1', '0', function () use ($client, $user): void {
            $guard = new \SifLegacyInvoiceMutationGuard($client);

            try {
                $guard->assertLegacyRelationAllowed($user, 123);
                Assert::fail('Malformed 2xx SIF response must fail closed.');
            } catch (\RuntimeException $exception) {
                Assert::same(503, $exception->getCode());
            }
        });
    }

    public function testGuardRemainsDisabledWhenBothFlagsAreOff(): void
    {
        $this->withFlags('0', '0', function (): void {
            $guard = $this->guard();
            $guard->assertLegacyMutationAllowed(null, 'invalid');
            Assert::same(true, true);
        });
    }

    private function guard(): \SifLegacyInvoiceMutationGuard
    {
        require_once dirname(__DIR__, 3)
            . '/codi-drive/intranet-actual/SifLegacyInvoiceMutationGuard.php';

        return new \SifLegacyInvoiceMutationGuard();
    }

    private function withFlags(string $queryEnabled, string $explicitBlock, callable $callback): void
    {
        $previousQuery = getenv('SIF_UC007_QUERY_ENABLED');
        $previousBlock = getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');

        putenv('SIF_UC007_QUERY_ENABLED=' . $queryEnabled);
        putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=' . $explicitBlock);

        try {
            $callback();
        } finally {
            $this->restoreEnv('SIF_UC007_QUERY_ENABLED', $previousQuery);
            $this->restoreEnv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS', $previousBlock);
        }
    }

    private function restoreEnv(string $name, string|false $value): void
    {
        if ($value === false) {
            putenv($name);
            return;
        }

        putenv($name . '=' . $value);
    }
}
