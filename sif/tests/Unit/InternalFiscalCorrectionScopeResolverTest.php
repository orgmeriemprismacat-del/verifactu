<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InternalFiscalCorrectionScopeResolver;
use Prisma\Sif\Tests\Support\Assert;

final class InternalFiscalCorrectionScopeResolverTest
{
    public function testResolvesAuthorizedFiscalCorrectionRole(): void
    {
        $resolved = (new InternalFiscalCorrectionScopeResolver([
            'RESPONSABLE_FISCAL',
            'FACTURACIO',
        ]))->resolve([
            'actor_id' => 'fiscal-user',
            'roles' => ['consulta', 'facturacio'],
            'request_id' => 'scope-test',
            'source_channel' => 'INTERNAL_API',
        ]);

        Assert::same('fiscal-user', $resolved['actor_id']);
        Assert::same('FACTURACIO', $resolved['fiscal_correction_role']);
        Assert::same(true, $resolved['fiscal_correction_scope']['approve_rectification']);
        Assert::same('INTERNAL_ROLE', $resolved['fiscal_correction_scope_source']);
    }

    public function testConfigurationMustContainAtLeastOneWriteRole(): void
    {
        Assert::throws(
            \RuntimeException::class,
            static fn () => new InternalFiscalCorrectionScopeResolver([]),
            0
        );
    }

    public function testRejectsConfiguredRoleBeyondAuditStorageLimit(): void
    {
        Assert::throws(
            \RuntimeException::class,
            static fn () => new InternalFiscalCorrectionScopeResolver([
                str_repeat('R', 81),
            ]),
            0
        );
    }

    public function testRejectsActorWithoutAuthorizedFiscalRole(): void
    {
        Assert::throws(
            SifException::class,
            static fn () => (new InternalFiscalCorrectionScopeResolver([
                'RESPONSABLE_FISCAL',
            ]))->resolve([
                'actor_id' => 'operator',
                'roles' => ['FACTURACIO'],
            ]),
            403
        );
    }
}
