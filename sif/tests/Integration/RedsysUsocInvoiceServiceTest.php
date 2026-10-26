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
        $legacy=\Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create($db);
        $legacy->exec('DELETE FROM usoc_enrollment_contract_quote');
        $notifications=new RedsysNotificationRepository();
        $notifications->recordReceived($db,'ORDERUSOC980',980,'10.00','0000',true,['source'=>'usoc-test'],'VALIDATED');
        Assert::throws(SifException::class,fn()=> $this->service($notifications,$db)
            ->issueStudentFromValidatedNotification($db,$legacy,'ORDERUSOC980','90.00',880),409);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testStudentInvoiceRejectsUnrelatedRedsysIntentAmountOrCurrency(): void
    {
        foreach ([['9.00','EUR'],['10.00','USD']] as [$amount,$currency]) {
            $db=TestDatabase::fresh();
            $web=\Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create($db);
            $snapshot=(new LegacyUsocSnapshotRepository())->loadByIdpag($web,980,'10.00','90.00',880);
            (new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()))->create($db,[
                'ds_order'=>'980000000021','idpag'=>980,'source_type'=>'USOC_ALUMNE','source_id'=>'880',
                'expected_amount'=>'10.00','currency'=>'EUR','terminal'=>'1','snapshot'=>$snapshot,'created_by'=>'test']);
            // Simulate drift after a valid intent was frozen; the emission
            // boundary must reject it and roll back commercial staging.
            $stmt=$db->prepare('UPDATE redsys_payment_intent SET EXPECTED_AMOUNT=?,CURRENCY=?'); $stmt->execute([$amount,$currency]);
            $notifications=new RedsysNotificationRepository();
            $notifications->recordReceived($db,'980000000021',980,'10.00','0000',true,['source'=>'synthetic-usoc'],'VALIDATED');
            Assert::throws(SifException::class,fn()=> $this->service($notifications,$db)
                ->issueStudentFromValidatedNotification($db,$web,'980000000021','90.00',880),409);
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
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
            'A_PAGAR' => '75.00',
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

final class RedsysUsocLegacySpyPdo extends \PDO
{
    public array $preparedSql = [];
    public array $executedParams = [];

    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->preparedSql[] = $query;

        return new RedsysUsocLegacySpyStatement($this);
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

final class RedsysUsocLegacySpyStatement extends \PDOStatement
{
    private mixed $row = null;

    public function __construct(private RedsysUsocLegacySpyPdo $db)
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
