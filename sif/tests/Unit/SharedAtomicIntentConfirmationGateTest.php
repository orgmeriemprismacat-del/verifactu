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

    public function testAmbiguousPayerIsRejectedBeforeBankForPackAndGroup(): void
    {
        $gate = new SharedAtomicIntentConfirmationGate();
        foreach (['PACK', 'GRUP'] as $source) {
            $snap = $this->snapshot($source);
            // The older PAY field-level validator allows these characters,
            // but the immutable settlement cannot classify this document.
            $snap['declared_payer']['document'] = 'FOREIGN123';
            Assert::throws(SifException::class, fn () =>
                $gate->assertConfirmed($snap, $source, 901, '80.00'), 409);
        }
    }

    public function testUnambiguousEntityPayerSeparateFromRecipientIsAccepted(): void
    {
        $gate = new SharedAtomicIntentConfirmationGate();
        foreach (['PACK', 'GRUP'] as $source) {
            $snap = $this->snapshot($source);
            $snap['declared_payer']['document'] = 'B12345678';
            $snap['declared_payer']['name'] = 'Pagador diferent de la factura';
            $gate->assertConfirmed($snap, $source, 901, '80.00');
        }
    }

    public function testPayerNormalizationRetainsOriginalLedgerRef(): void
    {
        $a = \Prisma\Sif\Service\SharedDeclaredPayerIdentityPolicy::classify('12.345.678-Z');
        $b = \Prisma\Sif\Service\SharedDeclaredPayerIdentityPolicy::classify('12345678Z');
        Assert::same($b, $a);
        Assert::same('PERSON', $a['type']);
        Assert::same('DOC-SHA256:' . hash('sha256', '12345678Z'), $a['ref']);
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
