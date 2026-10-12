<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackMultiRecipientFiscalPlan;
use Prisma\Sif\Tests\Support\Assert;

final class PackMultiRecipientFiscalPlanTest
{
    private function items(): array
    {
        return [
            ['inscription' => [
                'ID' => 703, 'IDPAG' => 940, 'NOM' => 'Persona', 'COGNOMS' => 'B',
                'DNI' => '23456789D', 'ADRECA' => 'Carrer 3', 'Codi_Postal' => '17001',
                'Poblacio' => 'Girona', 'CORREU' => 'b@example.org', 'TOTAL' => '0.30',
                'PAGAMENT' => '0.00',
            ]],
            ['inscription' => [
                'ID' => 701, 'IDPAG' => 940, 'NOM' => 'Persona', 'COGNOMS' => 'A',
                'DNI' => '12345678Z', 'ADRECA' => 'Carrer 1', 'Codi_Postal' => '17002',
                'Poblacio' => 'Girona', 'CORREU' => 'a@example.org', 'TOTAL' => '0.10',
                'PAGAMENT' => '0.00',
            ]],
            ['inscription' => [
                'ID' => 702, 'IDPAG' => 940, 'NOM' => 'Persona', 'COGNOMS' => 'A',
                'DNI' => '12345678Z', 'ADRECA' => 'Carrer 1', 'Codi_Postal' => '17002',
                'Poblacio' => 'Girona', 'CORREU' => 'a@example.org', 'TOTAL' => '0.20',
                'PAGAMENT' => '0.00',
            ]],
        ];
    }

    public function testPartitionsByRealRecipientInEnrollmentOrderWithExactCents(): void
    {
        $result = PackMultiRecipientFiscalPlan::build($this->items(), 940, '0.60');
        Assert::same(2, $result['recipient_count']);
        Assert::same('0.60', $result['full_amount']);
        Assert::same([701, 702], $result['recipients'][0]['inscription_ids']);
        Assert::same('0.30', $result['recipients'][0]['full_amount']);
        Assert::same([703], $result['recipients'][1]['inscription_ids']);
        Assert::same([701, 702, 703], array_column($result['allocation_order'], 'id_insc'));
    }

    public function testRejectsPartialPaidPriorInvoiceAndForeignEnrollment(): void
    {
        $cases = [];
        $partial = $this->items();
        $partial[0]['inscription']['PAGAMENT'] = '0.01';
        $cases[] = $partial;
        $invoiced = $this->items();
        $invoiced[0]['inscription']['FACTURA_RELACIONADA'] = '123';
        $cases[] = $invoiced;
        $duplicate = $this->items();
        $duplicate[0]['inscription']['ID'] = 701;
        $cases[] = $duplicate;
        $foreign = $this->items();
        $foreign[1]['inscription']['IDPAG'] = 941;
        $cases[] = $foreign;
        foreach ($cases as $case) {
            Assert::throws(SifException::class, fn() =>
                PackMultiRecipientFiscalPlan::build($case, 940, '0.60'), 409);
        }
    }

    public function testRejectsAmountDriftAndExtraDecimalPrecision(): void
    {
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientFiscalPlan::build($this->items(), 940, '0.61'), 409);
        $items = $this->items();
        $items[1]['inscription']['TOTAL'] = '0.109';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientFiscalPlan::build($items, 940, '0.60'), 422);
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientFiscalPlan::build($this->items(), 940, '6e-1'), 422);
    }

    public function testDiscountAndEnrollmentTotalMustReconcileExactly(): void
    {
        $case = $this->items();
        $case[0]['inscription']['IMPORT_BASE'] = '0.35';
        $case[0]['inscription']['DESC_IMPORT'] = '0.05';
        $case[0]['inscription']['A_PAGAR'] = '0.30';
        Assert::same('0.60', PackMultiRecipientFiscalPlan::build($case, 940, '0.60')['full_amount']);
        $case[0]['inscription']['DESC_IMPORT'] = '0.04';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientFiscalPlan::build($case, 940, '0.60'), 409);
        $case[0]['inscription']['DESC_IMPORT'] = '0.05';
        $case[0]['inscription']['A_PAGAR'] = '0.29';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientFiscalPlan::build($case, 940, '0.60'), 409);
    }

    public function testConflictingSameFiscalDocumentFailsRatherThanIssuingTwice(): void
    {
        $items = $this->items();
        $items[2]['inscription']['ADRECA'] = 'Carrer diferent 10';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientFiscalPlan::build($items, 940, '0.60'), 409);
    }

    public function testRejectsIncompleteFiscalRecipient(): void
    {
        $items = $this->items();
        $items[0]['inscription']['DNI'] = '';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientFiscalPlan::build($items, 940, '0.60'), 422);
    }
}
