<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GiftBillingConfirmationPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class GiftBillingConfirmationPolicyTest
{
    public function testCorrectGiftAndFiscalRecipientIndependentOfPayer(): void
    {
        $result = GiftBillingConfirmationPolicy::normalize($this->payload(), $this->snapshot());
        Assert::same(77, $result['gift_scope']['gift_id']);
        Assert::same('120.00', $result['gift_scope']['amount']);
        Assert::same('Entitat Factura', $result['billing']['name']);
        Assert::same('Persona Pagadora', $result['payer']['name']);
        GiftBillingConfirmationPolicy::assertSameFrozen([
            'confirmed_billing' => $result['billing'],
            'declared_payer' => $result['payer'],
            'confirmed_gift_scope' => $result['gift_scope'],
        ], $result);
    }

    public function testRejectsWrongGiftAmountAndGiftCode(): void
    {
        $bad = $this->payload();
        $bad['gift_scope']['gift_id'] = 78;
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::normalize($bad, $this->snapshot()), 409);
        $bad = $this->payload();
        $bad['gift_scope']['amount'] = '100.00';
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::normalize($bad, $this->snapshot()), 409);
        $bad = $this->payload();
        $bad['gift_scope']['code_sha256'] = str_repeat('0', 64);
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::normalize($bad, $this->snapshot()), 409);
    }

    public function testRejectsModifiedFiscalRecipientOnReplay(): void
    {
        $old = GiftBillingConfirmationPolicy::normalize($this->payload(), $this->snapshot());
        $frozen = [
            'confirmed_billing' => $old['billing'],
            'declared_payer' => $old['payer'],
            'confirmed_gift_scope' => $old['gift_scope'],
        ];
        $new = $old;
        $new['billing']['nif'] = 'B33333333';
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::assertSameFrozen($frozen, $new), 409);
        $new = $old;
        $new['gift_scope']['gift_id'] = 78;
        Assert::throws(SifException::class, fn () =>
            GiftBillingConfirmationPolicy::assertSameFrozen($frozen, $new), 409);
    }

    public function testShortAndSlashDeclaredPayerDocumentsRemainSeparateFromFiscalRecipient(): void
    {
        foreach (['ABC', 'AB12', 'AB/12', str_repeat('A', 30)] as $document) {
            $input = $this->payload();
            $input['payer']['document'] = $document;
            $result = GiftBillingConfirmationPolicy::normalize($input, $this->snapshot());
            Assert::same($document, $result['payer']['document']);
            Assert::same($input['billing']['nif'], $result['billing']['nif']);
            $frozen = [
                'confirmed_billing' => $result['billing'],
                'declared_payer' => $result['payer'],
                'confirmed_gift_scope' => $result['gift_scope'],
            ];
            $modified = $result;
            $modified['payer']['document'] = 'XYZ';
            Assert::throws(SifException::class, fn () =>
                GiftBillingConfirmationPolicy::assertSameFrozen($frozen, $modified), 409);
        }
    }

    private function snapshot(): array
    {
        return ['gift' => [
            'ID' => 77, 'IMPORT' => '120.00', 'CODI' => 'REGAL-77',
        ]];
    }

    private function payload(): array
    {
        return [
            'billing' => [
                'name' => 'Entitat Factura', 'nif' => 'B12345678',
                'address' => 'Carrer Fiscal 10', 'cp' => '17001',
                'city' => 'Girona', 'province' => 'Girona',
                'country' => 'ES', 'email' => 'factures@example.org',
            ],
            'payer' => [
                'name' => 'Persona Pagadora', 'document' => '12345678Z',
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'gift_scope' => [
                'gift_id' => 77, 'amount' => '120.00',
                'code_sha256' => hash('sha256', 'REGAL-77'),
            ],
        ];
    }
}
