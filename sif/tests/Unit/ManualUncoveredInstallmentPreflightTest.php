<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualUncoveredInstallmentPreflight;
use Prisma\Sif\Tests\Support\Assert;

final class ManualUncoveredInstallmentPreflightTest
{
    public function testFirstConfirmedFractionRequiresOnlyItsUncoveredInvoice(): void
    {
        [$source, $receipt, $coverage, $draft] = self::fixture();
        $result = (new ManualUncoveredInstallmentPreflight())->inspect($source, $receipt, $coverage, $draft);
        Assert::same('PREPARED_AWAITING_VERIFIED_MANUAL_FISCAL_ISSUER', $result['status']);
        Assert::same(true, $result['requires_atomic_issuer']);
        Assert::same('40.00', $result['new_invoice_amount']);
        Assert::same([], $result['invoice_allocations']);
        Assert::same($draft['idempotency_key'], $result['invoice_idempotency_key']);
        Assert::same(hash('sha256', $receipt['reference']), $result['receipt_reference_hash']);
    }

    public function testMixedReceiptUsesOldFiscalCapacityAndOnlyInvoicesRemainder(): void
    {
        [$source, $receipt, $coverage, $draft] = self::fixture();
        $uuid = '22222222-2222-4222-8222-222222222222';
        $source['paid_before'] = '20.00';
        $receipt['amount'] = '50.00';
        $coverage = [[
            'uuid_factura' => $uuid, 'issue_order' => 1,
            'covered_amount' => '30.00', 'allocated_before' => '20.00',
        ]];
        $draft['course_receipt_existing_allocations'] = [['uuid_factura' => $uuid, 'amount' => '10.00']];
        $draft['payment']['amount'] = '50.00';
        $result = (new ManualUncoveredInstallmentPreflight())->inspect($source, $receipt, $coverage, $draft);
        Assert::same('40.00', $result['new_invoice_amount']);
        Assert::same($draft['course_receipt_existing_allocations'], $result['invoice_allocations']);
    }

    public function testRejectsAmbiguousReceiptOrForeignFiscalDraft(): void
    {
        $cases = [
            static function (array &$s, array &$r, array &$c, array &$i): void { $r['status'] = 'PENDING'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $r['method'] = 'REDSYS'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $r['reference'] = ''; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $r['movement_date'] = '2026-02-31'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $i['payment']['bank'] = 'OTHER'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $r['amount'] = 40.0; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $s['fiscal_classification'] = ''; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $s['fiscal_timing'] = 'PREINVOICE_REQUIRED'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $i['totals']['total'] = '90.00'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $i['relations'][0]['source_id'] = 11; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $i['billing']['nif'] = 'WRONG'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $i['idempotency_key'] = 'OTHER'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $i['payment']['amount'] = '40.01'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $i['payment']['allocation_type'] = 'INVOICE_PAYMENT'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $i['lines'][1]['discount_amount'] = '4.00'; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $i['lines'][1]['source_type'] = 'INSCRIPCIO'; $i['lines'][1]['source_id'] = 11; },
            static function (array &$s, array &$r, array &$c, array &$i): void { $i['lines'][] = ['source_type'=>'INSCRIPCIO','source_id'=>10,'total'=>'1.00']; },
        ];
        foreach ($cases as $case) {
            [$source, $receipt, $coverage, $invoice] = self::fixture();
            $case($source, $receipt, $coverage, $invoice);
            Assert::throws(SifException::class, static fn () =>
                (new ManualUncoveredInstallmentPreflight())->inspect($source, $receipt, $coverage, $invoice)
            );
        }
    }

    public function testExistingFullFiscalCoverageCannotIssueAnotherInvoice(): void
    {
        [$source, $receipt, $coverage, $invoice] = self::fixture();
        $coverage = [[
            'uuid_factura' => '22222222-2222-4222-8222-222222222222',
            'issue_order' => 1, 'covered_amount' => '90.00',
            'allocated_before' => '0.00',
        ]];
        Assert::throws(SifException::class, static fn () =>
            (new ManualUncoveredInstallmentPreflight())->inspect($source, $receipt, $coverage, $invoice), 409
        );
    }

    private static function fixture(): array
    {
        $uuid = '11111111-1111-4111-8111-111111111111';
        $reference = 'BANK-RECEIPT-0001';
        $key = 'SIF|ISSUE|IDPAG:15|RECEIPT:' . hash('sha256', $reference);
        $scope = [
            'inscription_id'=>10,'idpag'=>15,'uuid_operation'=>$uuid,
            'billing_nif'=>'B12345678','fiscal_classification'=>'ADVANCE',
            'fiscal_timing'=>'ON_RECEIPT','contract_total'=>'90.00','paid_before'=>'0.00',
        ];
        $receipt = [
            'status'=>'CONFIRMED','method'=>'TRANSFERENCIA','source_channel'=>'INTRANET',
            'reference'=>$reference,'movement_date'=>'2026-10-17','amount'=>'40.00','bank'=>'BANC',
        ];
        $draft = [
            'type'=>'F1','source_channel'=>'INTRANET','uuid_operation'=>$uuid,
            'idempotency_key'=>$key,'billing'=>['nif'=>'B12345678'],
            'totals'=>['total'=>'40.00'],
            'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>10,'idpag'=>15]],
            'course_receipt_existing_allocations'=>[],
            'payment'=>[
                'movement_type'=>'CHARGE','method'=>'TRANSFERENCIA','source_channel'=>'INTRANET',
                'reference'=>$reference,'bank'=>'BANC','movement_date'=>'2026-10-17','idpag'=>15,
                'allocation_type'=>'INSTALLMENT_PAYMENT','idempotency_key'=>'PAYMENT|'.$key,
                'amount'=>'40.00',
            ],
            'lines'=>[
                ['source_type'=>'INSCRIPCIO','source_id'=>10,'total'=>'45.00'],
                ['source_type'=>null,'source_id'=>null,'total'=>'-5.00','discount_amount'=>'5.00'],
            ],
        ];
        return [$scope, $receipt, [], $draft];
    }
}
