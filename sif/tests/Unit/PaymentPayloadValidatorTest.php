<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;

final class PaymentPayloadValidatorTest
{
    public function testValidPaymentPayloadPasses(): void
    {
        $payload = $this->validPayload();

        Assert::same($payload, (new PaymentPayloadValidator())->validate($payload));
    }

    public function testNormalizesIdempotencyKeyBeforeReturningPayload(): void
    {
        $payload = $this->validPayload();
        $payload['idempotency_key'] = '  TRANSFERENCIA|REF:ABC123  ';

        $validated = (new PaymentPayloadValidator())->validate($payload);

        Assert::same('TRANSFERENCIA|REF:ABC123', $validated['idempotency_key']);
    }

    public function testSplitAllocationsEqualToMovementPass(): void
    {
        $payload = $this->validPayload();
        $payload['allocations'] = [
            [
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'amount' => '70.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ],
            [
                'uuid_factura' => '22222222-2222-4222-8222-222222222222',
                'amount' => '50.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ],
        ];

        Assert::same($payload, (new PaymentPayloadValidator())->validate($payload));
    }

    public function testMissingRequiredPaymentFieldThrowsValidationError(): void
    {
        $payload = $this->validPayload();
        unset($payload['idempotency_key']);

        $exception = Assert::throws(SifException::class, static fn () => (new PaymentPayloadValidator())->validate($payload), 422);

        Assert::same('Missing payment field idempotency_key', $exception->getMessage());
    }

    public function testInvalidMovementTypeThrowsValidationError(): void
    {
        $payload = $this->validPayload();
        $payload['movement_type'] = 'UNKNOWN';

        $exception = Assert::throws(SifException::class, static fn () => (new PaymentPayloadValidator())->validate($payload), 422);

        Assert::same('Invalid movement type', $exception->getMessage());
    }

    public function testPaymentRequiresAtLeastOneAllocation(): void
    {
        $payload = $this->validPayload();
        $payload['allocations'] = [];

        $exception = Assert::throws(SifException::class, static fn () => (new PaymentPayloadValidator())->validate($payload), 422);

        Assert::same('Payment requires at least one allocation', $exception->getMessage());
    }

    public function testZeroOrNegativePaymentAmountIsRejected(): void
    {
        foreach (['0', '0.00', '-1.00'] as $amount) {
            $payload = $this->validPayload();
            $payload['amount'] = $amount;

            $exception = Assert::throws(
                SifException::class,
                static fn () => (new PaymentPayloadValidator())->validate($payload),
                422
            );

            Assert::same('Invalid payment amount', $exception->getMessage());
        }
    }

    public function testZeroOrNegativeAllocationAmountIsRejected(): void
    {
        foreach (['0', '0.00', '-1.00'] as $amount) {
            $payload = $this->validPayload();
            $payload['allocations'][0]['amount'] = $amount;

            $exception = Assert::throws(
                SifException::class,
                static fn () => (new PaymentPayloadValidator())->validate($payload),
                422
            );

            Assert::same('Invalid payment allocation amount', $exception->getMessage());
        }
    }

    public function testAllocationSumMustEqualPaymentAmount(): void
    {
        $payload = $this->validPayload();
        $payload['allocations'][0]['amount'] = '100.00';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new PaymentPayloadValidator())->validate($payload),
            422
        );

        Assert::same('Payment allocations must equal payment amount', $exception->getMessage());
    }


    public function testRejectsIdempotencyKeyLongerThanStorageContract(): void
    {
        $payload = $this->validPayload();
        $payload['idempotency_key'] = str_repeat('X', 121);

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new PaymentPayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invalid payment field idempotency_key', $exception->getMessage());
    }

    public function testRejectsUnknownPaymentSourceChannel(): void
    {
        $payload = $this->validPayload();
        $payload['source_channel'] = 'UNKNOWN_CHANNEL';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new PaymentPayloadValidator())->validate($payload),
            422
        );

        Assert::same(
            'Invalid payment field source_channel',
            $exception->getMessage()
        );
    }

    public function testRejectsNonCanonicalPaymentSourceChannelCasing(): void
    {
        $payload = $this->validPayload();
        $payload['source_channel'] = 'intranet';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new PaymentPayloadValidator())->validate($payload),
            422
        );

        Assert::same(
            'Invalid payment field source_channel',
            $exception->getMessage()
        );
    }

    public function testRejectsSourceChannelLongerThanStorageContract(): void
    {
        $payload = $this->validPayload();
        $payload['source_channel'] = str_repeat('X', 31);

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new PaymentPayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invalid payment field source_channel', $exception->getMessage());
    }

    public function testRejectsAllocationTypeLongerThanStorageContract(): void
    {
        $payload = $this->validPayload();
        $payload['allocations'][0]['allocation_type'] = str_repeat('X', 31);

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new PaymentPayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invalid payment allocation type', $exception->getMessage());
    }

    public function testAcceptsDateOnlyPaymentMovementDateWithoutChangingPayload(): void
    {
        $payload = $this->validPayload();
        $payload['movement_date'] = '2026-06-02';

        $validated = (new PaymentPayloadValidator())->validate($payload);

        Assert::same('2026-06-02', $validated['movement_date']);
    }

    public function testRejectsInvalidOrFuturePaymentMovementDate(): void
    {
        foreach (['2026-02-30', '02/06/2026', '2999-01-01'] as $invalidDate) {
            $payload = $this->validPayload();
            $payload['movement_date'] = $invalidDate;

            Assert::throws(
                SifException::class,
                static fn () => (new PaymentPayloadValidator())->validate($payload),
                422
            );
        }
    }

    public function testRejectsPaymentMetadataLongerThanStorageContract(): void
    {
        foreach ([
            'provider_ref' => 81,
            'ds_order' => 41,
            'reference' => 121,
            'bank' => 121,
        ] as $field => $length) {
            $payload = $this->validPayload();
            $payload[$field] = str_repeat('X', $length);

            $exception = Assert::throws(
                SifException::class,
                static fn () => (new PaymentPayloadValidator())->validate($payload),
                422
            );

            Assert::same('Invalid payment field ' . $field, $exception->getMessage());
        }
    }

    public function testInstallmentRequiresExactlyOneInvoiceAllocationAndInscription(): void
    {
        $validator = new PaymentPayloadValidator();

        $missingInscription = $this->validPayload();
        $missingInscription['allocations'][0]['allocation_type'] = 'INSTALLMENT_PAYMENT';

        $exception = Assert::throws(
            SifException::class,
            static fn () => $validator->validate($missingInscription),
            422
        );
        Assert::same(
            'Installment payment requires inscription_id',
            $exception->getMessage()
        );

        $multiple = $this->validPayload();
        $multiple['amount'] = '120.00';
        $multiple['inscription_id'] = 10;
        $multiple['allocations'] = [
            [
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'amount' => '60.00',
                'allocation_type' => 'INSTALLMENT_PAYMENT',
            ],
            [
                'uuid_factura' => '22222222-2222-4222-8222-222222222222',
                'amount' => '60.00',
                'allocation_type' => 'INSTALLMENT_PAYMENT',
            ],
        ];

        $exception = Assert::throws(
            SifException::class,
            static fn () => $validator->validate($multiple),
            422
        );
        Assert::same(
            'Installment payment requires exactly one invoice allocation',
            $exception->getMessage()
        );
    }

    public function testInstallmentCannotAlsoProvideExplicitEnrollmentPlan(): void
    {
        $payload = $this->validPayload();
        $payload['inscription_id'] = 10;
        $payload['allocations'][0]['allocation_type'] = 'INSTALLMENT_PAYMENT';
        $payload['enrollment_allocations'] = [[
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'inscription_id' => 10,
            'amount' => '120.00',
            'order' => 1,
        ]];

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new PaymentPayloadValidator())->validate($payload),
            422
        );

        Assert::same(
            'Installment payment cannot include enrollment_allocations',
            $exception->getMessage()
        );
    }

    public function testEnrollmentPlanMustBeAnArrayAndOnlyAccompanyCharge(): void
    {
        $invalidShape = $this->validPayload();
        $invalidShape['enrollment_allocations'] = 'invalid';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new PaymentPayloadValidator())->validate($invalidShape),
            422
        );
        Assert::same(
            'Invalid payment enrollment_allocations',
            $exception->getMessage()
        );

        $refund = $this->validPayload();
        $refund['movement_type'] = 'REFUND';
        $refund['enrollment_allocations'] = [[
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'inscription_id' => 10,
            'amount' => '120.00',
            'order' => 1,
        ]];

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new PaymentPayloadValidator())->validate($refund),
            422
        );
        Assert::same(
            'Enrollment fund allocations require a CHARGE payment',
            $exception->getMessage()
        );
    }

    public function testInstallmentRejectsNonIntegerEnrollmentIdentifiers(): void
    {
        foreach (['1e3', '10.0', '0', '-1', 10.0] as $invalidId) {
            $payload = $this->validPayload();
            $payload['inscription_id'] = $invalidId;
            $payload['allocations'][0]['allocation_type'] = 'INSTALLMENT_PAYMENT';

            $exception = Assert::throws(
                SifException::class,
                static fn () => (new PaymentPayloadValidator())->validate($payload),
                422
            );

            Assert::same(
                'Installment payment requires inscription_id',
                $exception->getMessage()
            );
        }
    }

    public function testInstallmentAcceptsPositiveIntegerEnrollmentIdentifier(): void
    {
        $payload = $this->validPayload();
        $payload['inscription_id'] = '10';
        $payload['allocations'][0]['allocation_type'] = 'INSTALLMENT_PAYMENT';

        $validated = (new PaymentPayloadValidator())->validate($payload);

        Assert::same('10', $validated['inscription_id']);
    }

    public function testAmountBeyondDecimalStorageRangeIsRejected(): void
    {
        foreach ([
            '10000000000.00',
            '999999999999999999999.99',
        ] as $invalidAmount) {
            $payload = $this->validPayload();
            $payload['amount'] = $invalidAmount;
            $payload['allocations'][0]['amount'] = $invalidAmount;

            Assert::throws(
                SifException::class,
                static fn () => (new PaymentPayloadValidator())->validate($payload),
                422
            );
        }
    }

    public function testAmountsWithMoreThanTwoDecimalsAreRejected(): void
    {
        $payload = $this->validPayload();
        $payload['amount'] = '120.001';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new PaymentPayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invalid payment amount', $exception->getMessage());
    }

    private function validPayload(): array
    {
        return [
            'idempotency_key' => 'TRANSFERENCIA|REF:ABC123',
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => '120.00',
            'movement_date' => '2026-06-02 10:00:00',
            'allocations' => [[
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'amount' => '120.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ];
    }
}
