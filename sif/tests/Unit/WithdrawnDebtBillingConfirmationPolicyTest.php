<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\WithdrawnDebtBillingConfirmationPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class WithdrawnDebtBillingConfirmationPolicyTest
{
    private function invoice(): array
    {
        return [
            'BILLING_NOM_RAO' => 'Escola de prova',
            'BILLING_NIF_CIF' => 'B12345678',
            'BILLING_ADRECA' => 'Carrer Test 12',
            'BILLING_CP' => '08001',
            'BILLING_POBLACIO' => 'Barcelona',
            'BILLING_PROVINCIA' => 'Barcelona',
            'BILLING_PAIS' => 'ES',
            'BILLING_EMAIL' => 'fiscal@example.org',
        ];
    }

    public function testExistingIssuedInvoiceRecipientIsImmutableInput(): void
    {
        $invoice = $this->invoice();
        $snapshot = WithdrawnDebtBillingConfirmationPolicy::snapshot($invoice);
        Assert::same('B12345678', $snapshot['nif']);
        Assert::same('Escola de prova', $snapshot['name']);
        Assert::matchesRegularExpression(
            '/^[0-9a-f]{64}$/D',
            WithdrawnDebtBillingConfirmationPolicy::fingerprint($invoice)
        );
    }

    public function testChangingOriginalF1BillingInvalidatesConfirmation(): void
    {
        $invoice = $this->invoice();
        $first = WithdrawnDebtBillingConfirmationPolicy::fingerprint($invoice);
        $invoice['BILLING_NOM_RAO'] = 'Una altra entitat';
        Assert::notSame(
            $first,
            WithdrawnDebtBillingConfirmationPolicy::fingerprint($invoice)
        );
    }

    public function testMissingTaxAddressFailsClosed(): void
    {
        $invoice = $this->invoice();
        $invoice['BILLING_ADRECA'] = '';
        Assert::throws(SifException::class, static fn () =>
            WithdrawnDebtBillingConfirmationPolicy::snapshot($invoice), 409);
    }

    public function testHtmlAndControlCharactersAreRejectedFromOriginalF1(): void
    {
        $invoice = $this->invoice();
        $invoice['BILLING_NOM_RAO'] = '<script>alert(1)</script>';
        Assert::throws(SifException::class, static fn () =>
            WithdrawnDebtBillingConfirmationPolicy::snapshot($invoice), 409);
    }

    public function testPayerIsDeclaredByActualPayPageNotBrowserSourceTypeOverride(): void
    {
        $payer = WithdrawnDebtBillingConfirmationPolicy::confirmedPayer([
            'name' => 'Persona Pagadora',
            'document' => '12345678Z',
            'source' => 'PAY_CHECKOUT_DECLARED',
        ]);
        Assert::same('12345678Z', $payer['document']);
        Assert::same('PAY_CHECKOUT_DECLARED', $payer['source']);

        Assert::throws(SifException::class, static fn () =>
            WithdrawnDebtBillingConfirmationPolicy::confirmedPayer([
                'name' => 'Persona Pagadora',
                'document' => '12345678Z',
                'source' => 'INTRANET_OVERRIDE',
            ]), 422);
    }

    public function testDeclaredPayerCannotContainHtml(): void
    {
        Assert::throws(SifException::class, static fn () =>
            WithdrawnDebtBillingConfirmationPolicy::confirmedPayer([
                'name' => '<img src=x>',
                'document' => '12345678Z',
                'source' => 'PAY_CHECKOUT_DECLARED',
            ]), 422);
    }
}
