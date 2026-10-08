<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php';

final class GroupPaymentGateTest
{
    public function testAuthorizesFullGroupPaymentFromServerRows(): void
    {
        $checkout = \GroupPaymentGate::authorizeRows(
            $this->rows(),
            $this->responsible(),
            ['importPagare' => '200.00'],
            950,
            $this->pricing()
        );

        Assert::same(950, $checkout['idpag']);
        Assert::same('GRUP', $checkout['source_type']);
        Assert::same('950', $checkout['source_id']);
        Assert::same('200.00', $checkout['payment_amount']);
        Assert::same('200.00', $checkout['pending_amount']);
        Assert::same(2, count($checkout['snapshot']['items']));
        Assert::same('Responsable', $checkout['snapshot']['responsible']['NOM']);
        Assert::same(751, $checkout['snapshot']['items'][0]['inscription']['ID']);
        Assert::same('100.00', $checkout['snapshot']['items'][0]['inscription']['TOTAL']);
        Assert::same('100.00', $checkout['snapshot']['items'][1]['inscription']['TOTAL']);
        Assert::same('120.00', $checkout['snapshot']['items'][0]['inscription']['IMPORT_BASE']);
        Assert::same('20.00', $checkout['snapshot']['items'][0]['inscription']['DESC_IMPORT']);
        Assert::same('descomptes_grup', $checkout['snapshot']['pricing']['source']);
        Assert::same(33, $checkout['snapshot']['pricing']['id_preu']);
    }

    public function testRejectsBrowserAmountDifferentFromServerPendingTotal(): void
    {
        Assert::throws(\RuntimeException::class, function (): void {
            \GroupPaymentGate::authorizeRows(
                $this->rows(),
                $this->responsible(),
                ['importPagare' => '199.99'],
                950,
                $this->pricing()
            );
        });
    }

    public function testRejectsPreviouslyPaidGroupFromAutomaticInitialPaymentPath(): void
    {
        $rows = $this->rows();
        $rows[0]['PAGAMENT'] = '20.00';

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \GroupPaymentGate::authorizeRows(
                $rows,
                $this->responsible(),
                ['importPagare' => '180.00'],
                950,
                $this->pricing()
            );
        });
    }

    public function testRejectsDuplicatedParticipant(): void
    {
        $rows = $this->rows();
        $rows[1]['ID'] = $rows[0]['ID'];

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \GroupPaymentGate::authorizeRows(
                $rows,
                $this->responsible(),
                ['importPagare' => '200.00'],
                950,
                $this->pricing()
            );
        });
    }

    public function testRejectsMissingResponsibleFiscalIdentity(): void
    {
        $responsible = $this->responsible();
        $responsible['DNI'] = '';

        Assert::throws(\RuntimeException::class, function () use ($responsible): void {
            \GroupPaymentGate::authorizeRows(
                $this->rows(),
                $responsible,
                ['importPagare' => '200.00'],
                950,
                $this->pricing()
            );
        });
    }

    public function testRejectsParticipantAmountThatDoesNotMatchFrozenTier(): void
    {
        $rows = $this->rows();
        $rows[1]['A_PAGAR'] = '90.00';

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \GroupPaymentGate::authorizeRows(
                $rows,
                $this->responsible(),
                ['importPagare' => '190.00'],
                950,
                $this->pricing()
            );
        });
    }

    public function testRejectsParticipantFromDifferentPriceDefinition(): void
    {
        $rows = $this->rows();
        $rows[1]['ID_PREU'] = 34;

        Assert::throws(\RuntimeException::class, function () use ($rows): void {
            \GroupPaymentGate::authorizeRows(
                $rows,
                $this->responsible(),
                ['importPagare' => '200.00'],
                950,
                $this->pricing()
            );
        });
    }

    public function testRejectsPricingSnapshotForDifferentParticipantCount(): void
    {
        $pricing = $this->pricing();
        $pricing['participant_count'] = 3;

        Assert::throws(\RuntimeException::class, function () use ($pricing): void {
            \GroupPaymentGate::authorizeRows(
                $this->rows(),
                $this->responsible(),
                ['importPagare' => '200.00'],
                950,
                $pricing
            );
        });
    }

    private function pricing(): array
    {
        return [
            'source' => 'descomptes_grup',
            'id_preu' => 33,
            'participant_count' => 2,
            'tier_min' => 2,
            'tier_max' => 5,
            'unit_base_amount' => '120.00',
            'unit_group_amount' => '100.00',
            'group_created_from' => '2026-10-01 10:00:00',
            'group_created_to' => '2026-10-01 10:00:02',
            'base_valid_from' => '2026-09-01 00:00:00',
            'base_valid_to' => null,
            'tier_valid_from' => '2026-09-01 00:00:00',
            'tier_valid_to' => null,
            'rule_hash' => str_repeat('a', 64),
        ];
    }

    private function responsible(): array
    {
        return [
            'NOM' => 'Responsable',
            'COGNOMS' => 'Grup',
            'DNI' => '44444444G',
            'CORREU' => 'responsable@example.test',
            'ADRECA' => 'Carrer Grup 4',
            'Codi_Postal' => '08001',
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
                'MES' => '10',
                'CURS' => 'ABC',
                'NOM' => 'Anna',
                'COGNOMS' => 'Participant',
                'DNI' => '11111111H',
                'CORREU' => 'anna@example.test',
                'A_PAGAR' => '100.00',
                'PAGAMENT' => '0.00',
                'FRACCIONAT' => 0,
                'FACTURA_RELACIONADA' => null,
                'DATA_INSC' => '2026-10-01 10:00:00',
                'NOM_CURS' => 'Comunicacio assertiva',
                'ID_PREU' => 33,
            ],
            [
                'ID' => 752,
                'IDPAG' => 950,
                'ANY' => 2026,
                'MES' => '10',
                'CURS' => 'ABC',
                'NOM' => 'Biel',
                'COGNOMS' => 'Participant',
                'DNI' => '22222222J',
                'CORREU' => 'biel@example.test',
                'A_PAGAR' => '100.00',
                'PAGAMENT' => '0.00',
                'FRACCIONAT' => 0,
                'FACTURA_RELACIONADA' => null,
                'DATA_INSC' => '2026-10-01 10:00:00',
                'NOM_CURS' => 'Comunicacio assertiva',
                'ID_PREU' => 33,
            ],
        ];
    }
}
