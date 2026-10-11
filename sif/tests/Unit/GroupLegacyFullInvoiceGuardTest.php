<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupLegacyFullInvoiceGuard;
use Prisma\Sif\Tests\Support\Assert;

final class GroupLegacyFullInvoiceGuardTest
{
    public function testFirstFullGroupReceiptCanUseOldFullInvoicePath(): void
    {
        (new GroupLegacyFullInvoiceGuard())->assertNewInvoiceWouldBeFullCoverage('100.00', '100.00');
        (new GroupLegacyFullInvoiceGuard())->assertNewInvoiceWouldBeFullCoverage('0.01', '0.01');
        Assert::same(true, true);
    }

    public function testPartialFirstGroupReceiptCannotIssueWholeGroupInvoice(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new GroupLegacyFullInvoiceGuard())->assertNewInvoiceWouldBeFullCoverage(
                '100.00', '10.00'
            ), 409);
    }

    public function testOneCentUncoveredIsNotRoundedIntoFullInvoice(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new GroupLegacyFullInvoiceGuard())->assertNewInvoiceWouldBeFullCoverage(
                '100.00', '99.99'
            ), 409);
    }

    public function testAmountGreaterThanContractIsRejected(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new GroupLegacyFullInvoiceGuard())->assertNewInvoiceWouldBeFullCoverage(
                '100.00', '101.00'
            ), 409);
    }

    public function testInvalidDecimalValuesCannotBeRoundedOrCoerced(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new GroupLegacyFullInvoiceGuard())->assertNewInvoiceWouldBeFullCoverage(
                '100.00', '99.999'
            ), 422);
    }

    public function testFullCoverageDatabaseProofRequiresSameTransaction(): void
    {
        $db = new class extends \PDO {
            public function __construct() {}
            public function inTransaction(): bool { return false; }
        };
        Assert::throws(\RuntimeException::class, fn () =>
            (new GroupLegacyFullInvoiceGuard())->assertExistingInvoiceHasFullCoverage(
                $db,
                '11111111-1111-4111-8111-111111111111',
                '22222222-2222-4222-8222-222222222222',
                '100.00'
            ));
    }
}
