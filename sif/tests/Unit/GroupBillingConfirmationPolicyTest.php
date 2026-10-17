<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupBillingConfirmationPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class GroupBillingConfirmationPolicyTest
{
    public function testAcceptsWholeTrustedGroupWithSeparatedPayer(): void
    {
        $result = GroupBillingConfirmationPolicy::normalize(
            $this->payload(), $this->snapshot(), 940, '80.00'
        );
        Assert::same([701, 702], $result['group_scope']['inscription_ids']);
        Assert::same('Entitat Facturable', $result['billing']['name']);
        Assert::same('Persona Pagadora', $result['payer']['name']);
        GroupBillingConfirmationPolicy::assertSameFrozen([
            'confirmed_billing' => $result['billing'],
            'declared_payer' => $result['payer'],
            'confirmed_group_scope' => $result['group_scope'],
        ], $result);
    }

    public function testCannotConfirmOnlyOneEnrollmentOrManipulateOrder(): void
    {
        $single = $this->payload();
        $single['group_scope']['inscription_ids'] = [701];
        Assert::throws(SifException::class, fn () =>
            GroupBillingConfirmationPolicy::normalize($single, $this->snapshot(), 940, '80.00'), 409);

        $reverse = $this->payload();
        $reverse['group_scope']['inscription_ids'] = [702, 701];
        Assert::throws(SifException::class, fn () =>
            GroupBillingConfirmationPolicy::normalize($reverse, $this->snapshot(), 940, '80.00'), 409);
    }

    public function testRejectsUnsupportedMultiRecipientBillingInsteadOfDroppingIt(): void
    {
        foreach (['recipients', 'group_recipients', 'fiscal_recipients',
            'billing_by_inscription', 'recipient_by_inscription',
            'confirmed_group_recipients'] as $field) {
            $raw = $this->payload();
            $raw[$field] = [
                ['id_insc' => 701, 'recipient_key' => 'NIF:12345678Z'],
                ['id_insc' => 702, 'recipient_key' => 'NIF:B12345678'],
            ];
            Assert::throws(SifException::class, fn () =>
                GroupBillingConfirmationPolicy::normalize(
                    $raw, $this->snapshot(), 940, '80.00'
                ), 409);
        }
    }

    public function testRejectsNestedMultiRecipientScope(): void
    {
        $raw = $this->payload();
        $raw['group_scope']['recipients'] = [
            ['id_insc' => 701, 'recipient_key' => 'NIF:12345678Z'],
        ];
        Assert::throws(SifException::class, fn () =>
            GroupBillingConfirmationPolicy::normalize(
                $raw, $this->snapshot(), 940, '80.00'
            ), 409);
    }

    public function testAmountAndIdpagMustMatchTrustedValues(): void
    {
        Assert::throws(SifException::class, fn () =>
            GroupBillingConfirmationPolicy::normalize($this->payload(), $this->snapshot(), 941, '80.00'), 409);
        Assert::throws(SifException::class, fn () =>
            GroupBillingConfirmationPolicy::normalize($this->payload(), $this->snapshot(), 940, '79.00'), 409);
    }

    public function testRejectsDuplicateEnrollmentAndNonCanonicalId(): void
    {
        $duplicate = $this->snapshot();
        $duplicate['items'][1]['inscription']['ID'] = 701;
        Assert::throws(SifException::class, fn () =>
            GroupBillingConfirmationPolicy::idsFromSnapshot($duplicate), 409);
        $malformed = $this->snapshot();
        $malformed['items'][0]['inscription']['ID'] = '0701';
        Assert::throws(SifException::class, fn () =>
            GroupBillingConfirmationPolicy::idsFromSnapshot($malformed), 422);
    }

    public function testReconfirmingWithDifferentRecipientOrScopeNeedsReconciliation(): void
    {
        $original = GroupBillingConfirmationPolicy::normalize($this->payload(), $this->snapshot(), 940, '80.00');
        $stored = [
            'confirmed_billing' => $original['billing'],
            'declared_payer' => $original['payer'],
            'confirmed_group_scope' => $original['group_scope'],
        ];
        $changed = $original;
        $changed['billing']['nif'] = 'B12345678';
        Assert::throws(SifException::class, fn () =>
            GroupBillingConfirmationPolicy::assertSameFrozen($stored, $changed), 409);
        $changed = $original;
        $changed['group_scope']['inscription_ids'] = [701];
        Assert::throws(SifException::class, fn () =>
            GroupBillingConfirmationPolicy::assertSameFrozen($stored, $changed), 409);
    }

    private function snapshot(): array
    {
        return [
            'items' => [
                ['inscription' => ['ID' => 702]],
                ['inscription' => ['ID' => 701]],
            ],
        ];
    }

    private function payload(): array
    {
        return [
            'billing' => [
                'name' => 'Entitat Facturable',
                'nif' => 'B12345678',
                'address' => 'Carrer Fiscal 10',
                'cp' => '17001',
                'city' => 'Girona',
                'province' => 'Girona',
                'country' => 'ES',
                'email' => 'factures@example.org',
            ],
            'payer' => [
                'name' => 'Persona Pagadora',
                'document' => '12345678Z',
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'group_scope' => [
                'idpag' => 940,
                'amount' => '80.00',
                'inscription_ids' => [701, 702],
            ],
        ];
    }
}
