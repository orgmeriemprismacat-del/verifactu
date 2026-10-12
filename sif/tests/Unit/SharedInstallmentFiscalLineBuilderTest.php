<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedInstallmentFiscalLineBuilder;
use Prisma\Sif\Tests\Support\Assert;

final class SharedInstallmentFiscalLineBuilderTest
{
    private const A = '11111111-1111-4111-8111-111111111111';
    private const B = '22222222-2222-4222-8222-222222222222';

    private function lines(): array
    {
        return [
            [
                'uuid_line' => self::A, 'ordinal' => 1, 'id_insc' => 751,
                'recipient_key' => 'NIF:44444444G', 'description' => 'Curs A',
                'gross_amount' => '120.00', 'discount_amount' => '0.00',
                'net_amount' => '120.00', 'discount_materialized_before' => '0.00', 'tax_regime' => 'EXEMPT',
                'exemption_reason' => 'E1',
            ],
            [
                'uuid_line' => self::B, 'ordinal' => 2, 'id_insc' => 752,
                'recipient_key' => 'NIF:44444444G', 'description' => 'Curs B',
                'gross_amount' => '100.00', 'discount_amount' => '20.00',
                'net_amount' => '80.00', 'discount_materialized_before' => '0.00', 'tax_regime' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'discount_origin' => 'CARNET_JOVE', 'discount_text' => 'Descompte carnet jove',
            ],
        ];
    }

    private function service(): SharedInstallmentFiscalLineBuilder
    {
        return new SharedInstallmentFiscalLineBuilder();
    }

    public function testLockedCoverageBuildsExactSharesAndLinks(): void
    {
        $lines = $this->lines();
        $lines[0]['covered_before'] = '0.00';
        $lines[1]['covered_before'] = '0.00';
        $result = $this->service()->buildFromLockedCoverage(
            $lines, '80.00', 'NIF:44444444G'
        );
        Assert::same('80.00', $result['totals']['total']);
        Assert::same('88.00', $result['totals']['import_base']);
        Assert::same('8.00', $result['totals']['discount']);
        Assert::same('48.00', $result['net_line_links'][0]['net_amount']);
        Assert::same('32.00', $result['net_line_links'][1]['net_amount']);
        Assert::same($result['net_line_links'], $result['shared_net_line_links']);
    }

    public function testLockedCoverageCannotInvoicePastPreviousMaterialization(): void
    {
        $lines = $this->lines();
        $lines[0]['covered_before'] = '120.00';
        $lines[1]['covered_before'] = '79.99';
        $lines[1]['discount_materialized_before'] = '19.99';
        Assert::throws(SifException::class, fn () => $this->service()->buildFromLockedCoverage(
            $lines, '0.02', 'NIF:44444444G'
        ), 409);
    }

    public function testFirstEightyEurosPreservesGrossAndNegativeDiscount(): void
    {
        $p = $this->service()->build(
            $this->lines(),
            [self::A => '0.00', self::B => '0.00'],
            [self::A => '48.00', self::B => '32.00'],
            '80.00', 'NIF:44444444G'
        );
        Assert::same('88.00', $p['totals']['import_base']);
        Assert::same('8.00', $p['totals']['discount']);
        Assert::same('80.00', $p['totals']['total']);
        Assert::same(3, count($p['lines']));
        Assert::same('48.00', $p['lines'][0]['total']);
        Assert::same('40.00', $p['lines'][1]['total']);
        Assert::same('-8.00', $p['lines'][2]['total']);
        Assert::same(2, count($p['net_line_links']));
        Assert::same('32.00', $p['net_line_links'][1]['net_amount']);
        Assert::same(1, $p['net_line_links'][1]['fiscal_line_index']);
    }

    public function testSecondHundredTwentyClosesOriginalDiscountExactly(): void
    {
        $items = $this->lines();
        $items[1]['discount_materialized_before'] = '8.00';
        $p = $this->service()->build(
            $items,
            [self::A => '48.00', self::B => '32.00'],
            [self::A => '72.00', self::B => '48.00'],
            '120.00', 'NIF:44444444G'
        );
        Assert::same('132.00', $p['totals']['import_base']);
        Assert::same('12.00', $p['totals']['discount']);
        Assert::same('120.00', $p['totals']['total']);
    }

    public function testOneCentDiscountGoesExactlyOnceToLastFraction(): void
    {
        $line = $this->lines()[1];
        $line['ordinal'] = 1;
        $line['gross_amount'] = '0.03';
        $line['discount_amount'] = '0.01';
        $line['net_amount'] = '0.02';
        $before = [self::B => '0.00'];
        $first = $this->service()->build([$line], $before, [self::B => '0.01'], '0.01', 'NIF:44444444G');
        Assert::same('0.00', $first['totals']['discount']);
        Assert::same(1, count($first['lines']));
        $last = $this->service()->build([$line], [self::B => '0.01'], [self::B => '0.01'], '0.01', 'NIF:44444444G');
        Assert::same('0.01', $last['totals']['discount']);
        Assert::same('0.02', $last['totals']['import_base']);
        Assert::same('-0.01', $last['lines'][1]['total']);
    }

    public function testHistoricDiscountWithoutMatchingFiscalEvidenceFailsClosed(): void
    {
        // Prior net invoice: 32 EUR of an 80 EUR participant with 20 EUR discount
        // must have 8 EUR explicit discount in its original fiscal rows.
        Assert::throws(SifException::class, fn () => $this->service()->build(
            $this->lines(),
            [self::A => '48.00', self::B => '32.00'],
            [self::A => '72.00', self::B => '48.00'],
            '120.00', 'NIF:44444444G'
        ), 409);
    }

    public function testCannotAllocateMoreThanRemainingCommercialNet(): void
    {
        Assert::throws(SifException::class, fn () => $this->service()->build(
            $this->lines(),
            [self::A => '110.00', self::B => '0.00'],
            [self::A => '11.00'], '11.00', 'NIF:44444444G'
        ), 409);
    }

    public function testCannotDuplicateACommercialLine(): void
    {
        $items = $this->lines();
        $items[1]['uuid_line'] = self::A;
        Assert::throws(SifException::class, fn () => $this->service()->build(
            $items, [self::A => '0.00'], [self::A => '10.00'],
            '10.00', 'NIF:44444444G'
        ), 409);
    }

    public function testDifferentRecipientFailsClosed(): void
    {
        $items = $this->lines();
        $items[1]['recipient_key'] = 'NIF:OTHER';
        Assert::throws(SifException::class, fn () => $this->service()->build(
            $items, [self::A => '0.00', self::B => '0.00'],
            [self::A => '10.00'], '10.00', 'NIF:44444444G'
        ), 409);
    }

    public function testDiscountWithoutFrozenOriginIsNotInvented(): void
    {
        $items = $this->lines();
        unset($items[1]['discount_origin']);
        Assert::throws(SifException::class, fn () => $this->service()->build(
            $items, [self::A => '0.00', self::B => '0.00'],
            [self::B => '32.00'], '32.00', 'NIF:44444444G'
        ), 409);
    }

    public function testUnrelatedOrUnbalancedShareIsRejected(): void
    {
        Assert::throws(SifException::class, fn () => $this->service()->build(
            $this->lines(),
            [self::A => '0.00', self::B => '0.00'],
            [self::A => '10.00', self::B => '10.00'], '21.00', 'NIF:44444444G'
        ), 409);
        Assert::throws(SifException::class, fn () => $this->service()->build(
            $this->lines(),
            [self::A => '0.00', self::B => '0.00'],
            [self::A => '10.00', self::B => '10.00', self::A . 'x' => '1.00'],
            '20.00', 'NIF:44444444G'
        ), 409);
    }
}
