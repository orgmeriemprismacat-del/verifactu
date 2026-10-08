<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGroupCommercialFlowTest
{
    public function testStagedGroupIntentMaterialisesAllCommercialLinesIntoInvoice(): void
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();

        $intent = (new RedsysGroupPaymentIntentService(
            new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            )
        ))->create($db, [
            'ds_order' => '9500GROUP01',
            'idpag' => 950,
            'source_type' => 'GRUP',
            'source_id' => '950',
            'expected_amount' => '200.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'created_by' => 'group-commercial-flow-test',
            'snapshot' => $this->snapshot(),
        ]);

        $storedSnapshot = json_decode(
            (string) $db->query(
                "SELECT SNAPSHOT_JSON
                 FROM redsys_payment_intent
                 WHERE DS_ORDER='9500GROUP01'"
            )->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        Assert::same($intent['uuid_operation'], $storedSnapshot['operation']['uuid']);
        Assert::same(
            $intent['operation_line_uuids'][0],
            $storedSnapshot['items'][0]['operation_line_uuid']
        );
        Assert::same(
            $intent['operation_line_uuids'][1],
            $storedSnapshot['items'][1]['operation_line_uuid']
        );

        $notifications->recordReceived(
            $db,
            '9500GROUP01',
            950,
            '200.00',
            '0000',
            true,
            [
                'source' => 'group-commercial-flow-test',
                'currency_code' => '978',
                'terminal' => '1',
                'signature_version' => 'HMAC_SHA256_V1',
                'payload_hash' => str_repeat('c', 64),
            ],
            'VALIDATED'
        );

        $service = new RedsysGroupInvoiceService(
            $notifications,
            new LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db)
        );

        $legacyDb = new RedsysGroupCommercialNoAccessPdo();
        $result = $service->issueFromValidatedNotification(
            $db,
            $legacyDb,
            '9500GROUP01'
        );

        Assert::same(true, $result['ok']);
        Assert::same(false, $result['idempotency_reused']);
        Assert::same([], $legacyDb->preparedSql);
        Assert::same('PAID', $result['legacy_sync']['estat_cobrament']);
        Assert::same(3, count($result['legacy_sync']['relations']));
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM factura'
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM factura_linia'
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM operation_line_invoice_link'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());

        $operation = $db->query(
            'SELECT UUID_OPERATION, UUID_INTENT, UUID_FACTURA
             FROM commercial_operation'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same($intent['uuid_operation'], $operation['UUID_OPERATION']);
        Assert::same($intent['uuid_intent'], $operation['UUID_INTENT']);
        Assert::same($result['uuid_factura'], $operation['UUID_FACTURA']);

        $links = $db->query(
            'SELECT col.ORDRE, col.NET_AMOUNT, fl.TOTAL
             FROM operation_line_invoice_link oil
             INNER JOIN commercial_operation_line col
                ON col.UUID_LINE = oil.UUID_LINE
             INNER JOIN factura_linia fl
                ON fl.ID = oil.FACTURA_LINE_ID
             ORDER BY col.ORDRE'
        )->fetchAll(\PDO::FETCH_ASSOC);

        Assert::same(2, count($links));
        Assert::same('120.00', (string) $links[0]['NET_AMOUNT']);
        Assert::same('120.00', (string) $links[0]['TOTAL']);
        Assert::same('80.00', (string) $links[1]['NET_AMOUNT']);
        Assert::same('80.00', (string) $links[1]['TOTAL']);
    }

    private function snapshot(): array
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
            'payment' => [
                'idpag' => 950,
                'amount' => '200.00',
            ],
            'items' => [
                [
                    'ordinal' => 1,
                    'inscription' => $this->inscription(
                        751,
                        'Anna',
                        'Participant',
                        '11111111A',
                        '120.00'
                    ),
                    'course' => ['NOM_CURS' => 'Comunicacio assertiva'],
                ],
                [
                    'ordinal' => 2,
                    'inscription' => array_replace(
                        $this->inscription(
                            752,
                            'Biel',
                            'Participant',
                            '22222222B',
                            '80.00'
                        ),
                        [
                            'IMPORT_BASE' => '100.00',
                            'DESC_IMPORT' => '20.00',
                            'DESC_ORIGEN' => 'GRUP',
                        ]
                    ),
                    'course' => ['NOM_CURS' => 'Comunicacio assertiva'],
                ],
            ],
        ];
    }

    private function inscription(
        int $id,
        string $name,
        string $surname,
        string $dni,
        string $amount
    ): array {
        return [
            'ID' => $id,
            'IDPAG' => 950,
            'ANY' => 2026,
            'MES' => '06',
            'CURS' => 'COM',
            'Grup' => 'A',
            'TIPUS_INSC' => 'G',
            'NOM' => $name,
            'COGNOMS' => $surname,
            'DNI' => $dni,
            'CORREU' => strtolower($name) . '@example.test',
            'FACTURA_RELACIONADA' => null,
            'A_PAGAR' => $amount,
            'PAGAMENT' => '0.00',
            'INSC CURS' => '1',
            'FRACCIO' => 0,
            'FRACCIONAT' => 0,
        ];
    }
}


final class RedsysGroupCommercialNoAccessPdo extends \PDO
{
    public array $preparedSql = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->preparedSql[] = $query;
        throw new \RuntimeException(
            'Persisted group intent path must not reload the legacy snapshot'
        );
    }
}
