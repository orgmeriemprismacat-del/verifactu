<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;

final class ManualRefundPayloadBuilderTest
{
    public function testBuildsRefundPayloadForExistingInvoice(): void
    {
        $payload = (new ManualRefundPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '40.00',
                'movement_date' => '2026-06-12 12:00:00',
                'reference' => 'RET-001',
                'bank' => 'CAIXA',
                'notes' => 'Devolucio manual validada',
            ]
        );

        (new PaymentPayloadValidator())->validate($payload);

        Assert::same('REFUND|REF:RET-001', $payload['idempotency_key']);
        Assert::same('REFUND', $payload['movement_type']);
        Assert::same('TRANSFERENCIA', $payload['method']);
        Assert::same('INTRANET', $payload['source_channel']);
        Assert::same('40.00', $payload['amount']);
        Assert::same('2026-06-12 12:00:00', $payload['movement_date']);
        Assert::same('RET-001', $payload['reference']);
        Assert::same('CAIXA', $payload['bank']);
        Assert::same('Devolucio manual validada', $payload['notes']);
        Assert::same('11111111-1111-4111-8111-111111111111', $payload['allocations'][0]['uuid_factura']);
        Assert::same('40.00', $payload['allocations'][0]['amount']);
        Assert::same('INVOICE_REFUND', $payload['allocations'][0]['allocation_type']);
    }

    public function testBuildsFallbackRefundIdempotencyWithoutReference(): void
    {
        $payload = (new ManualRefundPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '25.50',
                'movement_date' => '2026-06-12',
                'num_visible' => 'A2026/12',
                'bank' => 'BANC TEST',
            ]
        );

        Assert::same('REFUND|FACT:A2026/12|DATA:2026-06-12|IMPORT:25.50|BANC:BANC_TEST', $payload['idempotency_key']);
    }

    public function testRegistersExternallyConfirmedRedsysRefund(): void
    {
        $payload = (new ManualRefundPayloadBuilder())
            ->forExistingInvoice(
                '11111111-1111-4111-8111-111111111111',
                [
                    'amount' => '40.00',
                    'movement_date' => '2026-10-05 00:15:00',
                    'method' => 'REDSYS',
                    'reference' => 'RDS-RETURN-42',
                ]
            );

        (new PaymentPayloadValidator())->validate($payload);

        Assert::same('REFUND', $payload['movement_type']);
        Assert::same('REDSYS', $payload['method']);
        Assert::same('RDS-RETURN-42', $payload['reference']);
    }

    public function testRefundAmountNeverRoundsAThirdDecimalIntoCash(): void
    {
        foreach (['1.005', '0.004', '12.999', '1e3'] as $invalid) {
            Assert::throws(SifException::class, function () use ($invalid): void {
                (new ManualRefundPayloadBuilder())->forExistingInvoice(
                    '11111111-1111-4111-8111-111111111111',
                    ['amount' => $invalid, 'movement_date' => '2026-10-11']
                );
            }, 422);
        }
    }

    public function testRefundExactCentIsPreserved(): void
    {
        $result = (new ManualRefundPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            ['amount' => '0.01', 'movement_date' => '2026-10-11']
        );
        Assert::same('0.01', $result['amount']);
    }

    public function testRejectsRoundedOrApproximateMoneyInRefundBuilder(): void
    {
        foreach (['10.005', '1e2', '10000000000.00', '-1.00', '0.000', 10.5] as $invalid) {
            Assert::throws(SifException::class, fn () =>
                (new ManualRefundPayloadBuilder())->forExistingInvoice(
                    '11111111-1111-4111-8111-111111111111',
                    [
                        'amount' => $invalid,
                        'movement_date' => '2026-10-11 10:00:00',
                    ]
                ), 422);
        }
    }

    public function testExactOneDecimalRefundDoesNotRoundOrChangeAllocation(): void
    {
        $payload = (new ManualRefundPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '10.5',
                'movement_date' => '2026-10-11 10:00:00',
            ]
        );
        Assert::same('10.50', $payload['amount']);
        Assert::same('10.50', $payload['allocations'][0]['amount']);
    }

    public function testRejectsNonIntegralRefundSourceEnrollmentIds(): void
    {
        foreach (['10.5', '1e2', '0', '-10', '0010', 10.5] as $invalid) {
            Assert::throws(SifException::class, fn () =>
                (new ManualRefundPayloadBuilder())->forExistingInvoice(
                    '11111111-1111-4111-8111-111111111111',
                    [
                        'amount' => '10.00',
                        'movement_date' => '2026-10-11 10:00:00',
                        'source_enrollment_id' => $invalid,
                    ]
                ), 422);
        }
        $valid = (new ManualRefundPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '10.00',
                'movement_date' => '2026-10-11 10:00:00',
                'source_enrollment_id' => '10',
            ]
        );
        Assert::same(10, $valid['source_enrollment_id']);
    }

    public function testCannotOverrideFiscalRefundAllocationType(): void
    {
        foreach (['INVOICE_PAYMENT', 'CREDIT_ALLOCATION', '', 100] as $invalidType) {
            Assert::throws(SifException::class, fn () =>
                (new ManualRefundPayloadBuilder())->forExistingInvoice(
                    '11111111-1111-4111-8111-111111111111',
                    [
                        'amount' => '10.00',
                        'movement_date' => '2026-10-11 10:00:00',
                        'allocation_type' => $invalidType,
                    ]
                ), 422);
        }
        $normalized = (new ManualRefundPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '10.00',
                'movement_date' => '2026-10-11 10:00:00',
                'allocation_type' => 'invoice_refund',
            ]
        );
        Assert::same('INVOICE_REFUND', $normalized['allocations'][0]['allocation_type']);
    }

    public function testRefundKeyCannotExceedPaymentTransactionColumn(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new ManualRefundPayloadBuilder())->forExistingInvoice(
                '11111111-1111-4111-8111-111111111111',
                [
                    'amount' => '10.00',
                    'movement_date' => '2026-10-11 10:00:00',
                    'idempotency_key' => str_repeat('A', 121),
                ]
            ), 422);
        $accepted = (new ManualRefundPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '10.00',
                'movement_date' => '2026-10-11 10:00:00',
                'idempotency_key' => str_repeat('A', 120),
            ]
        );
        Assert::same(120, strlen($accepted['idempotency_key']));
    }

    public function testExplicitEmptyEnrollmentIdDoesNotBypassFundLedger(): void
    {
        foreach (['', null] as $invalid) {
            Assert::throws(SifException::class, fn () =>
                (new ManualRefundPayloadBuilder())->forExistingInvoice(
                    '11111111-1111-4111-8111-111111111111',
                    [
                        'amount' => '10.00',
                        'movement_date' => '2026-10-11 10:00:00',
                        'source_enrollment_id' => $invalid,
                    ]
                ), 422);
        }
    }

    public function testRejectsInvalidRefundAmount(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new ManualRefundPayloadBuilder())->forExistingInvoice(
                '11111111-1111-4111-8111-111111111111',
                [
                    'amount' => '0.00',
                    'movement_date' => '2026-06-12',
                ]
            );
        }, 422);
    }
}
