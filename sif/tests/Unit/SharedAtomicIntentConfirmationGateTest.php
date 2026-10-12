<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedAtomicIntentConfirmationGate;
use Prisma\Sif\Tests\Support\Assert;

final class SharedAtomicIntentConfirmationGateTest
{
    private function snapshot(string $source): array
    {
        $snapshot = [
            'confirmed_billing' => ['name' => 'Escola', 'nif' => 'B12345678'],
            'declared_payer' => [
                'name' => 'Pagadora diferent', 'document' => '12345678Z',
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'billing_confirmed_at' => '2026-10-12T12:00:00Z',
        ];
        $snapshot[$source === 'PACK' ? 'confirmed_pack_scope' : 'confirmed_group_scope'] = [
            'idpag' => 901, 'amount' => '80.00', 'inscription_ids' => [10, 20],
        ];
        return $snapshot;
    }

    public function testPackConfirmedWithDistinctPayerIsAccepted(): void
    {
        (new SharedAtomicIntentConfirmationGate())->assertConfirmed(
            $this->snapshot('PACK'), 'PACK', 901, '80.00'
        );
    }

    public function testGroupConfirmedWithDistinctPayerIsAccepted(): void
    {
        (new SharedAtomicIntentConfirmationGate())->assertConfirmed(
            $this->snapshot('GRUP'), 'GRUP', 901, '80.00'
        );
    }

    public function testMissingConfirmationOrPayerIsRejectedBeforeRedsys(): void
    {
        $snap = $this->snapshot('PACK');
        unset($snap['declared_payer']);
        Assert::throws(SifException::class, fn () =>
            (new SharedAtomicIntentConfirmationGate())->assertConfirmed($snap, 'PACK', 901, '80.00'), 409);
        $snap = $this->snapshot('GRUP');
        unset($snap['confirmed_group_scope']);
        Assert::throws(SifException::class, fn () =>
            (new SharedAtomicIntentConfirmationGate())->assertConfirmed($snap, 'GRUP', 901, '80.00'), 409);
    }

    public function testWrongIdpagAmountOrSourceIsRejected(): void
    {
        $gate = new SharedAtomicIntentConfirmationGate();
        Assert::throws(SifException::class, fn () => $gate->assertConfirmed(
            $this->snapshot('PACK'), 'PACK', 902, '80.00'
        ), 409);
        Assert::throws(SifException::class, fn () => $gate->assertConfirmed(
            $this->snapshot('PACK'), 'PACK', 901, '80.01'
        ), 409);
        Assert::throws(SifException::class, fn () => $gate->assertConfirmed(
            $this->snapshot('GRUP'), 'PACK', 901, '80.00'
        ), 409);
    }

    public function testScopeCrossContaminationAndUntrustedOriginAreRejected(): void
    {
        $snap = $this->snapshot('PACK');
        $snap['confirmed_group_scope'] = $snap['confirmed_pack_scope'];
        Assert::throws(SifException::class, fn () =>
            (new SharedAtomicIntentConfirmationGate())->assertConfirmed($snap, 'PACK', 901, '80.00'), 409);

        $snap = $this->snapshot('PACK');
        $snap['declared_payer']['source'] = 'PROVIDER_VERIFIED';
        Assert::throws(SifException::class, fn () =>
            (new SharedAtomicIntentConfirmationGate())->assertConfirmed($snap, 'PACK', 901, '80.00'), 409);
    }
}
