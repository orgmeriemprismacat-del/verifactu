<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGroupPaymentFlowTest
{
    public function testFirstGroupPaymentIssuesInvoiceAndSecondOnlyRegistersPayment(): void
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();
        $genericIntents = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $intentService = new RedsysGroupPaymentIntentService($genericIntents);
        $handler = new RedsysGroupInvoiceService(
            $notifications,
            new LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db)
        );

        $firstIntent = $intentService->create($db, [
            'ds_order' => '9500GROUP001',
            'source_type' => 'GRUP',
            'source_id' => '950',
            'expected_amount' => '50.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'created_by' => 'group-flow-test',
            'snapshot' => $this->snapshot('0.00', '0.00', '50.00'),
        ]);
        $firstSnapshot = $this->storedSnapshot($db, $firstIntent['ds_order']);
        $notifications->recordReceived(
            $db,
            $firstIntent['ds_order'],
            950,
            '50.00',
            '0000',
            true,
            ['source' => 'group-flow-test'],
            'VALIDATED'
        );

        $first = $handler->issueFromIntentSnapshot(
            $db,
            $firstIntent['ds_order'],
            $firstSnapshot
        );

        Assert::same(true, $first['ok']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same('PARTIAL', $first['payment_status']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());

        $secondIntent = $intentService->create($db, [
            'ds_order' => '9500GROUP002',
            'source_type' => 'GRUP',
            'source_id' => '950',
            'expected_amount' => '70.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'created_by' => 'group-flow-test',
            'snapshot' => $this->snapshot('50.00', '0.00', '70.00'),
        ]);
        $secondSnapshot = $this->storedSnapshot($db, $secondIntent['ds_order']);
        $notifications->recordReceived(
            $db,
            $secondIntent['ds_order'],
            950,
            '70.00',
            '0000',
            true,
            ['source' => 'group-flow-test-2'],
            'VALIDATED'
        );

        $second = $handler->issueFromIntentSnapshot(
            $db,
            $secondIntent['ds_order'],
            $secondSnapshot
        );

        Assert::same(true, $second['ok']);
        Assert::same(true, $second['payment_only']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(
            '120.00',
            (string) $db->query(
                'SELECT COALESCE(SUM(IMPORT_ASSIGNAT),0) FROM payment_allocation'
            )->fetchColumn()
        );
    }

    public function testRetryOfSamePendingGroupStateReusesIntent(): void
    {
        $db = TestDatabase::fresh();
        $generic = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $service = new RedsysGroupPaymentIntentService($generic);

        $first = $service->create($db, [
            'ds_order' => '9500GROUP011',
            'source_type' => 'GRUP',
            'source_id' => '950',
            'expected_amount' => '50.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => $this->snapshot('0.00', '0.00', '50.00'),
        ]);
        $second = $service->create($db, [
            'ds_order' => '9500GROUP012',
            'source_type' => 'GRUP',
            'source_id' => '950',
            'expected_amount' => '50.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => $this->snapshot('0.00', '0.00', '50.00'),
        ]);

        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same($first['ds_order'], $second['ds_order']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(
            2,
            (int) $db->query(
                "SELECT COUNT(*) FROM commercial_operation
                 WHERE SOURCE_TYPE IN ('GRUP','GRUP_PAYMENT')"
            )->fetchColumn()
        );
    }

    private function storedSnapshot(\PDO $db, string $dsOrder): array
    {
        $stmt = $db->prepare('SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER = ?');
        $stmt->execute([$dsOrder]);
        return json_decode((string) $stmt->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function snapshot(string $paidFirst, string $paidSecond, string $requested): array
    {
        return [
            'responsible' => [
                'NOM' => 'Responsable',
                'COGNOMS' => 'Grup',
                'DNI' => '44444444G',
                'CORREU' => 'resp@example.test',
                'ADRECA' => 'Carrer Grup 4',
                'Codi_Postal' => '08004',
                'Poblacio' => 'Barcelona',
            ],
            'items' => [
                [
                    'inscription' => $this->inscription(751, 'Anna', '11111111A', '120.00', $paidFirst, null),
                    'course' => ['NOM_CURS' => 'Comunicacio assertiva'],
                ],
                [
                    'inscription' => $this->inscription(752, 'Biel', '22222222B', '80.00', $paidSecond, '20.00'),
                    'course' => ['NOM_CURS' => 'Comunicacio assertiva'],
                ],
            ],
            'payment' => [
                'idpag' => 950,
                'amount' => $requested,
            ],
        ];
    }

    private function inscription(
        int $id,
        string $name,
        string $dni,
        string $amount,
        string $paid,
        ?string $discount
    ): array {
        $row = [
            'ID' => $id,
            'IDPAG' => 950,
            'ANY' => 2026,
            'MES' => '06',
            'CURS' => 'COM',
            'Grup' => 'A',
            'TIPUS_INSC' => 'G',
            'NOM' => $name,
            'COGNOMS' => 'Participant',
            'DNI' => $dni,
            'CORREU' => strtolower($name) . '@example.test',
            'FACTURA_RELACIONADA' => null,
            'A_PAGAR' => $amount,
            'INSC CURS' => '1',
            'PAGAMENT' => $paid,
            'FRACCIO' => 1,
            'FRACCIONAT' => 1,
            'pag_observacions' => '',
        ];
        if ($discount !== null) {
            $row['IMPORT_BASE'] = '100.00';
            $row['DESC_IMPORT'] = $discount;
            $row['DESC_ORIGEN'] = 'GRUP';
            $row['DESC_TEXT'] = 'Descompte grup';
        }
        return $row;
    }
}
