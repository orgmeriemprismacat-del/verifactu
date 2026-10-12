<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackBillingConfirmationPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class PackBillingConfirmationPolicyTest
{
    public function testFullHomogeneousPackConfirmationsKeepPayerSeparate(): void
    {
        $result = PackBillingConfirmationPolicy::normalize(
            $this->confirmation(), $this->snapshot(), 900, '150.00'
        );
        Assert::same([701, 702], $result['pack_scope']['inscription_ids']);
        Assert::same('B12345678', $result['billing']['nif']);
        Assert::same('Persona Pagadora', $result['payer']['name']);
        PackBillingConfirmationPolicy::assertSameFrozen([
            'confirmed_billing' => $result['billing'],
            'declared_payer' => $result['payer'],
            'confirmed_pack_scope' => $result['pack_scope'],
        ], $result);
    }

    public function testMixedFiscalReceiversCannotBecomeSinglePackInvoice(): void
    {
        $scope = $this->snapshot();
        $scope['items'][1]['inscription']['DNI'] = '99999999Z';
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::normalize($this->confirmation(), $scope, 900, '150.00'), 409);
    }

    public function testWrongPaymentAmountAndEnrollmentOrderFailClosed(): void
    {
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::normalize($this->confirmation(), $this->snapshot(), 900, '149.00'), 409);
        $changed = $this->confirmation();
        $changed['pack_scope']['inscription_ids'] = [702, 701];
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::normalize($changed, $this->snapshot(), 900, '150.00'), 409);
    }

    public function testChangedInvoiceRecipientAndCoverageRequireReconciliation(): void
    {
        $original = PackBillingConfirmationPolicy::normalize(
            $this->confirmation(), $this->snapshot(), 900, '150.00'
        );
        $stored = [
            'confirmed_billing' => $original['billing'],
            'declared_payer' => $original['payer'],
            'confirmed_pack_scope' => $original['pack_scope'],
        ];
        $different = $original;
        $different['billing']['name'] = 'Altra entitat';
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::assertSameFrozen($stored, $different), 409);
        $different = $original;
        $different['pack_scope']['inscription_ids'] = [701];
        Assert::throws(SifException::class, fn () =>
            PackBillingConfirmationPolicy::assertSameFrozen($stored, $different), 409);
    }

    private function snapshot(): array
    {
        $inscription = [
            'ID' => 701, 'IDPAG' => 900, 'NOM' => 'Persona', 'COGNOMS' => 'Inscrita',
            'DNI' => '11111111H', 'ADRECA' => 'Carrer Ex 5', 'Codi_Postal' => '17001',
            'Poblacio' => 'Girona', 'CORREU' => 'factura@example.org',
        ];
        $billing = [
            'name' => 'Persona Inscrita', 'nif' => '11111111H', 'address' => 'Carrer Ex 5',
            'cp' => '17001', 'city' => 'Girona', 'email' => 'factura@example.org',
            'country' => 'ES',
        ];
        return [
            'pack' => ['ID_PACK' => 5],
            'billing' => $billing,
            'items' => [
                ['ordinal' => 1, 'inscription' => $inscription],
                ['ordinal' => 2, 'inscription' => array_replace($inscription, ['ID' => 702])],
            ],
        ];
    }

    private function confirmation(): array
    {
        return [
            'billing' => [
                'name' => 'Entitat Destinatària', 'nif' => 'B12345678',
                'address' => 'Carrer Fiscal 20', 'cp' => '17001',
                'city' => 'Girona', 'province' => 'Girona',
                'country' => 'ES', 'email' => 'comptabilitat@example.org',
            ],
            'payer' => [
                'name' => 'Persona Pagadora', 'document' => '12345678Z',
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'pack_scope' => [
                'idpag' => 900, 'pack_id' => 5,
                'amount' => '150.00', 'inscription_ids' => [701, 702],
            ],
        ];
    }
}
