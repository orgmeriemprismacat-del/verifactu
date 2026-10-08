<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3)
    . '/codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php';

final class GroupPaymentGateTest
{
    public function testAuthorizesFreshFullGroupPaymentFromServerRows(): void
    {
        $checkout = \GroupPaymentGate::authorizeRows(
            $this->rows(),
            $this->responsible(),
            ['importPagare' => '200.00'],
            950
        );

        Assert::same(950, $checkout['idpag']);
        Assert::same('GRUP', $checkout['source_type']);
        Assert::same('950', $checkout['source_id']);
        Assert::same('200.00', $checkout['total_amount']);
        Assert::same('0.00', $checkout['already_paid_amount']);
        Assert::same('200.00', $checkout['payment_amount']);
        Assert::same('44444444G', $checkout['snapshot']['responsible']['DNI']);
        Assert::same(1, $checkout['snapshot']['items'][0]['ordinal']);
        Assert::same(2, $checkout['snapshot']['items'][1]['ordinal']);
        Assert::same(751, $checkout['snapshot']['items'][0]['inscription']['ID']);
        Assert::same(752, $checkout['snapshot']['items'][1]['inscription']['ID']);
    }

    public function testRejectsPartialGroupStateInsteadOfIssuingWholeGroupInvoice(): void
    {
        $rows = $this->rows();
        $rows[0]['PAGAMENT'] = '20.00';

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \GroupPaymentGate::authorizeRows(
                $rows,
                $this->responsible(),
                ['importPagare' => '180.00'],
                950
            );
        });
    }

    public function testRejectsChargeDifferentFromFullGroupTotal(): void
    {
        Assert::throws(\RuntimeException::class, function (): void {
            \GroupPaymentGate::authorizeRows(
                $this->rows(),
                $this->responsible(),
                ['importPagare' => '100.00'],
                950
            );
        });
    }

    public function testRejectsMixedOrWrongGroupIdentity(): void
    {
        $rows = $this->rows();
        $rows[1]['IDPAG'] = 951;

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \GroupPaymentGate::authorizeRows(
                $rows,
                $this->responsible(),
                ['importPagare' => '200.00'],
                950
            );
        });

        $rows = $this->rows();
        $rows[1]['TIPUS_INSC'] = 'P';

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \GroupPaymentGate::authorizeRows(
                $rows,
                $this->responsible(),
                ['importPagare' => '200.00'],
                950
            );
        });
    }

    public function testRejectsExistingLegacyInvoiceRelation(): void
    {
        $rows = $this->rows();
        $rows[0]['FACTURA_RELACIONADA'] = 99123;

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \GroupPaymentGate::authorizeRows(
                $rows,
                $this->responsible(),
                ['importPagare' => '200.00'],
                950
            );
        });
    }

    public function testRejectsResponsibleWithoutFiscalIdentity(): void
    {
        $responsible = $this->responsible();
        $responsible['DNI'] = '';

        Assert::throws(\RuntimeException::class, function () use ($responsible): void {
            \GroupPaymentGate::authorizeRows(
                $this->rows(),
                $responsible,
                ['importPagare' => '200.00'],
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
                'Grup' => 'A',
                'TIPUS_INSC' => 'G',
                'NOM' => 'Anna',
                'COGNOMS' => 'Participant',
                'DNI' => '11111111A',
                'CORREU' => 'anna@example.test',
                'FACTURA_RELACIONADA' => null,
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '0.00',
                'FRACCIO' => 0,
                'FRACCIONAT' => 0,
                'pag_observacions' => '',
                'NOM_CURS' => 'Comunicacio assertiva',
            ],
            [
                'ID' => 752,
                'IDPAG' => 950,
                'ANY' => 2026,
                'MES' => '06',
                'CURS' => 'COM',
                'Grup' => 'A',
                'TIPUS_INSC' => 'G',
                'NOM' => 'Biel',
                'COGNOMS' => 'Participant',
                'DNI' => '22222222B',
                'CORREU' => 'biel@example.test',
                'FACTURA_RELACIONADA' => null,
                'A_PAGAR' => '80.00',
                'PAGAMENT' => '0.00',
                'FRACCIO' => 0,
                'FRACCIONAT' => 0,
                'pag_observacions' => '',
                'NOM_CURS' => 'Comunicacio assertiva',
            ],
        ];
    }
}
