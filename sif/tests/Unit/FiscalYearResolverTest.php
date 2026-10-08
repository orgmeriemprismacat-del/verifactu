<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalYearResolver;
use Prisma\Sif\Tests\Support\Assert;

final class FiscalYearResolverTest
{
    public function testUsesEuropeMadridIssueYear(): void
    {
        $resolver = new FiscalYearResolver(
            new \DateTimeImmutable('2026-12-31T23:30:00+00:00')
        );

        Assert::same(2027, $resolver->currentIssueYear());
        Assert::same(2027, $resolver->resolveNewInvoiceYear());
        Assert::same(2027, $resolver->resolveNewInvoiceYear('2027'));
    }

    public function testRejectsAcademicOrCallerYearDifferentFromIssueYear(): void
    {
        $resolver = new FiscalYearResolver(
            new \DateTimeImmutable('2027-01-02T12:00:00+01:00')
        );

        Assert::throws(
            SifException::class,
            fn () => $resolver->resolveNewInvoiceYear(2026),
            422
        );
    }
}
