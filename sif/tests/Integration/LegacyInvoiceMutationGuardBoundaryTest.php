<?php

namespace Prisma\Sif\Tests\Integration;

require_once dirname(__DIR__, 3) . '/codi-drive/intranet-actual/SifInternalApiClient.php';
require_once dirname(__DIR__, 3) . '/codi-drive/intranet-actual/SifLegacyInvoiceMutationGuard.php';

use Prisma\Sif\Tests\Support\Assert;

final class LegacyInvoiceMutationGuardBoundaryTest
{
    public function testBlocksLegacyMutationWhenRelationIsCoveredBySif(): void
    {
        $previousGuard = getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
        $previousQuery = getenv('SIF_UC007_QUERY_ENABLED');

        try {
            putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1');
            putenv('SIF_UC007_QUERY_ENABLED=1');

            $guard = new \SifLegacyInvoiceMutationGuard(
                new LegacyInvoiceMutationGuardFakeClient([
                    '_http_status' => 200,
                    'results' => [[
                        'uuid_factura' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    ]],
                ])
            );

            Assert::throws(
                \RuntimeException::class,
                fn () => $guard->assertLegacyRelationAllowed($this->user(), 700),
                409
            );
        } finally {
            $this->restoreEnv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS', $previousGuard);
            $this->restoreEnv('SIF_UC007_QUERY_ENABLED', $previousQuery);
        }
    }

    public function testFailsClosedWhenMutationGuardIsEnabledButQueryProtectionIsDisabled(): void
    {
        $previousGuard = getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
        $previousQuery = getenv('SIF_UC007_QUERY_ENABLED');

        try {
            putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1');
            putenv('SIF_UC007_QUERY_ENABLED=0');

            $guard = new \SifLegacyInvoiceMutationGuard(
                new LegacyInvoiceMutationGuardFakeClient([
                    '_http_status' => 200,
                    'results' => [],
                ])
            );

            Assert::throws(
                \RuntimeException::class,
                fn () => $guard->assertLegacyRelationAllowed($this->user(), 700),
                503
            );
        } finally {
            $this->restoreEnv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS', $previousGuard);
            $this->restoreEnv('SIF_UC007_QUERY_ENABLED', $previousQuery);
        }
    }

    public function testFailsClosedWhenSifCoverageQueryIsUnavailable(): void
    {
        $previousGuard = getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
        $previousQuery = getenv('SIF_UC007_QUERY_ENABLED');

        try {
            putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1');
            putenv('SIF_UC007_QUERY_ENABLED=1');

            $guard = new \SifLegacyInvoiceMutationGuard(
                new LegacyInvoiceMutationGuardFakeClient([
                    '_http_status' => 503,
                    'results' => [],
                ])
            );

            Assert::throws(
                \RuntimeException::class,
                fn () => $guard->assertLegacyRelationAllowed($this->user(), 700),
                503
            );
        } finally {
            $this->restoreEnv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS', $previousGuard);
            $this->restoreEnv('SIF_UC007_QUERY_ENABLED', $previousQuery);
        }
    }

    public function testRejectsMalformedSuccessResponseInsteadOfAllowingLegacyMutation(): void
    {
        $previousGuard = getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
        $previousQuery = getenv('SIF_UC007_QUERY_ENABLED');

        try {
            putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1');
            putenv('SIF_UC007_QUERY_ENABLED=1');

            foreach ([
                ['_http_status' => 200],
                ['_http_status' => 200, 'results' => 'invalid'],
                ['_http_status' => 200, 'results' => ['invoice' => []]],
            ] as $malformed) {
                $guard = new \SifLegacyInvoiceMutationGuard(
                    new LegacyInvoiceMutationGuardFakeClient($malformed)
                );

                Assert::throws(
                    \RuntimeException::class,
                    fn () => $guard->assertLegacyRelationAllowed($this->user(), 700),
                    503
                );
            }
        } finally {
            $this->restoreEnv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS', $previousGuard);
            $this->restoreEnv('SIF_UC007_QUERY_ENABLED', $previousQuery);
        }
    }

    public function testPreproductionSampleDoesNotEnableLegacyCutoverPrematurely(): void
    {
        $sample = file_get_contents(
            dirname(__DIR__, 2) . '/config/environments/preproduction.runtime-secrets.example.ini'
        );
        if (!is_string($sample)) {
            Assert::fail('Missing preproduction runtime sample');
        }

        Assert::stringContainsString('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS="0"', $sample);
        Assert::stringContainsString('SIF_UC007_QUERY_ENABLED="0"', $sample);
    }

    public function testDisabledGuardLeavesLegacyPathUnchanged(): void
    {
        $previousGuard = getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
        $previousQuery = getenv('SIF_UC007_QUERY_ENABLED');

        try {
            putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=0');
            putenv('SIF_UC007_QUERY_ENABLED=0');

            $guard = new \SifLegacyInvoiceMutationGuard(
                new LegacyInvoiceMutationGuardFakeClient([
                    '_http_status' => 503,
                    'results' => [],
                ])
            );

            $guard->assertLegacyRelationAllowed(null, 700);
            Assert::same(true, true);
        } finally {
            $this->restoreEnv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS', $previousGuard);
            $this->restoreEnv('SIF_UC007_QUERY_ENABLED', $previousQuery);
        }
    }

    private function user(): object
    {
        return new class {
            public function getUsuari(): string
            {
                return 'admin-test';
            }

            public function getRols(): array
            {
                return ['ADMIN'];
            }
        };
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

final class LegacyInvoiceMutationGuardFakeClient extends \SifInternalApiClient
{
    public function __construct(private array $response)
    {
    }

    public function searchInvoices(
        string $actorId,
        array $roles,
        array $criteria,
        int $limit = 50
    ): array {
        return $this->response;
    }
}
