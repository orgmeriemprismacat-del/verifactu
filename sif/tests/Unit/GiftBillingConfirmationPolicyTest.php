<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GiftBillingConfirmationPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class GiftBillingConfirmationPolicyTest
{
    public function testGiftScopeAndSeparateRecipientPayer(): void
    {
        $data = GiftBillingConfirmationPolicy::normalize($this->valid(), 17, '80.00');
        Assert::same('Entitat Facturable', $data['billing']['name']);
        Assert::same('Persona que paga', $data['payer']['name']);
        Assert::same(['gift_id' => 17, 'amount' => '80.00'], $data['gift_scope']);
        GiftBillingConfirmationPolicy::assertSameFrozen([
            'confirmed_billing' => $data['billing'],
            'declared_payer' => $data['payer'],
            'confirmed_gift_scope' => $data['gift_scope'],
            'billing_confirmed_at' => $data['confirmed_at'],
        ], $data);
    }

    public function testRejectsDifferentGiftIdAmountAndMissingScope(): void
    {
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::normalize($this->valid(), 18, '80.00'), 409);
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::normalize($this->valid(), 17, '79.00'), 409);
        $noScope = $this->valid();
        unset($noScope['gift_scope']);
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::normalize($noScope, 17, '80.00'), 409);
    }

    public function testRetryCannotChangeRecipientOrPayer(): void
    {
        $first = GiftBillingConfirmationPolicy::normalize($this->valid(), 17, '80.00');
        $snapshot = [
            'confirmed_billing' => $first['billing'],
            'declared_payer' => $first['payer'],
            'confirmed_gift_scope' => $first['gift_scope'],
            'billing_confirmed_at' => $first['confirmed_at'],
        ];
        $other = $first;
        $other['billing']['nif'] = '12345678Z';
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::assertSameFrozen($snapshot, $other), 409);
        $other = $first;
        $other['payer']['document'] = '99999999R';
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::assertSameFrozen($snapshot, $other), 409);
    }

    public function testStaleConfirmationRejected(): void
    {
        $stale = $this->valid();
        $stale['confirmed_at'] = gmdate('Y-m-d\TH:i:s\Z', time() - 3600);
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::normalize($stale, 17, '80.00'), 409);
    }

    private function valid(): array
    {
        return [
            'billing' => [
                'name' => 'Entitat Facturable', 'nif' => 'B12345678',
                'address' => 'Carrer Fictici 10', 'cp' => '17001', 'city' => 'Girona',
                'province' => 'Girona', 'country' => 'ES', 'email' => 'factures@example.org',
            ],
            'payer' => [
                'name' => 'Persona que paga', 'document' => '12345678Z',
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'gift_scope' => ['gift_id' => 17, 'amount' => '80.00'],
        ];
    }
}
