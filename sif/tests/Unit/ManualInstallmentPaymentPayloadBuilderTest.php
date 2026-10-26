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
        Assert::same('FRACCIO|LEGACY:' . substr(hash('sha256',$payload['idempotency_key']),0,40), $payload['provider_ref']);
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

    public function testRejectsNonCanonicalOrOutOfRangeInstallmentInscription(): void
    {
        $builder = new ManualInstallmentPaymentPayloadBuilder();
        foreach (['7.8', 7.8, '1e2', '007', '-7', '0', 0, true, (string) PHP_INT_MAX . '0', []] as $invalid) {
            Assert::throws(SifException::class, static function () use ($builder, $invalid): void {
                $builder->forExistingInvoice(
                    '11111111-1111-4111-8111-111111111111',
                    [
                        'amount' => '40.00',
                        'movement_date' => '2026-06-12 10:30:00',
                        'id_insc' => $invalid,
                        'user' => 'adam',
                    ]
                );
            }, 422);
        }
    }


    public function testCanonicalInscriptionAliasesKeepTheSamePaymentIdentity(): void
    {
        $builder = new ManualInstallmentPaymentPayloadBuilder();
        $payloads = [];

        foreach (['id_insc', 'id_inscripcio', 'inscription_id'] as $alias) {
            $payloads[] = $builder->forExistingInvoice(
                '11111111-1111-4111-8111-111111111111',
                [
                    'amount' => '40.00',
                    'movement_date' => '2026-06-12 10:30:00',
                    $alias => '77',
                    'user' => 'adam',
                ]
            );
        }

        foreach ($payloads as $payload) {
            Assert::same(77, $payload['inscription_id']);
            Assert::same($payloads[0]['idempotency_key'], $payload['idempotency_key']);
            Assert::same($payloads[0]['provider_ref'], $payload['provider_ref']);
            (new PaymentPayloadValidator())->validate($payload);
        }
    }

    public function testInstallmentCannotBeRelabelledToBypassEnrollmentOwnership(): void
    {
        $builder = new ManualInstallmentPaymentPayloadBuilder();
        $baseInput = [
            'amount' => '40.00',
            'movement_date' => '2026-06-12 10:30:00',
            'id_insc' => 77,
            'user' => 'adam',
        ];

        // The SIF repository checks invoice/enrollment ownership for
        // INSTALLMENT_PAYMENT; no external caller may downgrade that label.
        foreach (['INVOICE_PAYMENT', 'PAYMENT', 'installment_payment', 33, false, []] as $invalid) {
            Assert::throws(SifException::class, static function () use ($builder, $baseInput, $invalid): void {
                $builder->forExistingInvoice(
                    '11111111-1111-4111-8111-111111111111',
                    $baseInput + ['allocation_type' => $invalid]
                );
            }, 422);
        }

        // Compatibility: absent/empty/canonical inputs all persist exactly
        // the same allocation type, reference and idempotency key.
        $canonical = $builder->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            $baseInput
        );
        foreach (['', '  ', 'INSTALLMENT_PAYMENT', ' INSTALLMENT_PAYMENT '] as $accepted) {
            $payload = $builder->forExistingInvoice(
                '11111111-1111-4111-8111-111111111111',
                $baseInput + ['allocation_type' => $accepted]
            );
            Assert::same('INSTALLMENT_PAYMENT', $payload['allocations'][0]['allocation_type']);
            Assert::same($canonical['idempotency_key'], $payload['idempotency_key']);
            Assert::same($canonical['provider_ref'], $payload['provider_ref']);
            (new PaymentPayloadValidator())->validate($payload);
        }
    }

    public function testRejectsNonMonetaryInputWithoutCoercion(): void
    {
        foreach ([true, false, [], new \stdClass()] as $invalid) {
            Assert::throws(SifException::class, static function () use ($invalid): void {
                (new ManualInstallmentPaymentPayloadBuilder())->forExistingInvoice(
                    '11111111-1111-4111-8111-111111111111',
                    ['amount' => $invalid, 'movement_date' => '2026-06-12', 'id_insc' => 77, 'user' => 'adam']
                );
            }, 422);
        }
    }

    public function testAcceptsCanonicalStringInstallmentInscription(): void
    {
        $payload = (new ManualInstallmentPaymentPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '40.00',
                'movement_date' => '2026-06-12 10:30:00',
                'id_insc' => '77',
                'user' => 'adam',
            ]
        );

        Assert::same(77, $payload['inscription_id']);
        (new PaymentPayloadValidator())->validate($payload);
    }

}
