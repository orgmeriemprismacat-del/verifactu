<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyUsocPriceSnapshotResolver;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Service\UsocCommercialStager;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysCoursePaymentIntentUsocTest
{
    public function testValidatedUsocCheckoutFreezesSplitAndCommercialIdentityBeforeRedsys(): void
    {
        $db = TestDatabase::fresh();
        $result = $this->service()->create($db, $this->legacyDb(), [
            'idpag' => 980,
            'requested_amount' => '75.00',
            'terminal' => '1',
            'ds_order' => '980000000001',
            'created_by' => 'usoc-web-test',
        ]);

        Assert::same('75.00', $result['amount']);
        Assert::same('25.00', $result['entity_amount']);
        Assert::same('100.00', $result['base_amount']);
        Assert::same('Alumna USOC', $result['billing']['name']);
        Assert::same('12345678Z', $result['billing']['nif']);

        $intent = $db->query(
            "SELECT SOURCE_TYPE, SOURCE_ID, EXPECTED_AMOUNT, SNAPSHOT_JSON
             FROM redsys_payment_intent
             WHERE DS_ORDER='980000000001'"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('USOC_ALUMNE', $intent['SOURCE_TYPE']);
        Assert::same('880', (string) $intent['SOURCE_ID']);
        Assert::same('75.00', number_format((float) $intent['EXPECTED_AMOUNT'], 2, '.', ''));

        $snapshot = json_decode(
            (string) $intent['SNAPSHOT_JSON'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        Assert::same('100.00', $snapshot['usoc']['base_amount']);
        Assert::same('75.00', $snapshot['usoc']['student_amount']);
        Assert::same('25.00', $snapshot['usoc']['entity_amount']);
        Assert::same($result['uuid_operation'], $snapshot['operation']['uuid']);
        Assert::same($result['uuid_operation_line'], $snapshot['operation']['line_uuid']);

        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM commercial_operation WHERE SOURCE_TYPE='USOC_ALUMNE'"
            )->fetchColumn()
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
    }

    public function testRetryReusesCanonicalUsocIntentAndOrder(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();

        $first = $service->create($db, $this->legacyDb(), [
            'idpag' => 980,
            'requested_amount' => '75.00',
            'terminal' => '1',
            'ds_order' => '980000000011',
        ]);
        $second = $service->create($db, $this->legacyDb(), [
            'idpag' => 980,
            'requested_amount' => '75.00',
            'terminal' => '1',
            'ds_order' => '980000000099',
        ]);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same($first['ds_order'], $second['ds_order']);
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
    }

    public function testBrowserCannotChangeAuthoritativeUsocStudentAmount(): void
    {
        $db = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->create($db, $this->legacyDb(), [
                'idpag' => 980,
                'requested_amount' => '70.00',
                'terminal' => '1',
                'ds_order' => '980000000021',
            ]);
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
    }

    public function testUnvalidatedOrResumedUsocCheckoutFailsClosed(): void
    {
        $db = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->create($db, $this->legacyDb('75.00', '0.00', 0), [
                'idpag' => 980,
                'requested_amount' => '75.00',
                'terminal' => '1',
                'ds_order' => '980000000031',
            ]);
        }, 409);

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->create($db, $this->legacyDb('75.00', '10.00', 1), [
                'idpag' => 980,
                'requested_amount' => '65.00',
                'terminal' => '1',
                'ds_order' => '980000000032',
            ]);
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    private function service(): RedsysCoursePaymentIntentService
    {
        return new RedsysCoursePaymentIntentService(
            new LegacyCourseSnapshotRepository(),
            new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            ),
            new RedsysDsOrderGenerator(),
            null,
            null,
            null,
            null,
            null,
            new LegacyUsocPriceSnapshotResolver(),
            new LegacyUsocInvoicePayloadBuilder(),
            new UsocCommercialStager(new UuidGenerator())
        );
    }

    private function legacyDb(
        string $studentAmount = '75.00',
        string $alreadyPaid = '0.00',
        int $validDesc = 1
    ): RedsysCourseUsocLegacySpyPdo {
        return new RedsysCourseUsocLegacySpyPdo([
            [
                'ID' => 880,
                'ANY' => 2026,
                'MES' => '06',
                'CURS' => 'COM',
                'NOM' => 'Alumna',
                'COGNOMS' => 'USOC',
                'DNI' => '12345678Z',
                'CORREU' => 'alumna@example.test',
                'ADRECA' => 'Carrer Alumna 10',
                'Codi_Postal' => '08002',
                'Poblacio' => 'Barcelona',
                'FACTURA_RELACIONADA' => null,
                'A_PAGAR' => $studentAmount,
                'INSC CURS' => '1',
                'PAGAMENT' => $alreadyPaid,
                'FRACCIONAT' => 0,
                'FRACCIO' => 0,
                'TIPUS_DESC' => 4,
                'VALID_DESC' => $validDesc,
            ],
            [
                'NOM_CURS' => 'Comunicacio assertiva',
                'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20',
                'HORES' => 12,
                'ID_PREU' => 10,
            ],
            [[
                'BASE_AMOUNT' => '100.00',
                'STUDENT_AMOUNT' => '75.00',
            ]],
        ]);
    }
}

final class RedsysCourseUsocLegacySpyPdo extends \PDO
{
    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysCourseUsocLegacySpyStatement($this);
    }

    public function nextRow(): mixed
    {
        return array_shift($this->rows) ?: false;
    }
}

final class RedsysCourseUsocLegacySpyStatement extends \PDOStatement
{
    public function __construct(private RedsysCourseUsocLegacySpyPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->db->nextRow();
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = $this->db->nextRow();

        return is_array($rows) ? $rows : [];
    }
}
