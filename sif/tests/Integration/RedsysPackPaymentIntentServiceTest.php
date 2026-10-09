<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysPackPaymentIntentServiceTest
{
    public function testStagesPackOperationPartyAndLinesBeforeIntent(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();

        $result = $service->create($db, $this->input('910000000001'));

        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation']);
        Assert::same(2, count($result['operation_line_uuids']));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());

        $operation = $db->query('SELECT * FROM commercial_operation')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PACK_PAYMENT', $operation['OPERATION_TYPE']);
        Assert::same('PACK_PAYMENT', $operation['SOURCE_TYPE']);
        Assert::same('IDPAG:910|PACK:77', $operation['SOURCE_ID']);
        Assert::same('240.00', (string) $operation['GROSS_AMOUNT']);
        Assert::same('30.00', (string) $operation['DISCOUNT_AMOUNT']);
        Assert::same('210.00', (string) $operation['NET_AMOUNT']);
        Assert::same('INTENT_CREATED', $operation['STATUS']);
        Assert::same($result['uuid_intent'], $operation['UUID_INTENT']);

        $intentSnapshot = json_decode(
            (string) $db->query(
                "SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER='910000000001'"
            )->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        Assert::same($result['uuid_operation'], $intentSnapshot['operation']['uuid']);
        Assert::same(
            $result['operation_line_uuids'][0],
            $intentSnapshot['items'][0]['operation_line_uuid']
        );
        Assert::same(
            $result['operation_line_uuids'][1],
            $intentSnapshot['items'][1]['operation_line_uuid']
        );
    }

    public function testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();

        $first = $service->create($db, $this->input('910000000011'));
        $second = $service->create($db, $this->input('910000000012'));

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same('910000000011', $second['ds_order']);
        foreach ([
            'idpag' => 910,
            'source_type' => 'PACK',
            'source_id' => '77',
            'expected_amount' => '210.00',
            'currency' => 'EUR',
            'terminal' => '1',
        ] as $field => $expected) {
            Assert::same($expected, $first[$field]);
            Assert::same($expected, $second[$field]);
        }
        Assert::same('PENDING', $second['status']);
        Assert::same(false, array_key_exists('billing', $second));
        Assert::same(false, array_key_exists('snapshot', $second));
        Assert::same($first['operation_line_uuids'], $second['operation_line_uuids']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testRetryAfterPackCallbackFailsClosedUntilReconciliation(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();
        $first = $service->create($db, $this->input('910000000021'));

        (new RedsysNotificationRepository())->recordReceived(
            $db,
            $first['ds_order'],
            910,
            '210.00',
            '0000',
            true,
            ['source' => 'pack-staging-test'],
            'VALIDATED'
        );

        Assert::throws(SifException::class, function () use ($db, $service): void {
            $service->create($db, $this->input('910000000022'));
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testConflictingPackAmountCannotReuseSameCommercialPurchase(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();
        $service->create($db, $this->input('910000000031'));

        $conflict = $this->input('910000000032');
        $conflict['expected_amount'] = '200.00';
        $conflict['snapshot']['payment']['amount'] = '200.00';

        Assert::throws(SifException::class, function () use ($db, $service, $conflict): void {
            $service->create($db, $conflict);
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    private function service(): RedsysPackPaymentIntentService
    {
        $generic = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );

        return new RedsysPackPaymentIntentService($generic);
    }

    private function input(string $dsOrder): array
    {
        return [
            'ds_order' => $dsOrder,
            'idpag' => 910,
            'source_type' => 'PACK',
            'source_id' => '77',
            'expected_amount' => '210.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'created_by' => 'pack-checkout-test',
            'snapshot' => $this->snapshot(),
        ];
    }

    private function snapshot(): array
    {
        return [
            'pack' => [
                'ID_PACK' => 77,
                'TITOL' => 'Benestar docent',
                'CODI' => 'BDOC',
            ],
            'billing' => [
                'name' => 'Maria Exemple',
                'nif' => '12345678Z',
                'email' => 'maria@example.test',
                'address' => 'Carrer Exemple 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'country' => 'ES',
            ],
            'payment' => [
                'idpag' => 910,
                'amount' => '210.00',
            ],
            'items' => [
                [
                    'ordinal' => 1,
                    'inscription' => $this->inscription(
                        501,
                        '06',
                        'ABC',
                        '120.00',
                        '0.00'
                    ),
                    'course' => ['NOM_CURS' => 'Gestio emocional'],
                ],
                [
                    'ordinal' => 2,
                    'inscription' => $this->inscription(
                        502,
                        '07',
                        'DEF',
                        '120.00',
                        '30.00'
                    ),
                    'course' => ['NOM_CURS' => 'Tutoria efectiva'],
                ],
            ],
        ];
    }

    private function inscription(
        int $id,
        string $month,
        string $course,
        string $base,
        string $discount
    ): array {
        $total = number_format((float) $base - (float) $discount, 2, '.', '');

        return [
            'ID' => $id,
            'IDPAG' => 910,
            'ANY' => 2026,
            'MES' => $month,
            'CURS' => $course,
            'TIPUS_INSC' => 'P',
            'NOM' => 'Maria',
            'COGNOMS' => 'Exemple',
            'DNI' => '12345678Z',
            'CORREU' => 'maria@example.test',
            'ADRECA' => 'Carrer Exemple 1',
            'Codi_Postal' => '08001',
            'Poblacio' => 'Barcelona',
            'A_PAGAR' => $total,
            'IMPORT_BASE' => $base,
            'DESC_IMPORT' => $discount,
            'DESC_PCT' => $discount === '0.00' ? '0.00' : '25.00',
            'TOTAL' => $total,
            'FRACCIONAT' => 0,
        ];
    }
}
