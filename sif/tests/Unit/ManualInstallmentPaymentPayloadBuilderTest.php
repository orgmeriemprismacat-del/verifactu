<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;

final class ManualInstallmentPaymentPayloadBuilderTest
{
    public function testBuildsManualInstallmentPayloadForExistingInvoice(): void
    {
        $payload = (new ManualInstallmentPaymentPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '40',
                'movement_date' => '2026-06-12 10:30:00',
                'id_insc' => 77,
                'user' => 'adam',
                'notes' => 'Primera fraccio',
            ]
        );

        Assert::same('MANUAL|FRACCIO|ID_INSC:77|DATA:2026-06-12|IMPORT:40.00|USUARI:adam', $payload['idempotency_key']);
        Assert::same('CHARGE', $payload['movement_type']);
        Assert::same('MANUAL', $payload['method']);
        Assert::same('INTRANET', $payload['source_channel']);
        Assert::same('40.00', $payload['amount']);
        Assert::same('2026-06-12 10:30:00', $payload['movement_date']);
        Assert::same('FRACCIO|ID_INSC:77|USUARI:adam', $payload['provider_ref']);
        Assert::same(77, $payload['inscription_id']);
        Assert::same('Primera fraccio', $payload['notes']);
        Assert::same('11111111-1111-4111-8111-111111111111', $payload['allocations'][0]['uuid_factura']);
        Assert::same('40.00', $payload['allocations'][0]['amount']);
        Assert::same('INSTALLMENT_PAYMENT', $payload['allocations'][0]['allocation_type']);

        (new PaymentPayloadValidator())->validate($payload);
    }

    public function testUsesExplicitInstallmentEventIdentifierWhenProvided(): void
    {
        $payload = (new ManualInstallmentPaymentPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '40',
                'movement_date' => '2026-06-12 10:30:00',
                'id_insc' => 77,
                'user' => 'adam',
                'operation_id' => 'BANK-20260612-0001',
            ]
        );

        Assert::same('MANUAL|FRACCIO|EVENT:BANK-20260612-0001', $payload['idempotency_key']);
        Assert::same('FRACCIO|ID_INSC:77|EVENT:BANK-20260612-0001', $payload['provider_ref']);
        (new PaymentPayloadValidator())->validate($payload);
    }

    public function testRejectsAmountsThatRequireRounding(): void
    {
        foreach (['10.009', '0.00'] as $invalidAmount) {
            Assert::throws(
                SifException::class,
                static fn (): array => (new ManualInstallmentPaymentPayloadBuilder())
                    ->forExistingInvoice(
                        '11111111-1111-4111-8111-111111111111',
                        [
                            'amount' => $invalidAmount,
                            'movement_date' => '2026-06-12',
                            'id_insc' => '77',
                            'user' => 'adam',
                        ]
                    ),
                422
            );
        }
    }

    public function testRejectsNonIntegerInstallmentEnrollmentId(): void
    {
        foreach ([
            '77.0',
            '0',
            '-1',
            '999999999999999999999999999999999999',
        ] as $invalidId) {
            Assert::throws(
                SifException::class,
                static fn (): array => (new ManualInstallmentPaymentPayloadBuilder())
                    ->forExistingInvoice(
                        '11111111-1111-4111-8111-111111111111',
                        [
                            'amount' => '40.00',
                            'movement_date' => '2026-06-12',
                            'id_insc' => $invalidId,
                            'user' => 'adam',
                        ]
                    ),
                422
            );
        }
    }

    public function testRejectsNonStringInstallmentMetadata(): void
    {
        foreach ([
            ['movement_date' => ['2026-06-12']],
            ['operation_id' => ['EVENT']],
            ['reference' => ['REF']],
            ['ds_order' => ['ORDER']],
            ['bank' => ['BANK']],
            ['notes' => ['NOTE']],
        ] as $override) {
            Assert::throws(
                SifException::class,
                static fn (): array => (new ManualInstallmentPaymentPayloadBuilder())
                    ->forExistingInvoice(
                        '11111111-1111-4111-8111-111111111111',
                        array_merge([
                            'amount' => '40.00',
                            'movement_date' => '2026-06-12',
                            'id_insc' => '77',
                            'user' => 'adam',
                        ], $override)
                    ),
                422
            );
        }
    }

    public function testRejectsMissingInstallmentInscription(): void
    {
        Assert::throws(SifException::class, static function (): void {
            (new ManualInstallmentPaymentPayloadBuilder())->forExistingInvoice(
                '11111111-1111-4111-8111-111111111111',
                [
                    'amount' => '40',
                    'movement_date' => '2026-06-12',
                    'user' => 'adam',
                ]
            );
        }, 422);
    }
}
