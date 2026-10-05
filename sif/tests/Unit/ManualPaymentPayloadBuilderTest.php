<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualPaymentPayloadBuilder;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;

final class ManualPaymentPayloadBuilderTest
{
    public function testBuildsTransferPayloadForExistingInvoiceWithReference(): void
    {
        $payload = (new ManualPaymentPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '120',
                'movement_date' => '2026-06-06 10:30:00',
                'reference' => 'TRF900',
                'bank' => 'CAIXA',
            ]
        );

        Assert::same('TRANSFERENCIA|REF:TRF900', $payload['idempotency_key']);
        Assert::same('CHARGE', $payload['movement_type']);
        Assert::same('TRANSFERENCIA', $payload['method']);
        Assert::same('INTRANET', $payload['source_channel']);
        Assert::same('120.00', $payload['amount']);
        Assert::same('2026-06-06 10:30:00', $payload['movement_date']);
        Assert::same('TRF900', $payload['reference']);
        Assert::same('CAIXA', $payload['bank']);
        Assert::same('11111111-1111-4111-8111-111111111111', $payload['allocations'][0]['uuid_factura']);
        Assert::same('120.00', $payload['allocations'][0]['amount']);
        Assert::same('INVOICE_PAYMENT', $payload['allocations'][0]['allocation_type']);

        (new PaymentPayloadValidator())->validate($payload);
    }

    public function testPrioritizesImmutableBankEventIdOverFreeTextReference(): void
    {
        $payload = (new ManualPaymentPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'amount' => '120',
                'movement_date' => '2026-10-03 10:30:00',
                'external_bank_event_id' => 'BANK-EVENT-42',
                'reference' => 'MATRICULA',
                'bank' => 'CAIXA',
            ]
        );

        $bankEventReference = 'BANK_EVENT_SHA256:' . hash('sha256', "CAIXA\nBANK-EVENT-42");

        Assert::same('TRANSFERENCIA|' . $bankEventReference, $payload['idempotency_key']);
        Assert::same('BANK-EVENT-42', $payload['provider_ref']);
        Assert::same($bankEventReference, $payload['reference']);

        (new PaymentPayloadValidator())->validate($payload);
    }

    public function testBuildsFallbackIdempotencyWhenReferenceIsMissing(): void
    {
        $payload = (new ManualPaymentPayloadBuilder())->forExistingInvoice(
            '11111111-1111-4111-8111-111111111111',
            [
                'num_visible' => 'A2026/000123',
                'amount' => '75',
                'movement_date' => '2026-06-06',
                'reference' => '   ',
                'bank' => 'BANC TEST',
            ]
        );

        Assert::same(
            'TRANSFERENCIA|FACT:A2026/000123|DATA:2026-06-06|IMPORT:75.00|BANC:BANC_TEST',
            $payload['idempotency_key']
        );
        Assert::same('75.00', $payload['amount']);
        Assert::same('2026-06-06 00:00:00', $payload['movement_date']);
        Assert::same('75.00', $payload['allocations'][0]['amount']);

        (new PaymentPayloadValidator())->validate($payload);
    }

    public function testRejectsInvalidOrFutureMovementDates(): void
    {
        foreach (['2026-02-31', '2099-01-01'] as $movementDate) {
            Assert::throws(
                SifException::class,
                static fn (): array => (new ManualPaymentPayloadBuilder())->forExistingInvoice(
                    '11111111-1111-4111-8111-111111111111',
                    [
                        'amount' => '10.00',
                        'movement_date' => $movementDate,
                    ]
                ),
                422
            );
        }
    }

    public function testRejectsLossyOrScientificTransferAmounts(): void
    {
        foreach (['0.005', '1e2', '12.345'] as $amount) {
            Assert::throws(
                SifException::class,
                static fn (): array => (new ManualPaymentPayloadBuilder())->forExistingInvoice(
                    '11111111-1111-4111-8111-111111111111',
                    [
                        'amount' => $amount,
                        'movement_date' => '2026-10-03',
                    ]
                ),
                422
            );
        }
    }

    public function testRejectsMissingTransferAmount(): void
    {
        Assert::throws(
            SifException::class,
            static fn (): array => (new ManualPaymentPayloadBuilder())->forExistingInvoice(
                '11111111-1111-4111-8111-111111111111',
                ['movement_date' => '2026-06-06']
            ),
            422
        );
    }
}
