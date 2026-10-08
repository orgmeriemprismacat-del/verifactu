<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GroupPaymentGateTest
{
    public function testAuthorizesOnlyFullUnpaidGroupFromServerRows(): void
    {
        require_once dirname(__DIR__, 2)
            . '/codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php';

        $result = \GroupPaymentGate::authorizeRows(
            $this->rows(),
            $this->responsible(),
            ['importPagare' => '200.00'],
            950
        );

        Assert::same(950, $result['idpag']);
        Assert::same('GRUP', $result['source_type']);
        Assert::same('950', $result['source_id']);
        Assert::same('200.00', $result['payment_amount']);
        Assert::same('0.00', $result['already_paid_amount']);
        Assert::same('Responsable Grup', $result['snapshot']['billing']['name']);
        Assert::same(2, count($result['snapshot']['items']));
        Assert::same(1, $result['snapshot']['items'][0]['ordinal']);
        Assert::same(751, $result['snapshot']['items'][0]['inscription']['ID']);
        Assert::same(2, $result['snapshot']['items'][1]['ordinal']);
        Assert::same(752, $result['snapshot']['items'][1]['inscription']['ID']);
    }

    public function testRejectsBrowserAmountDifferentFromServerPendingTotal(): void
    {
        require_once dirname(__DIR__, 2)
            . '/codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php';

        Assert::throws(
            \RuntimeException::class,
            fn () => \GroupPaymentGate::authorizeRows(
                $this->rows(),
                $this->responsible(),
                ['importPagare' => '10.00'],
                950
            )
        );
    }

    public function testRejectsPreviouslyPaidGroupForAutomaticCutover(): void
    {
        require_once dirname(__DIR__, 2)
            . '/codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php';

        $rows = $this->rows();
        $rows[0]['PAGAMENT'] = '20.00';

        Assert::throws(
            \RuntimeException::class,
            fn () => \GroupPaymentGate::authorizeRows(
                $rows,
                $this->responsible(),
                ['importPagare' => '180.00'],
                950
            )
        );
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
                'Grup' => 'A',
                'NOM' => 'Anna',
                'COGNOMS' => 'Participant',
                'DNI' => '11111111A',
                'CORREU' => 'anna@example.test',
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '0.00',
                'FACTURA_RELACIONADA' => null,
                'NOM_CURS' => 'Comunicacio assertiva',
            ],
            [
                'ID' => 752,
                'IDPAG' => 950,
                'ANY' => 2026,
                'MES' => '06',
                'CURS' => 'COM',
                'Grup' => 'A',
                'NOM' => 'Biel',
                'COGNOMS' => 'Participant',
                'DNI' => '22222222B',
                'CORREU' => 'biel@example.test',
                'A_PAGAR' => '80.00',
                'PAGAMENT' => '0.00',
                'FACTURA_RELACIONADA' => null,
                'NOM_CURS' => 'Comunicacio assertiva',
            ],
        ];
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
}
