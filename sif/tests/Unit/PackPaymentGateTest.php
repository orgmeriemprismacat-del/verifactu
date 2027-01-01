<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__,3) . '/web/app/inc/PackPaymentGate.php';

final class PackPaymentGateTest
{
    public function testAuthorizesFullPackPaymentFromFrozenCommercialRows(): void
    {
        $checkout = \PackPaymentGate::authorizeRows(
            $this->rows(),
            ['importPagare' => '210.00', 'dni' => '12345678Z'],
            910
        );

        Assert::same(910, $checkout['idpag']);
        Assert::same(77, $checkout['pack_id']);
        Assert::same('210.00', $checkout['payment_amount']);
        Assert::same('210.00', $checkout['pending_amount']);
        Assert::same(false, $checkout['fraccionat']);
        Assert::same(1, $checkout['snapshot']['items'][0]['ordinal']);
        Assert::same(2, $checkout['snapshot']['items'][1]['ordinal']);
        Assert::same('120.00', $checkout['snapshot']['items'][0]['inscription']['TOTAL']);
        Assert::same('90.00', $checkout['snapshot']['items'][1]['inscription']['TOTAL']);
        Assert::same('25.00', $checkout['snapshot']['items'][1]['inscription']['DESC_PCT']);
    }

    public function testRequiresPayerDocumentMatchingPersistedPackIdentity(): void
    {
        Assert::throws(\RuntimeException::class, function (): void {
            \PackPaymentGate::authorizeRows(
                $this->rows(),
                ['importPagare' => '210.00'],
                910
            );
        });

        Assert::throws(\RuntimeException::class, function (): void {
            \PackPaymentGate::authorizeRows(
                $this->rows(),
                ['importPagare' => '210.00', 'dni' => '87654321X'],
                910
            );
        });
    }

    public function testPayerDocumentComparisonNormalizesSeparatorsAndCase(): void
    {
        $checkout = \PackPaymentGate::authorizeRows(
            $this->rows(),
            ['importPagare' => '210.00', 'dni' => '12.345.678-z'],
            910
        );

        Assert::same(910, $checkout['idpag']);
    }

    public function testRejectsPartialAmountInEcommercePackCheckout(): void
    {
        Assert::throws(\RuntimeException::class, function (): void {
            \PackPaymentGate::authorizeRows(
                $this->rows(),
                ['importPagare' => '100.00', 'dni' => '12345678Z'],
                910
            );
        });
    }

    public function testRejectsPreviouslyPaidPackForAutomaticFullInvoiceFlow(): void
    {
        $rows = $this->rows();
        $rows[0]['PAGAMENT'] = '20.00';

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \PackPaymentGate::authorizeRows(
                $rows,
                ['importPagare' => '190.00', 'dni' => '12345678Z'],
                910
            );
        });
    }

    public function testRejectsMissingCommercialOrdinal(): void
    {
        $rows = $this->rows();
        $rows[1]['OBSERVACIONS'] = str_replace(
            ' PACK_ORDINAL|2',
            '',
            $rows[1]['OBSERVACIONS']
        );

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \PackPaymentGate::authorizeRows(
                $rows,
                ['importPagare' => '210.00', 'dni' => '12345678Z'],
                910
            );
        });
    }

    public function testRejectsDifferentPackIdentifiersAcrossRows(): void
    {
        $rows = $this->rows();
        $rows[1]['OBSERVACIONS'] = str_replace('PACK|77', 'PACK|78', $rows[1]['OBSERVACIONS']);

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \PackPaymentGate::authorizeRows($rows, ['importPagare' => '210.00', 'dni' => '12345678Z'], 910);
        });
    }

    public function testRejectsDuplicateOrNonContiguousCommercialOrdinal(): void
    {
        $rows = $this->rows();
        $rows[1]['OBSERVACIONS'] = str_replace('PACK_ORDINAL|2', 'PACK_ORDINAL|1', $rows[1]['OBSERVACIONS']);

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \PackPaymentGate::authorizeRows($rows, ['importPagare' => '210.00', 'dni' => '12345678Z'], 910);
        });

        $rows = $this->rows();
        $rows[1]['OBSERVACIONS'] = str_replace('PACK_ORDINAL|2', 'PACK_ORDINAL|3', $rows[1]['OBSERVACIONS']);

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \PackPaymentGate::authorizeRows($rows, ['importPagare' => '210.00', 'dni' => '12345678Z'], 910);
        });
    }

    public function testRejectsDivergentFiscalReceiverAtCheckout(): void
    {
        $rows = $this->rows();
        $rows[1]['DNI'] = '87654321X';

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \PackPaymentGate::authorizeRows($rows, ['importPagare' => '210.00', 'dni' => '12345678Z'], 910);
        });
    }

    public function testRejectsDivergentFiscalAddressAtCheckout(): void
    {
        $rows = $this->rows();
        $rows[1]['ADRECA'] = 'Carrer Diferent 99';

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \PackPaymentGate::authorizeRows($rows, ['importPagare' => '210.00', 'dni' => '12345678Z'], 910);
        });
    }

    public function testRejectsInconsistentDiscountPercentageAndAmount(): void
    {
        $rows = $this->rows();
        $rows[1]['OBSERVACIONS'] = str_replace(
            'PACK_DISCOUNT_PCT|25.00',
            'PACK_DISCOUNT_PCT|10.00',
            $rows[1]['OBSERVACIONS']
        );

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \PackPaymentGate::authorizeRows($rows, ['importPagare' => '210.00', 'dni' => '12345678Z'], 910);
        });
    }

    public function testDerivedProportionalCheckoutSnapshot(): void
    {
        require_once dirname(__DIR__,3).'/web/app/inc/PackNormalizedCommercialSnapshot.php';
        $rows=$this->rows();$lines=[];
        foreach($rows as $i=>&$r){
            $r['A_PAGAR']='105.00';
            $lines[]=['id'=>$r['ID'],'ordinal'=>$i+1,'base_cents'=>12000,'fee_cents'=>0,'net_cents'=>10500,
                'observations_sha256'=>hash('sha256',$r['OBSERVACIONS'])];
        }unset($r);
        $derived=\PackNormalizedCommercialSnapshot::overlay($rows,910,json_encode(['pack_id'=>77,'lines'=>$lines,'transfers'=>[]]));
        $checkout=\PackPaymentGate::authorizeRows($derived,['importPagare'=>'210.00','dni'=>'12345678Z'],910);
        Assert::same('105.00',$checkout['snapshot']['items'][0]['inscription']['TOTAL']);
        Assert::same('105.00',$checkout['snapshot']['items'][1]['inscription']['TOTAL']);
        Assert::same('210.00',$checkout['payment_amount']);
        Assert::stringContainsString('PACK_TOTAL|120.00',$rows[0]['OBSERVACIONS']);
    }

    private function rows(): array
    {
        return [
            [
                'ID' => 501,
                'IDPAG' => 910,
                'ANY' => 2026,
                'MES' => '06',
                'CURS' => 'ABC',
                'NOM' => 'Maria',
                'COGNOMS' => 'Exemple',
                'DNI' => '12345678Z',
                'CORREU' => 'maria@example.test',
                'ADRECA' => 'Carrer Exemple 1',
                'Codi_Postal' => '08001',
                'Poblacio' => 'Barcelona',
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '0.00',
                'FRACCIONAT' => 0,
                'OBSERVACIONS' => 'PACK|77 PACK_ORDINAL|1 PACK_BASE|120.00 PACK_DISCOUNT|0.00 PACK_DISCOUNT_PCT|0.00 PACK_TOTAL|120.00',
                'NOM_CURS' => 'Gestio emocional',
            ],
            [
                'ID' => 502,
                'IDPAG' => 910,
                'ANY' => 2026,
                'MES' => '07',
                'CURS' => 'DEF',
                'NOM' => 'Maria',
                'COGNOMS' => 'Exemple',
                'DNI' => '12345678Z',
                'CORREU' => 'maria@example.test',
                'ADRECA' => 'Carrer Exemple 1',
                'Codi_Postal' => '08001',
                'Poblacio' => 'Barcelona',
                'A_PAGAR' => '90.00',
                'PAGAMENT' => '0.00',
                'FRACCIONAT' => 0,
                'OBSERVACIONS' => 'PACK|77 PACK_ORDINAL|2 PACK_BASE|120.00 PACK_DISCOUNT|30.00 PACK_DISCOUNT_PCT|25.00 PACK_TOTAL|90.00',
                'NOM_CURS' => 'Mindfulness a l aula',
            ],
        ];
    }
}
