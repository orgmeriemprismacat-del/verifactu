<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Tests\Support\Assert;

final class CreditBalancePayloadBuilderTest
{
    public function testReceiptIdentityBindsApplicationAndCreditAndPreservesHistoricalReferences(): void
    {
        $class = \Prisma\Sif\Domain\CreditCompensationReceiptIdentity::class;
        $reference = $class::reference('credit-1', 'application-1');
        Assert::notSame($reference, $class::reference('credit-1', 'application-2'));
        Assert::notSame($reference, $class::reference('credit-2', 'application-1'));
        Assert::same(true, $class::matches(['PROVIDER_REF' => $reference, 'IDEMPOTENCY_KEY' => 'application-1'], 'credit-1'));
        Assert::same(false, $class::matches(['PROVIDER_REF' => $reference, 'IDEMPOTENCY_KEY' => 'application-2'], 'credit-1'));
        Assert::same(false, $class::matches(['PROVIDER_REF' => $reference, 'IDEMPOTENCY_KEY' => 'application-1'], 'credit-2'));
        Assert::same(true, $class::matches(['PROVIDER_REF' => 'credit-1'], 'credit-1'));
        Assert::same(false, $class::matches(['PROVIDER_REF' => ''], ''));
    }

    public function testRejectsAmountsThatWouldBeRoundedOrCoerced(): void
    {
        foreach (['0.001', '20.009', '1e2', '10000000000.00', 20.0, INF, NAN, true, [], '0', '-1'] as $amount) {
            Assert::throws(SifException::class, static function () use ($amount): void {
                (new CreditBalancePayloadBuilder())->forCompensation('credit', 'invoice', [
                    'amount' => $amount, 'movement_date' => '2026-06-12',
                ], ['NUM_VISIBLE' => 'A2026/1']);
            }, 422);
        }
    }

    public function testRejectsCoercedEnrollmentIdentityThroughEveryAlias(): void
    {
        foreach (['target_enrollment_id', 'id_insc_dest', 'id_insc_desti'] as $field) {
            foreach (['20.5', '2e1', '20junk', '0', '-1', 20.0, true, [], '999999999999999999999999'] as $id) {
                Assert::throws(SifException::class, static function () use ($field, $id): void {
                    (new CreditBalancePayloadBuilder())->forCompensation('credit', 'invoice', [
                        'amount' => '20.00', 'movement_date' => '2026-06-12', $field => $id,
                    ], ['NUM_VISIBLE' => 'A2026/1']);
                }, 422);
            }
        }
    }

    public function testRejectsNonStringCommandMetadata(): void
    {
        foreach (['idempotency_key', 'movement_date', 'notes', 'correlation_id', 'uuid_operation', 'allocation_type'] as $field) {
            foreach ([[], true, 123] as $value) {
                Assert::throws(SifException::class, static function () use ($field, $value): void {
                    $input = ['amount' => '20.00', 'movement_date' => '2026-06-12'];
                    $input[$field] = $value;
                    (new CreditBalancePayloadBuilder())->forCompensation('credit', 'invoice', $input, ['NUM_VISIBLE' => 'A2026/1']);
                }, 422);
            }
        }
    }

    public function testPreservesExactCentsAndExplicitOrderIdentity(): void
    {
        foreach (['20.01' => '20.01', '9999999999.99' => '9999999999.99', '0.01' => '0.01'] as $input => $expected) {
            $payload = (new CreditBalancePayloadBuilder())->forCompensation('credit', 'invoice', [
                'amount' => $input, 'movement_date' => '2026-06-12',
                'target_enrollment_id' => '20', 'idempotency_key' => 'ORDER:A',
            ], ['NUM_VISIBLE' => 'A2026/1']);
            Assert::same($expected, $payload['amount']);
            Assert::same($expected, $payload['allocations'][0]['amount']);
            Assert::same(20, $payload['target_enrollment_id']);
            Assert::same('ORDER:A', $payload['idempotency_key']);
        }
    }

    public function testBuildsCreditBalancePayloadForEconomicHolder(): void
    {
        $payload = (new CreditBalancePayloadBuilder())->forCreditBalance([
            'holder_type' => 'student',
            'holder_id' => 10,
            'holder_nif_cif' => '12345678Z',
            'holder_name' => 'Client Exemple',
            'amount' => '80',
            'source_type' => 'BAIXA',
            'source_id' => 44,
            'uuid_factura_origen' => 'origin-uuid',
            'uuid_factura_rectificativa' => 'rect-uuid',
            'review_after' => '2031-06-12',
        ]);

        Assert::same('STUDENT', $payload['holder_type']);
        Assert::same(10, $payload['holder_id']);
        Assert::same('12345678Z', $payload['holder_nif_cif']);
        Assert::same('Client Exemple', $payload['holder_name']);
        Assert::same('80.00', $payload['amount']);
        Assert::same('BAIXA', $payload['source_type']);
        Assert::same(44, $payload['source_id']);
        Assert::same('origin-uuid', $payload['uuid_factura_origen']);
        Assert::same('rect-uuid', $payload['uuid_factura_rectificativa']);
        Assert::same('2031-06-12', $payload['review_after']);
    }

    public function testBuildsCompensationPaymentPayloadForFutureInvoice(): void
    {
        $payload = (new CreditBalancePayloadBuilder())->forCompensation(
            'credit-uuid',
            'invoice-uuid',
            ['amount' => '60', 'movement_date' => '2026-06-12', 'notes' => 'Us de saldo'],
            ['NUM_VISIBLE' => 'A2026/000001']
        );

        (new PaymentPayloadValidator())->validate($payload);

        Assert::same('COMPENSACIO|UUID_CREDIT:credit-uuid|FACT:A2026/000001|IMPORT:60.00', $payload['idempotency_key']);
        Assert::same('COMPENSATION', $payload['movement_type']);
        Assert::same('COMPENSACIO', $payload['method']);
        Assert::same('INTRANET', $payload['source_channel']);
        Assert::same('60.00', $payload['amount']);
        Assert::same('2026-06-12 00:00:00', $payload['movement_date']);
        Assert::same('COMP|' . hash('sha256', 'credit-uuid|' . $payload['idempotency_key']), $payload['provider_ref']);
        Assert::same('Us de saldo', $payload['notes']);
        Assert::same('invoice-uuid', $payload['allocations'][0]['uuid_factura']);
        Assert::same('60.00', $payload['allocations'][0]['amount']);
        Assert::same('CREDIT_COMPENSATION', $payload['allocations'][0]['allocation_type']);
    }

    public function testRejectsFutureCompensationMovementDate(): void
    {
        Assert::throws(SifException::class, static function (): void {
            (new CreditBalancePayloadBuilder())->forCompensation(
                'credit-uuid',
                'invoice-uuid',
                ['amount' => '60', 'movement_date' => '2099-01-01'],
                ['NUM_VISIBLE' => 'A2099/000001']
            );
        }, 422);
    }

    public function testRejectsInvalidCompensationMovementDate(): void
    {
        Assert::throws(SifException::class, static function (): void {
            (new CreditBalancePayloadBuilder())->forCompensation(
                'credit-uuid',
                'invoice-uuid',
                ['amount' => '60', 'movement_date' => '2026-02-31'],
                ['NUM_VISIBLE' => 'A2026/000001']
            );
        }, 422);
    }

    public function testRejectsInvalidCreditAmount(): void
    {
        Assert::throws(SifException::class, static function (): void {
            (new CreditBalancePayloadBuilder())->forCreditBalance([
                'holder_type' => 'STUDENT',
                'holder_name' => 'Client Exemple',
                'amount' => '0',
                'source_type' => 'BAIXA',
            ]);
        }, 422);
    }
    public function testRejectsAmountsThatWouldRoundOrOverflow(): void
    {
        foreach (['0.001', '1.005', '1e2', '10000000000.00', '-1', '0', INF, NAN, true, []] as $amount) {
            Assert::throws(SifException::class, static fn () => (new CreditBalancePayloadBuilder())->forCreditBalance([
                'holder_type' => 'STUDENT', 'holder_name' => 'Client',
                'amount' => $amount, 'source_type' => 'BAIXA',
            ]), 422);
        }
    }

    public function testPreservesExactCentAndMaximumCredit(): void
    {
        foreach (['0.01', '9999999999.99', '80.10'] as $amount) {
            $payload = (new CreditBalancePayloadBuilder())->forCreditBalance([
                'holder_type' => 'STUDENT', 'holder_name' => 'Client',
                'amount' => $amount, 'source_type' => 'BAIXA',
            ]);
            Assert::same($amount, $payload['amount']);
        }
    }

    public function testRejectsIdentifiersInsteadOfTruncatingThem(): void
    {
        foreach (['holder_id', 'source_id', 'source_enrollment_id'] as $field) {
            foreach (['10junk', '1.9', '1e2', -1, 0, true, 1.5, '999999999999999999999'] as $value) {
                Assert::throws(SifException::class, static fn () => (new CreditBalancePayloadBuilder())->forCreditBalance([
                    'holder_type' => 'STUDENT', 'holder_name' => 'Client',
                    'amount' => '1.00', 'source_type' => 'BAIXA', $field => $value,
                ]), 422);
            }
        }
    }

    public function testRejectsUnsupportedCurrencyAndInvalidReviewDate(): void
    {
        foreach ([['currency' => 'USD'], ['currency' => null], ['review_after' => '2026-02-31'], ['review_after' => 'tomorrow']] as $extra) {
            Assert::throws(SifException::class, static fn () => (new CreditBalancePayloadBuilder())->forCreditBalance(array_merge([
                'holder_type' => 'STUDENT', 'holder_name' => 'Client',
                'amount' => '1.00', 'source_type' => 'BAIXA',
            ], $extra)), 422);
        }
    }

}
