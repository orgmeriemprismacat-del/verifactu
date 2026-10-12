<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedManualPaymentAttributionGuard;
use Prisma\Sif\Tests\Support\Assert;

final class SharedManualPaymentAttributionGuardTest
{
    public function testRejectsExistingPackOrGroupInvoiceOnGenericManualPath(): void
    {
        $guard = new SharedManualPaymentAttributionGuard();
        foreach (['PACK', 'GRUP'] as $source) {
            Assert::throws(SifException::class, static fn () =>
                $guard->assertGenericRouteAllowed(
                    new SharedManualGuardFakePdo(1, $source),
                    '11111111-1111-4111-8111-111111111111'
                ), 409);
        }
    }

    public function testPermitsNonSharedInvoice(): void
    {
        (new SharedManualPaymentAttributionGuard())->assertGenericRouteAllowed(
            new SharedManualGuardFakePdo(0, 'INSCRIPCIO'),
            '11111111-1111-4111-8111-111111111111'
        );
    }

    public function testRejectsMissingInvoiceUuid(): void
    {
        Assert::throws(SifException::class, static fn () =>
            (new SharedManualPaymentAttributionGuard())->assertGenericRouteAllowed(
                new SharedManualGuardFakePdo(0, ''), ''
            ), 422);
    }
}

final class SharedManualGuardFakePdo extends PDO
{
    public function __construct(private int $count, private string $source)
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, "UPPER(SOURCE_TYPE) IN ('PACK', 'GRUP')")) {
            throw new \RuntimeException('Generic shared guard must check PACK/GRUP fiscal relations');
        }
        return new SharedManualGuardFakeStatement($this->count);
    }
}

final class SharedManualGuardFakeStatement extends PDOStatement
{
    public function __construct(private int $count)
    {
    }

    public function execute(?array $params = null): bool
    {
        if (!isset($params[0]) || trim((string) $params[0]) === '') {
            throw new \RuntimeException('Missing invoice identity in shared guard');
        }
        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->count;
    }
}
