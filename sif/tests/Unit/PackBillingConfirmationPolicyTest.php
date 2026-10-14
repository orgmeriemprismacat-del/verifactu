<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackBillingConfirmationPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class PackBillingConfirmationPolicyTest
{
    private function snapshot(): array
    {
        return [
            'pack' => ['ID_PACK' => 21, 'TITOL' => 'Pack 21', 'CODI' => 'PACK21'],
            'billing' => ['name' => 'Compradora Original', 'nif' => '12345678Z'],
            'items' => [
                ['ordinal' => 1, 'inscription' => ['ID' => 701, 'IDPAG' => 940, 'TOTAL' => '60.00']],
                ['ordinal' => 2, 'inscription' => ['ID' => 702, 'IDPAG' => 940, 'TOTAL' => '60.00']],
            ],
            'payment' => ['idpag' => 940, 'amount' => '120.00'],
        ];
    }

    private function payload(): array
    {
        return [
            'billing' => [
                'name' => 'Receptora Fiscal', 'nif' => 'B12345678',
                'address' => 'Carrer Nou 22', 'cp' => '17001',
                'city' => 'Girona', 'province' => 'Girona',
                'country' => 'ES', 'email' => 'fiscal@example.org',
            ],
            'payer' => [
                'name' => 'Persona Pagadora', 'document' => '12345678Z',
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'confirmed_at' => gmdate('Y-m-d\\TH:i:s\\Z'),
            'pack_scope' => PackBillingConfirmationPolicy::scope($this->snapshot(), 940, 21, '120.00'),
        ];
    }

    public function testAcceptsWholePackAndFreezesDistinctRecipient(): void
    {
        $valid = PackBillingConfirmationPolicy::normalize($this->payload(), $this->snapshot(), 940, 21, '120.00');
        Assert::same([701, 702], $valid['pack_scope']['inscription_ids']);
        Assert::same('Receptora Fiscal', $valid['billing']['name']);
        Assert::same('Persona Pagadora', $valid['payer']['name']);
        PackBillingConfirmationPolicy::assertSameFrozen([
            'confirmed_billing' => $valid['billing'],
            'declared_payer' => $valid['payer'],
            'confirmed_pack_scope' => $valid['pack_scope'],
            'billing_confirmed_at' => $valid['confirmed_at'],
        ], $valid);
    }

    public function testRejectsChangedMembersAmountAndRecipient(): void
    {
        $raw = $this->payload();
        $raw['pack_scope']['inscription_ids'] = [701];
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::normalize($raw, $this->snapshot(), 940, 21, '120.00'), 409);
        $raw = $this->payload();
        $raw['pack_scope']['amount'] = '119.00';
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::normalize($raw, $this->snapshot(), 940, 21, '120.00'), 409);
        $raw = $this->payload();
        $changed = $this->snapshot();
        $changed['items'][0]['inscription']['TOTAL'] = '59.00';
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::normalize($raw, $changed, 940, 21, '120.00'), 409);
        $normalized = PackBillingConfirmationPolicy::normalize($this->payload(), $this->snapshot(), 940, 21, '120.00');
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::assertSameFrozen([
                'confirmed_billing' => ['name' => 'Diferent'],
                'declared_payer' => $normalized['payer'],
                'confirmed_pack_scope' => $normalized['pack_scope'],
                'billing_confirmed_at' => $normalized['confirmed_at'],
            ], $normalized), 409);
    }

    public function testRejectsUnsupportedPerEnrolmentFiscalRecipientsInsteadOfSilentlyDroppingThem(): void
    {
        foreach (['recipients', 'pack_recipients', 'fiscal_recipients',
            'billing_by_inscription', 'recipient_by_inscription',
            'confirmed_pack_recipients'] as $field) {
            $raw = $this->payload();
            $raw[$field] = [
                ['id_insc' => 701, 'recipient_key' => 'NIF:12345678Z'],
                ['id_insc' => 702, 'recipient_key' => 'NIF:B12345678'],
            ];
            Assert::throws(SifException::class, fn () =>
                PackBillingConfirmationPolicy::normalize(
                    $raw, $this->snapshot(), 940, 21, '120.00'
                ), 409);
        }
    }

    public function testRejectsUnsupportedPerItemRecipientsInTheSharedFiscalScope(): void
    {
        $raw = $this->payload();
        $raw['pack_scope']['recipients'] = [
            ['id_insc' => 701, 'recipient_key' => 'NIF:12345678Z'],
        ];
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::normalize(
                $raw, $this->snapshot(), 940, 21, '120.00'
            ), 409);
    }

    public function testRejectsDuplicateAndCrossPaymentEnrollment(): void
    {
        $bad = $this->snapshot();
        $bad['items'][1]['inscription']['ID'] = 701;
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::scope($bad, 940, 21, '120.00'), 409);
        $bad = $this->snapshot();
        $bad['items'][1]['inscription']['IDPAG'] = 941;
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::scope($bad, 940, 21, '120.00'), 409);
    }
}
