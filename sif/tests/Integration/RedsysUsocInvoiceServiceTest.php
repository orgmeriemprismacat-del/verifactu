<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysUsocInvoiceService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysUsocInvoiceServiceTest
{
    public function testSnapshotEntryRejectsMissingEntityAmountBeforeBuildingPayload(): void
    {
        $sifDb = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();
        $service = $this->service($notifications, $sifDb);

        $exception = Assert::throws(SifException::class, static function () use ($sifDb, $service): void {
            $service->issueFromIntentSnapshot($sifDb, 'ORDERUSOCINVALID', ['usoc' => []]);
        }, 422);

        Assert::same('Invalid Redsys USOC entity amount snapshot: exact cents required', $exception->getMessage());
    }

    public function testLegacySplitWithoutApprovedTotalIsRejectedBeforeIssuance(): void
    {
        $db=TestDatabase::fresh();
        $legacy=new RedsysUsocLegacySpyPdo([$this->inscriptionRow(),$this->courseRow()]);
        $notifications=new RedsysNotificationRepository();
        $notifications->recordReceived($db,'ORDERUSOC980',980,'10.00','0000',true,['source'=>'usoc-test'],'VALIDATED');
        $error = Assert::throws(SifException::class,fn()=> $this->service($notifications,$db)
            ->issueStudentFromValidatedNotification($db,$legacy,'ORDERUSOC980','25.00',880),409);
        Assert::same('USOC contract quote missing or ambiguous', $error->getMessage());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testStudentInvoiceRejectsUnrelatedRedsysIntentAmountOrCurrency(): void
    {
        foreach ([
            ['expected_amount' => '99.00', 'currency' => 'EUR', 'ds_order' => '980000000021'],
            ['expected_amount' => '10.00', 'currency' => 'USD', 'ds_order' => '980000000022'],
        ] as $case) {
            $sifDb = TestDatabase::fresh();
            $notifications = new RedsysNotificationRepository();

            (new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            ))->create($sifDb, [
                'ds_order' => $case['ds_order'],
                'idpag' => 980,
                'source_type' => 'USOC_ALUMNE',
                'source_id' => '880',
                'expected_amount' => $case['expected_amount'],
                'currency' => 'EUR',
                'terminal' => '1',
                'snapshot' => ['source' => 'controlled-usoc-intent-mismatch'],
                'created_by' => 'test',
            ]);
            if ($case['currency'] !== 'EUR') {
                // Simulate a corrupt historical row: the creation API already
                // rejects USD, so persist tampering only in the isolated test.
                $sifDb->prepare('UPDATE redsys_payment_intent SET CURRENCY = ? WHERE DS_ORDER = ?')
                    ->execute([$case['currency'], $case['ds_order']]);
            }

            $notifications->recordReceived(
                $sifDb,
                $case['ds_order'],
                980,
                '10.00',
                '0000',
                true,
                ['source' => 'controlled-usoc-test'],
                'VALIDATED'
            );

            $legacyDb = new RedsysUsocLegacySpyPdo([
                $this->inscriptionRow(),
                $this->courseRow(),
            ], $this->approvedQuote());
            $error = Assert::throws(SifException::class, function () use (
                $sifDb, $legacyDb, $notifications, $case
            ): void {
                $this->service($notifications, $sifDb)->issueStudentFromValidatedNotification(
                    $sifDb,
                    $legacyDb,
                    $case['ds_order'],
                    '25.00',
                    880
                );
            }, 409);
            Assert::same('Redsys USOC intent amount/currency does not match student invoice', $error->getMessage());

            // Commercial staging must roll back when the intent cannot
            // be bound. A new fiscal invoice must never be numbered.
            Assert::same(0, (int) $sifDb->query(
                'SELECT COUNT(*) FROM commercial_operation'
            )->fetchColumn());
            Assert::same(0, (int) $sifDb->query(
                'SELECT COUNT(*) FROM factura'
            )->fetchColumn());
        }
    }

    public function testRejectsMissingUsocEntityAmountBeforeLoadingLegacy(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysUsocLegacySpyPdo([]);
        $notifications = new RedsysNotificationRepository();

        $notifications->recordReceived(
            $sifDb,
            'ORDERUSOC981',
            981,
            '75.00',
            '0000',
            true,
            ['source' => 'usoc-test'],
            'VALIDATED'
        );

        Assert::throws(SifException::class, function () use ($sifDb, $legacyDb, $notifications): void {
            $this->service($notifications, $sifDb)
                ->issueStudentFromValidatedNotification($sifDb, $legacyDb, 'ORDERUSOC981', null, 880);
        }, 422);

        Assert::same([], $legacyDb->preparedSql);
    }

    public function testRejectsNonValidatedNotificationBeforeLoadingLegacy(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysUsocLegacySpyPdo([]);
        $notifications = new RedsysNotificationRepository();

        $notifications->recordReceived(
            $sifDb,
            'ORDERUSOC982',
            982,
            '75.00',
            '0101',
            true,
            ['source' => 'usoc-test'],
            'ERROR'
        );

        Assert::throws(SifException::class, function () use ($sifDb, $legacyDb, $notifications): void {
            $this->service($notifications, $sifDb)
                ->issueStudentFromValidatedNotification($sifDb, $legacyDb, 'ORDERUSOC982', '25.00', 880);
        }, 409);

        Assert::same([], $legacyDb->preparedSql);
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    private function service(RedsysNotificationRepository $notifications, \PDO $sifDb): RedsysUsocInvoiceService
    {
        return new RedsysUsocInvoiceService(
            $notifications,
            new LegacyUsocSnapshotRepository(),
            new LegacyUsocInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($sifDb)
        );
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
            'ID_PREU' => 77,
            'DATAI' => '2026-06-10',
            'DATAF' => '2026-06-20',
            'HORES' => 12,
        ];
    }
    private function approvedQuote(): array
    {
        return [
            'ID_INSC' => 880, 'IDPAG' => 980, 'ID_PREU' => 77,
            'COURSE_YEAR' => 2026, 'COURSE_MONTH' => '06', 'COURSE_CODE' => 'COM',
            'CONTRACT_REF' => 'SYNTHETIC-UC013-CONTRACT',
            'APPROVAL_REF' => 'SYNTHETIC-UC013-APPROVAL', 'APPROVED_BY' => 'test-only',
            'APPROVED_AT' => '2026-01-01 00:00:00', 'VALID_UNTIL' => null,
            'REVOKED_QUOTE_ID' => null, 'BASE_AMOUNT' => '100.00',
            'DISCOUNT_AMOUNT' => '65.00', 'CONTRACT_AMOUNT' => '35.00',
            'STUDENT_AMOUNT' => '10.00', 'ENTITY_AMOUNT' => '25.00',
        ];
    }
}

final class RedsysUsocLegacySpyPdo extends \PDO
{
    public array $preparedSql = [];
    public array $executedParams = [];

    public function __construct(private array $rows, private ?array $approvedQuote = null)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->preparedSql[] = $query;

        return new RedsysUsocLegacySpyStatement($this, $query);
    }

    public function nextRow(string $sql): mixed
    {
        if (str_contains($sql, 'SELECT USOC_PAYMENT_MODEL, ENTITAT')) {
            return ['USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING', 'ENTITAT' => 'USOC'];
        }
        if (str_contains($sql, 'FROM usoc_enrollment_contract_quote q')) {
            return $this->approvedQuote ?? false;
        }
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

final class RedsysUsocLegacySpyStatement extends \PDOStatement
{
    private mixed $row = null;

    public function __construct(private RedsysUsocLegacySpyPdo $db, private string $sql)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->recordParams($params);
        $this->row = $this->db->nextRow($this->sql);

        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        $row = $this->row;
        $this->row = false;

        return $row;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $row = $this->fetch($mode);
        return is_array($row) ? [$row] : [];
    }
}
