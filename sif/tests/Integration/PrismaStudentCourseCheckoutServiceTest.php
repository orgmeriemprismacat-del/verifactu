<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\PrismaStudentDiscountPolicy;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\PrismaStudentCourseCheckoutService;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class PrismaStudentCourseCheckoutServiceTest
{
    public function testStagesValidationOperationAndIntentFromSingleAuthoritativeSnapshot(): void
    {
        $db = $this->fixture(true);
        $service = $this->service();

        $result = $service->stageAndCreateIntent(
            $db,
            $db,
            200,
            'student:canonical:12345678Z',
            $this->price(),
            [
                'ds_order' => '202600000001',
                'terminal' => '1',
                'created_by' => 'web-checkout',
                // Deliberately untrusted/conflicting fields: service must overwrite them.
                'source_type' => 'PACK',
                'source_id' => '999',
                'idpag' => 999,
                'expected_amount' => '1.00',
                'snapshot' => ['tampered' => true],
                'course_start_date' => '2026-10-01',
                'course_end_date' => '2026-10-31',
                'course_hours' => 30,
                'course_price_id' => 5,
                'enrollment_state' => '1',
            ]
        );

        Assert::same('INTENT_CREATED', $result['status']);
        Assert::same('90.00', $result['amount']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM discount_validation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn());

        $operation = $db->query('SELECT * FROM commercial_operation')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('BILLABLE', $operation['CLASSIFICATION']);
        Assert::same('ALUMNE_PRISMA_VALIDATED', $operation['CLASSIFICATION_REASON']);
        Assert::same('INTENT_CREATED', $operation['STATUS']);
        Assert::same('120.00', (string) $operation['GROSS_AMOUNT']);
        Assert::same('30.00', (string) $operation['DISCOUNT_AMOUNT']);
        Assert::same('90.00', (string) $operation['NET_AMOUNT']);
        Assert::same($result['uuid_intent'], $operation['UUID_INTENT']);

        $operationLine = $db->query('SELECT * FROM commercial_operation_line')->fetch(\PDO::FETCH_ASSOC);
        Assert::same($result['uuid_operation_line'], $operationLine['UUID_LINE']);
        Assert::same($result['uuid_operation'], $operationLine['UUID_OPERATION']);
        Assert::same('CURS', $operationLine['PRODUCT_TYPE']);
        Assert::same('90.00', (string) $operationLine['NET_AMOUNT']);
        Assert::same('PRICE-2026-10', $operationLine['PRICE_RULE_VERSION']);

        $validation = $db->query('SELECT * FROM discount_validation')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('ALUMNE_PRISMA', $validation['DISCOUNT_TYPE']);
        Assert::same('VALIDATED', $validation['STATUS']);
        Assert::same(PrismaStudentDiscountPolicy::RULE_VERSION, $validation['RULE_VERSION']);
        Assert::same('30.00', (string) $validation['RESULT_DISCOUNT_AMOUNT']);

        $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, '202600000001');
        $snapshot = json_decode((string) $intent['SNAPSHOT_JSON'], true);
        Assert::same('CURS', $intent['SOURCE_TYPE']);
        Assert::same('200', (string) $intent['SOURCE_ID']);
        Assert::same(900, (int) $intent['IDPAG']);
        Assert::same('90.00', number_format((float) $intent['EXPECTED_AMOUNT'], 2, '.', ''));
        Assert::same('ALUMNE_PRISMA', $snapshot['discount']['origin']);
        Assert::same('2026-10-01', $snapshot['course']['DATAI']);
        Assert::same('2026-10-31', $snapshot['course']['DATAF']);
        Assert::same('30', (string) $snapshot['course']['HORES']);
        Assert::same('5', (string) $snapshot['course']['ID_PREU']);
        Assert::same('1', $snapshot['inscription']['INSC CURS']);
        Assert::same(false, trim((string) $snapshot['discount']['validation_uuid']) === '');
        Assert::same(200, (int) $snapshot['inscription']['ID']);
        Assert::same($result['uuid_operation'], $snapshot['operation']['uuid']);
        Assert::same($result['uuid_operation_line'], $snapshot['operation']['line_uuid']);
    }

    public function testEquivalentRetryReusesOperationValidationAndIntent(): void
    {
        $db = $this->fixture(true);
        $service = $this->service();
        $request = [
            'ds_order' => '202600000002',
            'terminal' => '1',
            'created_by' => 'web-checkout',
            'course_start_date' => '2026-10-01',
        ];

        $first = $service->stageAndCreateIntent(
            $db, $db, 200, 'student:canonical:12345678Z', $this->price(), $request
        );
        $extended = $request + [
            'course_end_date' => '2026-10-31',
            'course_hours' => 30,
            'course_price_id' => 5,
            'enrollment_state' => '1',
        ];
        $second = $service->stageAndCreateIntent(
            $db, $db, 200, 'student:canonical:12345678Z', $this->price(), $extended
        );

        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same($first['uuid_operation_line'], $second['uuid_operation_line']);
        Assert::same($first['uuid_validation'], $second['uuid_validation']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM discount_validation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn());
        $priorSnapshot = json_decode((string) $db->query(
            "SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER = '202600000002'"
        )->fetchColumn(), true);
        Assert::same(false, array_key_exists('DATAF', $priorSnapshot['course']));
        Assert::same(false, array_key_exists('HORES', $priorSnapshot['course']));
        Assert::same(false, array_key_exists('ID_PREU', $priorSnapshot['course']));
        Assert::same(false, array_key_exists('INSC CURS', $priorSnapshot['inscription']));
    }

    public function testEquivalentReplayRetainsNewFrozenAcademicEdition(): void
    {
        $db = $this->fixture(true);
        $service = $this->service();
        $request = [
            'ds_order' => '202600000011',
            'terminal' => '1',
            'created_by' => 'web-checkout',
            'course_start_date' => '2026-10-01',
            'course_end_date' => '2026-10-31',
            'course_hours' => '30',
            'course_price_id' => '5',
            'enrollment_state' => '1',
        ];

        $first = $service->stageAndCreateIntent(
            $db, $db, 200, 'student:canonical:12345678Z', $this->price(), $request
        );
        $same = $service->stageAndCreateIntent(
            $db, $db, 200, 'student:canonical:12345678Z', $this->price(), $request
        );
        Assert::same($first['uuid_intent'], $same['uuid_intent']);
        Assert::same($first['uuid_operation'], $same['uuid_operation']);
        Assert::same(true, $same['idempotency_reused']);

        // A changed date is NOT permission to rewrite a signed bank intent.
        // The existing snapshot must remain exactly as originally staged.
        $conflicting = $request;
        $conflicting['course_end_date'] = '2026-11-01';
        Assert::throws(SifException::class, function () use ($db, $service, $conflicting): void {
            $service->stageAndCreateIntent(
                $db, $db, 200, 'student:canonical:12345678Z',
                $this->price(), $conflicting
            );
        }, 409);
        $stored = json_decode((string) $db->query(
            "SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER = '202600000011'"
        )->fetchColumn(), true);
        Assert::same('2026-10-01', $stored['course']['DATAI']);
        Assert::same('2026-10-31', $stored['course']['DATAF']);
        Assert::same('30', $stored['course']['HORES']);
        Assert::same('5', $stored['course']['ID_PREU']);
        Assert::same('1', $stored['inscription']['INSC CURS']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testRetryWithAnotherDsOrderCannotReplaceLinkedIntent(): void
    {
        $db = $this->fixture(true);
        $service = $this->service();

        $service->stageAndCreateIntent(
            $db,
            $db,
            200,
            'student:canonical:12345678Z',
            $this->price(),
            ['ds_order' => '202600000003', 'terminal' => '1', 'created_by' => 'web-checkout']
        );

        $price = $this->price();
        Assert::throws(SifException::class, static function () use ($db, $service, $price): void {
            $service->stageAndCreateIntent(
                $db,
                $db,
                200,
                'student:canonical:12345678Z',
                $price,
                ['ds_order' => '202600000004', 'terminal' => '1', 'created_by' => 'web-checkout']
            );
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same('202600000003', (string) $db->query('SELECT DS_ORDER FROM redsys_payment_intent')->fetchColumn());
    }

    public function testRetryRejectsChangedParticipantSnapshot(): void
    {
        $db = $this->fixture(true);
        $service = $this->service();
        $request = [
            'ds_order' => '202600000005',
            'terminal' => '1',
            'created_by' => 'web-checkout',
        ];

        $service->stageAndCreateIntent(
            $db,
            $db,
            200,
            'student:canonical:12345678Z',
            $this->price(),
            $request
        );

        $db->exec("UPDATE inscripcions SET NOM = 'Nom Alterat' WHERE ID = 200");

        Assert::throws(SifException::class, function () use ($db, $service, $request): void {
            $service->stageAndCreateIntent(
                $db,
                $db,
                200,
                'student:canonical:12345678Z',
                $this->price(),
                $request
            );
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
        Assert::same(
            'Maria Exemple',
            (string) $db->query('SELECT NOM_RAO FROM commercial_operation_party LIMIT 1')->fetchColumn()
        );
    }

    public function testRetryRejectsChangedCanonicalParticipantKey(): void
    {
        $db = $this->fixture(true);
        $service = $this->service();
        $request = [
            'ds_order' => '202600000006',
            'terminal' => '1',
            'created_by' => 'web-checkout',
        ];

        $service->stageAndCreateIntent(
            $db,
            $db,
            200,
            'student:canonical:12345678Z',
            $this->price(),
            $request
        );

        Assert::throws(SifException::class, function () use ($db, $service, $request): void {
            $service->stageAndCreateIntent(
                $db,
                $db,
                200,
                'student:canonical:OTHER',
                $this->price(),
                $request
            );
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
    }

    public function testIneligibleEnrollmentCreatesNoCommercialState(): void
    {
        $db = $this->fixture(false);
        $service = $this->service();

        $price = $this->price();
        Assert::throws(SifException::class, static function () use ($db, $service, $price): void {
            $service->stageAndCreateIntent(
                $db,
                $db,
                200,
                'student:canonical:12345678Z',
                $price,
                ['ds_order' => '202600000007', 'terminal' => '1']
            );
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM discount_validation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn());
    }


    public function testCurrentEnrollmentCannotSelfAccreditEvenWhenGenerated(): void
    {
        $db = $this->fixture(false);
        $db->exec('UPDATE inscripcions SET GENERAT = 1 WHERE ID = 200');
        $service = $this->service();
        $price = $this->price();

        Assert::throws(SifException::class, static function () use ($db, $service, $price): void {
            $service->stageAndCreateIntent(
                $db,
                $db,
                200,
                'student:canonical:12345678Z',
                $price,
                ['ds_order' => '202600000008', 'terminal' => '1']
            );
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
    }

    public function testHistoryAfterEnrollmentTimestampCannotAccreditRetroactively(): void
    {
        $db = $this->fixture(false);
        $db->exec(
            "INSERT INTO inscripcions
             (ID, IDPAG, ANY, MES, CURS, DATA_INSC, NOM, COGNOMS, DNI, A_PAGAR, PAGAMENT, GENERAT, `INSC CURS`)
             VALUES
             (300, 901, 2026, '11', 'FUTURE', '2026-10-01 10:00:00', 'Maria', 'Exemple',
              '12345678Z', 120.00, 120.00, 0, '1')"
        );
        $service = $this->service();
        $price = $this->price();

        Assert::throws(SifException::class, static function () use ($db, $service, $price): void {
            $service->stageAndCreateIntent(
                $db,
                $db,
                200,
                'student:canonical:12345678Z',
                $price,
                ['ds_order' => '202600000009', 'terminal' => '1']
            );
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
    }

    public function testTrustedPriceMustMatchRealEnrollmentNet(): void
    {
        $db = $this->fixture(true);
        $service = $this->service();
        $price = $this->price();
        $price['net_amount'] = '89.00';
        $price['discount_amount'] = '31.00';

        Assert::throws(SifException::class, static function () use ($db, $service, $price): void {
            $service->stageAndCreateIntent(
                $db,
                $db,
                200,
                'student:canonical:12345678Z',
                $price,
                ['ds_order' => '202600000010', 'terminal' => '1']
            );
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn());
    }

    private function service(): PrismaStudentCourseCheckoutService
    {
        return new PrismaStudentCourseCheckoutService(
            new LegacyPrismaStudentHistoryRepository(),
            new PrismaStudentDiscountPolicy(),
            new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator()),
            new UuidGenerator()
        );
    }

    public function testGiftHistoryOnlyCountsUniqueReconciledEnrollment(): void
    {
        $db = $this->fixture(false);
        $db->exec("INSERT INTO inscripcions
            (ID, IDPAG, ANY, MES, CURS, DATA_INSC, NOM, COGNOMS, DNI, A_PAGAR,
             OBSERVACIONS, pag_observacions, FACTURA_RELACIONADA)
            VALUES
            (101, 701, 2025, '09', 'OLD', '2025-08-20 10:00:00', 'Maria', 'Exemple', '12345678Z', 0, 'CURS REGAL', 'PENDING', 987),
            (102, 702, 2025, '09', 'OLD', '2025-08-20 10:00:00', 'Maria', 'Exemple', '12345678Z', 0, 'CURS REGAL', 'USED', 987),
            (103, 703, 2025, '09', 'OLD', '2025-08-20 10:00:00', 'Maria', 'Exemple', '12345678Z', 0, 'CURS REGAL', 'DUPLICATE', 987),
            (104, 704, 2025, '09', 'OLD', '2025-08-20 10:00:00', 'Maria', 'Exemple', '12345678Z', 0, 'CURS REGAL', 'WRONG-FACT', 987)");
        $db->exec("INSERT INTO regal (CODI, USAT, FACT_REL) VALUES
            ('PENDING', NULL, 987), ('USED', 102, 987), ('DUPLICATE', 103, 987),
            ('DUPLICATE', NULL, 987), ('WRONG-FACT', 104, 999)");
        // Typed gifts remain classified even if the free-text observation is absent.
        $db->exec("UPDATE inscripcions SET TIPUS_INSC = 'R', OBSERVACIONS = NULL WHERE ID IN (101, 102)");
        $repository = new \Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository();
        $rows = $repository->findByDocument($db, '12345678Z', 200, '2026-09-30 10:00:00');
        Assert::same([102], array_map(static fn (array $row): int => (int) $row['ID'], $rows));
    }

    private function fixture(bool $withEligibleHistory): \PDO
    {
        $db = TestDatabase::fresh();
        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT PRIMARY KEY,
                IDPAG INT NULL,
                ANY INT NOT NULL,
                MES CHAR(2) NOT NULL,
                CURS VARCHAR(20) NOT NULL,
                DATA_INSC DATETIME NOT NULL,
                NOM VARCHAR(80) NOT NULL,
                COGNOMS VARCHAR(80) NOT NULL,
                DNI VARCHAR(20) NOT NULL,
                A_PAGAR DECIMAL(12,2) NOT NULL,
                PAGAMENT DECIMAL(12,2) NOT NULL DEFAULT 0,
                TIPUS_INSC VARCHAR(1) NOT NULL DEFAULT "I",
                OBSERVACIONS VARCHAR(255) NULL,
                pag_observacions VARCHAR(255) NULL,
                GENERAT TINYINT NOT NULL DEFAULT 0,
                FACTURA_RELACIONADA BIGINT NULL,
                `INSC CURS` VARCHAR(4) NOT NULL DEFAULT "1"
            )'
        );
        $db->exec('CREATE TEMPORARY TABLE regal (CODI VARCHAR(255), USAT INT NULL, FACT_REL BIGINT NULL)');

        $db->exec(
            "INSERT INTO inscripcions
             (ID, IDPAG, ANY, MES, CURS, DATA_INSC, NOM, COGNOMS, DNI, A_PAGAR, PAGAMENT, GENERAT, `INSC CURS`)
             VALUES
             (200, 900, 2026, '10', 'ABC', '2026-09-30 10:00:00', 'Maria', 'Exemple', '12345678Z', 90.00, 0.00, 0, '1')"
        );

        if ($withEligibleHistory) {
            $db->exec(
                "INSERT INTO inscripcions
                 (ID, IDPAG, ANY, MES, CURS, DATA_INSC, NOM, COGNOMS, DNI, A_PAGAR, PAGAMENT, GENERAT, `INSC CURS`)
                 VALUES
                 (100, 700, 2025, '09', 'OLD', '2025-08-20 10:00:00', 'Maria', 'Exemple', '12345678Z', 120.00, 120.00, 0, '1')"
            );
        }

        return $db;
    }

    private function price(): array
    {
        return [
            'gross_amount' => '120.00',
            'discount_amount' => '30.00',
            'net_amount' => '90.00',
            'course_title' => 'Curs de prova',
            'price_rule_version' => 'PRICE-2026-10',
            'tax_snapshot' => ['regime' => 'EXEMPT', 'tax' => '0.00'],
        ];
    }
}
