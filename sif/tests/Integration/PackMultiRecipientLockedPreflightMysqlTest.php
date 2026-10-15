<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackMultiRecipientLockedCoverageRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Dedicated destructive fixture only in local sif_test*. NEVER on hosting.
 * This test proves that the old single-PAYER stage cannot be reinterpreted
 * as a separately confirmed multi-recipient fiscal operation.
 */
final class PackMultiRecipientLockedPreflightMysqlTest
{
    public function testOldSinglePayerPackCannotMasqueradeAsMultiRecipient(): void
    {
        $db = TestDatabase::fresh();
        $old = [
            'SIF_ENV' => getenv('SIF_ENV'),
            'SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED' =>
                getenv('SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED'),
            'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED' =>
                getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED'),
            'SIF_SHARED_RECEIPT_ATOMIC_ENABLED' =>
                getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED'),
        ];
        try {
            putenv('SIF_ENV=test');
            putenv('SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED=1');
            putenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=0');
            putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=0');

            $service = new RedsysPackPaymentIntentService(new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(), new UuidGenerator()
            ));
            $input = $this->input();
            $intent = $service->create($db, $input);
            (new RedsysNotificationRepository())->recordReceived(
                $db, $intent['ds_order'], 910, '210.00',
                '0000', true, ['source' => 'mysql-multi-preflight-test'], 'VALIDATED'
            );
            $reader = new PackMultiRecipientLockedCoverageRepository();
            $db->beginTransaction();
            try {
                Assert::throws(
                    SifException::class,
                    fn () => $reader->planLocked(
                        $db, $intent['uuid_operation'], $intent['ds_order']
                    ),
                    409
                );
            } finally {
                if ($db->inTransaction()) $db->rollBack();
            }

            foreach (['factura', 'factura_registres', 'payment_transaction',
                'payment_allocation', 'enrollment_fund_movement', 'fiscal_queue'] as $table) {
                Assert::same(0, (int) $db->query(
                    'SELECT COUNT(*) FROM ' . $table
                )->fetchColumn());
            }
        } finally {
            foreach ($old as $key => $value) {
                $value === false ? putenv($key) : putenv($key . '=' . $value);
            }
        }
    }

    private function input(): array
    {
        $items = [];
        foreach ([
            [501, 'ABC', '06', 'Gestio emocional', '120.00', '0.00', '120.00'],
            [502, 'DEF', '07', 'Tutoria efectiva', '120.00', '30.00', '90.00'],
        ] as [$id, $code, $month, $title, $base, $discount, $total]) {
            $items[] = [
                'ordinal' => count($items) + 1,
                'inscription' => [
                    'ID' => $id, 'IDPAG' => 910, 'ANY' => 2026, 'MES' => $month,
                    'CURS' => $code, 'TIPUS_INSC' => 'P',
                    'NOM' => 'Maria', 'COGNOMS' => 'Exemple',
                    'DNI' => '12345678Z', 'CORREU' => 'maria@example.test',
                    'ADRECA' => 'Carrer Exemple 1', 'Codi_Postal' => '08001',
                    'Poblacio' => 'Barcelona', 'A_PAGAR' => $total,
                    'IMPORT_BASE' => $base, 'DESC_IMPORT' => $discount,
                    'DESC_PCT' => $discount === '0.00' ? '0.00' : '25.00',
                    'TOTAL' => $total, 'FRACCIONAT' => 0,
                ],
                'course' => ['NOM_CURS' => $title],
            ];
        }
        return [
            'ds_order' => '940000000061',
            'idpag' => 910,
            'source_type' => 'PACK',
            'source_id' => '77',
            'expected_amount' => '210.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'created_by' => 'uc015-multi-preflight-test',
            'snapshot' => [
                'pack' => ['ID_PACK' => 77, 'TITOL' => 'Benestar docent', 'CODI' => 'BDOC'],
                'billing' => [
                    'name' => 'Maria Exemple', 'nif' => '12345678Z',
                    'email' => 'maria@example.test',
                    'address' => 'Carrer Exemple 1', 'cp' => '08001',
                    'city' => 'Barcelona', 'country' => 'ES',
                ],
                'payment' => ['idpag' => 910, 'amount' => '210.00'],
                'items' => $items,
            ],
        ];
    }
}
