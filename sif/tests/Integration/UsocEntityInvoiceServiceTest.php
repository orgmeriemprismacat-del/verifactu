<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Repository\UsocStudentInvoiceLinkRepository;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\UsocEntityInvoiceService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;
use Prisma\Sif\Tests\Support\Fixtures;

final class UsocEntityInvoiceServiceTest
{
    public function testIssuesPendingEntityInvoiceFromExplicitBillingInput(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = \Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create($sifDb);
        $service = $this->service($sifDb);
        $studentInvoice = $this->seedStudentInvoice($sifDb);
        $input = $this->entityInput();
        $input['student_invoice_uuid'] = $studentInvoice['uuid_factura'];

        $first = $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);
        $second = $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);

        Assert::same(true, $first['ok']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(false, $first['payment_registered']);
        Assert::same($studentInvoice['uuid_factura'], $first['student_invoice_uuid']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM usoc_financing_case')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());

        $operation = $sifDb->query(
            "SELECT SOURCE_TYPE, SOURCE_ID, UUID_FACTURA
             FROM commercial_operation
             WHERE SOURCE_TYPE='USOC_ENTITAT'"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('USOC_ENTITAT', $operation['SOURCE_TYPE']);
        Assert::same(
            'ID_INSC:880|IDPAG:980|FACT_ALUMNE:' . $studentInvoice['uuid_factura'],
            $operation['SOURCE_ID']
        );
        Assert::same($first['uuid_factura'], $operation['UUID_FACTURA']);

        $invoice = $sifDb->query("SELECT IDEMPOTENCY_KEY, TOTAL, ESTAT_COBRAMENT, SOURCE_CHANNEL FROM factura WHERE IDEMPOTENCY_KEY LIKE 'INTRANET|USOC_ENTITAT|%'")
            ->fetch(\PDO::FETCH_ASSOC);
        $relation = $sifDb->query("SELECT SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, VISIBLE_ALUMNE FROM fact_rels WHERE RELATION_TYPE = 'USOC_ENTITY'")
            ->fetch(\PDO::FETCH_ASSOC);

        Assert::same(
            'INTRANET|USOC_ENTITAT|ID_INSC:880|FACT_ALUMNE:' . $studentInvoice['uuid_factura'],
            $invoice['IDEMPOTENCY_KEY']
        );
        Assert::same('90.00', $invoice['TOTAL']);
        Assert::same('PENDING', $invoice['ESTAT_COBRAMENT']);
        Assert::same('INTRANET', $invoice['SOURCE_CHANNEL']);
        Assert::same('INSCRIPCIO', $relation['SOURCE_TYPE']);
        Assert::same(880, (int) $relation['SOURCE_ID']);
        Assert::same('USOC_ENTITY', $relation['RELATION_TYPE']);
        Assert::same(0, (int) $relation['VISIBLE_ALUMNE']);
        $case = $sifDb->query('SELECT ID_INSC, IDPAG, UUID_STUDENT_INVOICE, UUID_ENTITY_INVOICE, STATUS FROM usoc_financing_case')->fetch(\PDO::FETCH_ASSOC);
        Assert::same(880, (int) $case['ID_INSC']);
        Assert::same(980, (int) $case['IDPAG']);
        Assert::same($studentInvoice['uuid_factura'], $case['UUID_STUDENT_INVOICE']);
        Assert::same($first['uuid_factura'], $case['UUID_ENTITY_INVOICE']);
        Assert::same('ENTITY_INVOICED', $case['STATUS']);
    }

    public function testEntityInvoiceRetryPreservesPartialPaymentState(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = \Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create($sifDb);
        $service = $this->service($sifDb);
        $studentInvoice = $this->seedStudentInvoice($sifDb);
        $input = $this->entityInput();
        $input['student_invoice_uuid'] = $studentInvoice['uuid_factura'];

        $issued = $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);
        $sifDb->prepare(
            "UPDATE usoc_financing_case SET ENTITY_PAYMENT_STATUS = 'PARTIAL',
             STATUS = 'ENTITY_PARTIAL' WHERE ID_INSC = 880 AND IDPAG = 980"
        )->execute();

        $retry = $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);

        Assert::same(true, $retry['idempotency_reused']);
        Assert::same($issued['uuid_factura'], $retry['uuid_factura']);
        $case = $sifDb->query(
            'SELECT UUID_ENTITY_INVOICE, ENTITY_PAYMENT_STATUS, STATUS
             FROM usoc_financing_case WHERE ID_INSC = 880 AND IDPAG = 980'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same($issued['uuid_factura'], $case['UUID_ENTITY_INVOICE']);
        Assert::same('PARTIAL', $case['ENTITY_PAYMENT_STATUS']);
        Assert::same('ENTITY_PARTIAL', $case['STATUS']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM usoc_financing_case')->fetchColumn());

        // A fully paid case must also survive a duplicate invoice request.
        $sifDb->prepare(
            "UPDATE usoc_financing_case SET ENTITY_PAYMENT_STATUS = 'PAID',
             STATUS = 'FINANCING_RECONCILED' WHERE ID_INSC = 880 AND IDPAG = 980"
        )->execute();
        $paidRetry = $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);
        Assert::same(true, $paidRetry['idempotency_reused']);
        $paidCase = $sifDb->query(
            'SELECT ENTITY_PAYMENT_STATUS, STATUS FROM usoc_financing_case
             WHERE ID_INSC = 880 AND IDPAG = 980'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PAID', $paidCase['ENTITY_PAYMENT_STATUS']);
        Assert::same('FINANCING_RECONCILED', $paidCase['STATUS']);

        // Fail-closed manual review must not be cleared by invoice retry.
        $sifDb->prepare(
            "UPDATE usoc_financing_case SET STATUS = 'REVIEW_REQUIRED'
             WHERE ID_INSC = 880 AND IDPAG = 980"
        )->execute();
        $reviewRetry = $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);
        Assert::same(true, $reviewRetry['idempotency_reused']);
        $reviewCase = $sifDb->query(
            'SELECT ENTITY_PAYMENT_STATUS, STATUS FROM usoc_financing_case
             WHERE ID_INSC = 880 AND IDPAG = 980'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PAID', $reviewCase['ENTITY_PAYMENT_STATUS']);
        Assert::same('REVIEW_REQUIRED', $reviewCase['STATUS']);
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testRejectsSameIdempotencyKeyWithDifferentEntityAmount(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = \Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create($sifDb);
        $service = $this->service($sifDb);
        $studentInvoice = $this->seedStudentInvoice($sifDb);
        $input = $this->entityInput();
        $input['student_invoice_uuid'] = $studentInvoice['uuid_factura'];

        $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);

        $changed = $input;
        $changed['amount'] = '24.00';

        $exception = Assert::throws(SifException::class, function () use ($sifDb, $legacyDb, $service, $changed): void {
            $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $changed);
        }, 409);

        Assert::same('USOC financing case amount mismatch', $exception->getMessage());
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testFailedCaseBindingRollsBackEntityInvoiceAndRetryIssuesOnlyOnce(): void
    {
        $sifDb=TestDatabase::fresh();
        $web=\Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create($sifDb);
        $student=$this->seedStudentInvoice($sifDb); $input=$this->entityInput();
        $input['student_invoice_uuid']=$student['uuid_factura']; $service=$this->service($sifDb);
        $sifDb->exec("CREATE TRIGGER fail_usoc_entity_case BEFORE UPDATE ON usoc_financing_case FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic post-invoice case outage'");
        try {
            Assert::throws(\PDOException::class,fn()=> $service->issueEntityFromExplicitInput($sifDb,$web,$input));
        } finally { $sifDb->exec('DROP TRIGGER fail_usoc_entity_case'); }
        $uuid=$sifDb->query("SELECT UUID_FACTURA FROM factura WHERE IDEMPOTENCY_KEY LIKE 'INTRANET|USOC_ENTITAT|%'")->fetchColumn();
        Assert::same(false,$uuid);
        Assert::same(null,$sifDb->query('SELECT UUID_ENTITY_INVOICE FROM usoc_financing_case')->fetchColumn());
        Assert::same(1,(int)$sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        $issued=$service->issueEntityFromExplicitInput($sifDb,$web,$input);
        Assert::same(false,$issued['idempotency_reused']);
        $uuid=$issued['uuid_factura'];
        $changed=$input; $changed['billing']['nif']='G99999999';
        Assert::throws(SifException::class,fn()=> $service->issueEntityFromExplicitInput($sifDb,$web,$changed),409);
        Assert::same($uuid,$sifDb->query('SELECT UUID_ENTITY_INVOICE FROM usoc_financing_case')->fetchColumn());
        $recovered=$service->issueEntityFromExplicitInput($sifDb,$web,$input);
        Assert::same(true,$recovered['idempotency_reused']); Assert::same($uuid,$recovered['uuid_factura']);
        Assert::same($uuid,$recovered['usoc_case']['UUID_ENTITY_INVOICE']);
        Assert::same('ENTITY_INVOICED',$recovered['usoc_case']['STATUS']);
        Assert::same(2,(int)$sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0,(int)$sifDb->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testRequiresPersistedUsocCaseBeforeEntityInvoice(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new UsocEntityLegacySpyPdo([]);
        $service = $this->service($sifDb);

        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'REDSYS|USOC_ALUMNE|IDPAG:980|ORDER:NOCASE',
            'source_channel' => 'REDSYS',
            'totals' => [
                'import_base' => '10.00',
                'taxable_base' => '10.00',
                'total' => '10.00',
            ],
            'lines' => [[
                'unit_price' => '10.00',
                'base' => '10.00',
                'import_base' => '10.00',
                'taxable_base' => '10.00',
                'total' => '10.00',
            ]],
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 880,
                'idpag' => 980,
                'ds_order' => 'NOCASE',
                'visible_alumne' => 1,
            ]],
        ]);
        $studentInvoice = IssueInvoiceTest::serviceFor($sifDb)->issueInvoice($payload);

        $input = $this->entityInput();
        $input['student_invoice_uuid'] = $studentInvoice['uuid_factura'];

        $exception = Assert::throws(SifException::class, function () use ($sifDb, $legacyDb, $service, $input): void {
            $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);
        }, 409);

        Assert::same('USOC financing case is required before entity invoice', $exception->getMessage());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same([], $legacyDb->preparedSql);
    }

    public function testRejectsEntityAmountMismatchBeforeIssuingInvoice(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new UsocEntityLegacySpyPdo([]);
        $service = $this->service($sifDb);
        $studentInvoice = $this->seedStudentInvoice($sifDb);

        $input = $this->entityInput();
        $input['student_invoice_uuid'] = $studentInvoice['uuid_factura'];
        $input['amount'] = '24.00';

        $exception = Assert::throws(SifException::class, function () use ($sifDb, $legacyDb, $service, $input): void {
            $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);
        }, 409);

        Assert::same('USOC financing case amount mismatch', $exception->getMessage());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same([], $legacyDb->preparedSql);
    }

    public function testRejectsSameIdempotencyKeyWithDifferentEntityRecipient(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = \Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create($sifDb);
        $service = $this->service($sifDb);
        $studentInvoice = $this->seedStudentInvoice($sifDb);
        $input = $this->entityInput();
        $input['student_invoice_uuid'] = $studentInvoice['uuid_factura'];

        $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);

        $changed = $input;
        $changed['billing']['nif'] = 'G99999999';

        $exception = Assert::throws(SifException::class, function () use ($sifDb, $legacyDb, $service, $changed): void {
            $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $changed);
        }, 409);

        Assert::same('Idempotency key already exists with different payload', $exception->getMessage());
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testRequiresExplicitEntityBillingBeforeLoadingLegacy(): void
    {
        $legacyDb = new UsocEntityLegacySpyPdo([]);
        $input = $this->entityInput();
        unset($input['billing']);

        Assert::throws(SifException::class, function () use ($legacyDb, $input): void {
            $sifDb = TestDatabase::fresh();
            $this->service($sifDb)->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);
        }, 422);

        Assert::same([], $legacyDb->preparedSql);
    }

    public function testRequiresStudentInvoiceUuidBeforeLoadingLegacy(): void
    {
        $legacyDb = new UsocEntityLegacySpyPdo([]);
        $input = $this->entityInput();
        unset($input['student_invoice_uuid']);

        Assert::throws(SifException::class, function () use ($legacyDb, $input): void {
            $sifDb = TestDatabase::fresh();
            $this->service($sifDb)->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);
        }, 422);

        Assert::same([], $legacyDb->preparedSql);
    }

    public function testRejectsStudentInvoiceWithDifferentAmount(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = \Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create($sifDb);
        $service = $this->service($sifDb);
        $studentInvoice = $this->seedStudentInvoice($sifDb);

        $input = $this->entityInput();
        $input['student_invoice_uuid'] = $studentInvoice['uuid_factura'];
        $input['student_amount'] = '74.00';

        Assert::throws(SifException::class, function () use ($sifDb, $legacyDb, $service, $input): void {
            $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);
        }, 409);

        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM usoc_financing_case')->fetchColumn());
    }

    public function testRejectsStudentInvoiceFromAnotherInscription(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = \Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create($sifDb);
        $service = $this->service($sifDb);
        $studentInvoice = $this->seedStudentInvoice($sifDb, 999);

        $input = $this->entityInput();
        $input['student_invoice_uuid'] = $studentInvoice['uuid_factura'];

        Assert::throws(SifException::class, function () use ($sifDb, $legacyDb, $service, $input): void {
            $service->issueEntityFromExplicitInput($sifDb, $legacyDb, $input);
        }, 409);

        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    private function seedStudentInvoice(\PDO $sifDb, int $inscriptionId = 880): array
    {
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'REDSYS|USOC_ALUMNE|IDPAG:980|ORDER:ORDERUSOC980',
            'source_channel' => 'REDSYS',
            'totals' => [
                'import_base' => '10.00',
                'taxable_base' => '10.00',
                'total' => '10.00',
            ],
            'lines' => [[
                'unit_price' => '10.00',
                'base' => '10.00',
                'import_base' => '10.00',
                'taxable_base' => '10.00',
                'total' => '10.00',
            ]],
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => $inscriptionId,
                'idpag' => 980,
                'ds_order' => 'ORDERUSOC980',
                'visible_alumne' => 1,
            ]],
        ]);

        $invoice = IssueInvoiceTest::serviceFor($sifDb)->issueInvoice($payload);

        (new UsocFinancingCaseRepository(new UuidGenerator()))->recordStudentInvoice(
            $sifDb,
            $inscriptionId,
            980,
            (string) $invoice['uuid_factura'],
            '10.00',
            '90.00',
            'ORDERUSOC980'
        );

        return $invoice;
    }

    private function service(\PDO $sifDb): UsocEntityInvoiceService
    {
        return new UsocEntityInvoiceService(
            new LegacyUsocSnapshotRepository(),
            new LegacyUsocInvoicePayloadBuilder(),
            IssueInvoiceTest::serviceFor($sifDb),
            new UsocStudentInvoiceLinkRepository()
        );
    }

    private function entityInput(): array
    {
        return [
            'idpag' => 980,
            'id_insc' => 880,
            'student_amount' => '10.00',
            'amount' => '90.00',
            'student_invoice_uuid' => '11111111-2222-3333-4444-555555555555',
            'created_by' => 'usoc-entity-preprod',
            'billing' => [
                'name' => 'USOC',
                'nif' => 'G00000000',
                'address' => 'Carrer Entitat 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'province' => 'Barcelona',
                'country' => 'ES',
                'email' => 'facturacio@usoc.example.test',
            ],
        ];
    }

    private function inscriptionRow(): array
    {
        return [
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
            'FACTURA_RELACIONADA' => 1880,
            'A_PAGAR' => '10.00',
            'PAGAMENT' => 1,
            'IDPAG' => 980,
            'TIPUS_DESC' => 4,
            'VALID_DESC' => 1,
            'FRACCIO' => 0,
            'FRACCIONAT' => 0,
        ];
    }

    private function courseRow(): array
    {
        return [
            'NOM_CURS' => 'Comunicacio assertiva',
            'DATAI' => '2026-06-10',
            'DATAF' => '2026-06-20',
            'HORES' => 12,
        ];
    }
}

final class UsocEntityLegacySpyPdo extends \PDO
{
    public array $preparedSql = [];
    public array $executedParams = [];

    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->preparedSql[] = $query;

        return new UsocEntityLegacySpyStatement($this);
    }

    public function nextRow(): mixed
    {
        if ($this->rows === []) {
            return false;
        }

        return array_shift($this->rows);
    }

    public function recordParams(?array $params): void
    {
        $this->executedParams[] = $params ?? [];
    }
}

final class UsocEntityLegacySpyStatement extends \PDOStatement
{
    private mixed $row = null;

    public function __construct(private UsocEntityLegacySpyPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->recordParams($params);
        $this->row = $this->db->nextRow();

        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        $row = $this->row;
        $this->row = false;

        return $row;
    }
}
