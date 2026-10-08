<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGroupPaymentIntentServiceTest
{
    public function testStagesGroupOperationPayerParticipantsAndLinesBeforeIntent(): void
    {
        $db = TestDatabase::fresh();
        $result = $this->service()->create($db, $this->input('950000000001'));

        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation']);
        Assert::same(2, count($result['operation_line_uuids']));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());

        $operation = $db->query('SELECT * FROM commercial_operation')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('GROUP_PAYMENT', $operation['OPERATION_TYPE']);
        Assert::same('GROUP_PAYMENT', $operation['SOURCE_TYPE']);
        Assert::same('IDPAG:950|PAID_BEFORE:0', $operation['SOURCE_ID']);
        Assert::same('200.00', (string) $operation['NET_AMOUNT']);
        Assert::same('INTENT_CREATED', $operation['STATUS']);
        Assert::same($result['uuid_intent'], $operation['UUID_INTENT']);

        $snapshot = json_decode(
            (string) $db->query(
                "SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER='950000000001'"
            )->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        Assert::same($result['uuid_operation'], $snapshot['operation']['uuid']);
        Assert::same(
            $result['operation_line_uuids'][0],
            $snapshot['items'][0]['operation_line_uuid']
        );
        Assert::same(
            $result['operation_line_uuids'][1],
            $snapshot['items'][1]['operation_line_uuid']
        );
    }

    public function testRetryReusesCanonicalGroupIntent(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();

        $first = $service->create($db, $this->input('950000000011'));
        $second = $service->create($db, $this->input('950000000012'));

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same('950000000011', $second['ds_order']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testCallbackAlreadyReceivedFailsClosedUntilReconciliation(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();
        $first = $service->create($db, $this->input('950000000021'));

        (new RedsysNotificationRepository())->recordReceived(
            $db,
            $first['ds_order'],
            950,
            '200.00',
            '0000',
            true,
            ['source' => 'group-staging-test'],
            'VALIDATED'
        );

        Assert::throws(SifException::class, function () use ($db, $service): void {
            $service->create($db, $this->input('950000000022'));
        }, 409);
    }

    public function testPartialGroupSnapshotIsRejected(): void
    {
        $db = TestDatabase::fresh();
        $input = $this->input('950000000031');
        $input['snapshot']['payment']['paid_before'] = '20.00';
        $input['snapshot']['items'][0]['inscription']['PAGAMENT'] = '20.00';
        $input['expected_amount'] = '180.00';
        $input['snapshot']['payment']['amount'] = '180.00';

        Assert::throws(SifException::class, function () use ($db, $input): void {
            $this->service()->create($db, $input);
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    private function service(): RedsysGroupPaymentIntentService
    {
        return new RedsysGroupPaymentIntentService(
            new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            )
        );
    }

    private function input(string $dsOrder): array
    {
        return [
            'ds_order' => $dsOrder,
            'idpag' => 950,
            'source_type' => 'GRUP',
            'source_id' => '950',
            'expected_amount' => '200.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'created_by' => 'group-checkout-test',
            'snapshot' => $this->snapshot(),
        ];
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
            'billing' => [
                'name' => 'Responsable Grup',
                'nif' => '44444444G',
                'email' => 'resp@example.test',
                'address' => 'Carrer Grup 4',
                'cp' => '08004',
                'city' => 'Barcelona',
                'country' => 'ES',
            ],
            'payment' => [
                'idpag' => 950,
                'amount' => '200.00',
                'paid_before' => '0.00',
            ],
            'items' => [
                $this->item(1, 751, 'Anna', '11111111A', '120.00'),
                $this->item(2, 752, 'Biel', '22222222B', '80.00'),
            ],
        ];
    }

    private function item(
        int $ordinal,
        int $id,
        string $name,
        string $dni,
        string $amount
    ): array {
        return [
            'ordinal' => $ordinal,
            'inscription' => [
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
                'A_PAGAR' => $amount,
                'TOTAL' => $amount,
                'IMPORT_BASE' => $amount,
                'DESC_IMPORT' => '0.00',
                'PAGAMENT' => '0.00',
            ],
            'course' => [
                'NOM_CURS' => 'Comunicacio assertiva',
            ],
        ];
    }
}
