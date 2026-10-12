<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedInvoiceNetCoverageProjector;
use Prisma\Sif\Tests\Support\Assert;

final class SharedInvoiceNetCoverageProjectorTest
{
    private const INVOICE = '22222222-2222-4222-8222-222222222222';

    public function testDiscountRowsReconcileToNetEnrollmentCoverage(): void
    {
        $rows = (new SharedInvoiceNetCoverageProjector())->project(
            self::INVOICE, '85.00', '15.00',
            [['id' => 10, 'id_insc' => 101, 'total' => '50.00'],
             ['id' => 11, 'id_insc' => 102, 'total' => '50.00']],
            [['id' => 12, 'total' => '-10.00'],
             ['id' => 13, 'total' => '-5.00']],
            [10 => '10.00', 11 => '5.00'],
            [10 => '10.00', 11 => '5.00']
        );
        Assert::same(['40.00', '45.00'], array_column($rows, 'total'));
        Assert::same(['10.00', '5.00'], array_column($rows, 'paid_before'));
        Assert::same([10, 11], array_column($rows, 'invoice_line_id'));
    }

    public function testDiscountsCannotBeAttributedTwiceOrLost(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new SharedInvoiceNetCoverageProjector())->project(
                self::INVOICE, '40.00', '0.00',
                [['id' => 10, 'id_insc' => 101, 'total' => '50.00']],
                [['id' => 11, 'total' => '-10.00']],
                [10 => '9.99'],
                [10 => '0.00']
            ), 409);
    }

    public function testPaymentsMustBeReconciledAgainstInvoiceAllocations(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new SharedInvoiceNetCoverageProjector())->project(
                self::INVOICE, '40.00', '20.00',
                [['id' => 10, 'id_insc' => 101, 'total' => '40.00']],
                [],
                [],
                [10 => '19.99']
            ), 409);
    }

    public function testCannotAllocateCashToOrphanDiscountLine(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new SharedInvoiceNetCoverageProjector())->project(
                self::INVOICE, '40.00', '0.00',
                [['id' => 10, 'id_insc' => 101, 'total' => '50.00']],
                [['id' => 11, 'total' => '-10.00']],
                [11 => '10.00'],
                [10 => '0.00']
            ), 409);
    }
}
