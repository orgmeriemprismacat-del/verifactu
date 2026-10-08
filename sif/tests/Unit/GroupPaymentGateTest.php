<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php';

final class GroupPaymentGateTest
{
    public function testAuthorizesPartialGroupPaymentFromAuthoritativeRows(): void
    {
        $rows = $this->rows();
        $rows[0]['PAGAMENT'] = '50.00';

        $checkout = \GroupPaymentGate::authorizeRows(
            $rows,
            $this->responsible(),
            ['importPagare' => '70.00'],
            950
        );

        Assert::same(950, $checkout['idpag']);
        Assert::same('200.00', $checkout['total_amount']);
        Assert::same('50.00', $checkout['already_paid_amount']);
        Assert::same('150.00', $checkout['pending_amount']);
        Assert::same('70.00', $checkout['payment_amount']);
        Assert::same('50.00', $checkout['snapshot']['payment']['paid_before']);
        Assert::same(2, count($checkout['snapshot']['items']));
    }

    public function testRejectsBrowserAmountAbovePendingBalance(): void
    {
        $rows = $this->rows();
        $rows[0]['PAGAMENT'] = '120.00';
        $rows[1]['PAGAMENT'] = '30.00';

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \GroupPaymentGate::authorizeRows(
                $rows,
                $this->responsible(),
                ['importPagare' => '60.00'],
                950
            );
        });
    }

    public function testRejectsMissingResponsibleIdentity(): void
    {
        $responsible = $this->responsible();
        $responsible['DNI'] = '';

        Assert::throws(\RuntimeException::class, function () use ($responsible): void {
            \GroupPaymentGate::authorizeRows(
                $this->rows(),
                $responsible,
                ['importPagare' => '50.00'],
                950
            );
        });
    }

    private function responsible(): array
    {
        return [
            'NOM' => 'Responsable',
            'COGNOMS' => 'Grup',
            'DNI' => '44444444G',
            'CORREU' => 'resp@example.test',
            'ADRECA' => 'Carrer Grup 4',
            'Codi_Postal' => '08004',
            'Poblacio' => 'Barcelona',
        ];
    }

    private function rows(): array
    {
        return [
            [
                'ID' => 751,
                'IDPAG' => 950,
                'ANY' => 2026,
                'MES' => '06',
                'CURS' => 'COM',
                'NOM' => 'Anna',
                'COGNOMS' => 'Participant',
                'DNI' => '11111111A',
                'CORREU' => 'anna@example.test',
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '0.00',
                'FACTURA_RELACIONADA' => null,
                'FRACCIONAT' => 1,
                'INSC CURS' => '1',
                'NOM_CURS' => 'Comunicacio assertiva',
            ],
            [
                'ID' => 752,
                'IDPAG' => 950,
                'ANY' => 2026,
                'MES' => '06',
                'CURS' => 'COM',
                'NOM' => 'Biel',
                'COGNOMS' => 'Participant',
                'DNI' => '22222222B',
                'CORREU' => 'biel@example.test',
                'A_PAGAR' => '80.00',
                'PAGAMENT' => '0.00',
                'FACTURA_RELACIONADA' => null,
                'FRACCIONAT' => 1,
                'INSC CURS' => '1',
                'NOM_CURS' => 'Comunicacio assertiva',
            ],
        ];
    }
}
