<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\RedsysCourseInvoiceService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysCourseInvoiceServiceTest
{
    public function testIssuesFromFrozenIntentSnapshotWithoutLegacyConnection(): void
    {
        $sifDb = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();
        $service = $this->service($notifications, $sifDb);
        $notifications->recordReceived(
            $sifDb,
            'ORDERSNAPSHOT400',
            400,
            '95.50',
            '0000',
            true,
            ['source' => 'snapshot-test'],
            'VALIDATED'
        );

        $snapshot = [
            'inscription' => $this->legacyInscription(),
            'course' => $this->legacyCourse(),
            'payment' => ['idpag' => 400, 'amount' => '95.50'],
        ];
        $result = $service->issueFromIntentSnapshot($sifDb, 'ORDERSNAPSHOT400', $snapshot);

        Assert::same(true, $result['ok']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testIssuesInvoiceAndPaymentFromValidatedRedsysCourseNotification(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysCourseLegacySpyPdo([
            $this->legacyInscription(),
            $this->legacyCourse(),
            $this->legacyInscription(),
            $this->legacyCourse(),
        ]);
        $notifications = new RedsysNotificationRepository();
        $service = $this->service($notifications, $sifDb);

        $notifications->recordReceived(
            $sifDb,
            'ORDER400',
            400,
            '95.50',
            '0000',
            true,
            ['source' => 'test'],
            'VALIDATED'
        );

        $first = $service->issueFromValidatedNotification($sifDb, $legacyDb, 'ORDER400');
        $second = $service->issueFromValidatedNotification($sifDb, $legacyDb, 'ORDER400');

        Assert::same(true, $first['ok']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $first['uuid_payment']);
        Assert::same('PAID', $first['legacy_sync']['estat_cobrament']);
        Assert::same('INSCRIPCIO', $first['legacy_sync']['relations'][0]['source_type']);
        Assert::same(410, $first['legacy_sync']['relations'][0]['source_id']);
        Assert::same(810, $first['legacy_sync']['relations'][0]['factura_relacionada']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(4, count($legacyDb->preparedSql));

        $invoice = $sifDb->query('SELECT IDEMPOTENCY_KEY, TOTAL, ESTAT_COBRAMENT FROM factura')
            ->fetch(\PDO::FETCH_ASSOC);
        $line = $sifDb->query('SELECT CONCEPTE, TOTAL, SOURCE_TYPE, SOURCE_ID FROM factura_linia')
            ->fetch(\PDO::FETCH_ASSOC);
        $payment = $sifDb->query('SELECT METODE, IMPORT, DS_ORDER, IDPAG FROM payment_transaction')
            ->fetch(\PDO::FETCH_ASSOC);

        Assert::same('REDSYS|CURS|IDPAG:400|ORDER:ORDER400', $invoice['IDEMPOTENCY_KEY']);
        Assert::same('95.50', $invoice['TOTAL']);
        Assert::same('PAID', $invoice['ESTAT_COBRAMENT']);
        Assert::same('Curs Llenguatge musical', $line['CONCEPTE']);
        Assert::same('95.50', $line['TOTAL']);
        Assert::same('INSCRIPCIO', $line['SOURCE_TYPE']);
        Assert::same(410, (int) $line['SOURCE_ID']);
        Assert::same('REDSYS', $payment['METODE']);
        Assert::same('95.50', $payment['IMPORT']);
        Assert::same('ORDER400', $payment['DS_ORDER']);
        Assert::same(400, (int) $payment['IDPAG']);
    }

    public function testRedsysPaymentReusesExistingInvoiceBeforePaymentInsteadOfIssuingSecondInvoice(): void
    {
        $sifDb = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();
        $snapshot = [
            'inscription' => $this->legacyInscription(),
            'course' => $this->legacyCourse(),
            'payment' => ['idpag' => 400, 'amount' => '95.50'],
        ];

        $beforePayload = (new LegacyCourseInvoicePayloadBuilder())->build($snapshot);
        $beforePayload['idempotency_key'] = 'UC004|COURSE|INSC:410|TEST';
        $beforePayload['uc004_invoice_before_payment'] = 1;
        $beforePayload['emesa_abans_cobrament'] = 1;
        $beforePayload['source_channel'] = 'INTRANET';
        unset($beforePayload['payment']);

        $before = IssueInvoiceTest::serviceFor($sifDb)->issueInvoice($beforePayload);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(
            1,
            (int) $sifDb->query('SELECT COUNT(*) FROM invoice_before_payment_coverage')->fetchColumn()
        );

        $notifications->recordReceived(
            $sifDb,
            'ORDERBEFOREPAY400',
            400,
            '95.50',
            '0000',
            true,
            ['source' => 'before-payment-course-test'],
            'VALIDATED'
        );

        $service = $this->service($notifications, $sifDb);
        $first = $service->issueFromIntentSnapshot(
            $sifDb,
            'ORDERBEFOREPAY400',
            $snapshot
        );
        $second = $service->issueFromIntentSnapshot(
            $sifDb,
            'ORDERBEFOREPAY400',
            $snapshot
        );

        Assert::same(true, $first['ok']);
        Assert::same(true, $first['invoice_before_payment_reused']);
        Assert::same($before['uuid_factura'], $first['uuid_factura']);
        Assert::same($before['num_visible'], $first['num_visible']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());

        $allocation = $sifDb->query(
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT FROM payment_allocation'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same($before['uuid_factura'], $allocation['UUID_FACTURA']);
        Assert::same('95.50', $allocation['IMPORT_ASSIGNAT']);
    }

    public function testValidatedNotificationKeepsSmallAmountExact(): void
    {
        $sifDb = TestDatabase::fresh();
        $inscription = $this->legacyInscription();
        $inscription['A_PAGAR'] = '0.10';
        $legacyDb = new RedsysCourseLegacySpyPdo([
            $inscription,
            $this->legacyCourse(),
        ]);
        $notifications = new RedsysNotificationRepository();
        $service = $this->service($notifications, $sifDb);

        $notifications->recordReceived(
            $sifDb,
            'CENTCOURSE01',
            400,
            '0.10',
            '0000',
            true,
            ['source' => 'exact-cent-test'],
            'VALIDATED'
        );

        $result = $service->issueFromValidatedNotification($sifDb, $legacyDb, 'CENTCOURSE01');
        Assert::same(true, $result['ok']);

        $invoice = $sifDb->query('SELECT TOTAL FROM factura')->fetchColumn();
        $payment = $sifDb->query('SELECT IMPORT FROM payment_transaction')->fetchColumn();
        Assert::same('0.10', (string) $invoice);
        Assert::same('0.10', (string) $payment);
    }

    public function testIssuesCourseInvoiceWithExplicitPromotionalDiscountSnapshot(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysCourseLegacySpyPdo([
            $this->legacyInscription(),
            $this->legacyCourse(),
        ]);
        $notifications = new RedsysNotificationRepository();
        $service = $this->service($notifications, $sifDb);

        $notifications->recordReceived(
            $sifDb,
            'ORDERPROMO400',
            400,
            '90.00',
            '0000',
            true,
            ['source' => 'promo-test'],
            'VALIDATED'
        );

        $result = $service->issueFromValidatedNotification($sifDb, $legacyDb, 'ORDERPROMO400', [
            'origin' => 'CODI_PROMO',
            'mode' => 'PERCENT',
            'code' => 'MACABODETITULAR#400',
            'pct' => '25.00',
            'amount' => '30.00',
            'base' => '120.00',
            'text' => 'Descompte promocional aplicat',
        ]);

        Assert::same(true, $result['ok']);
        Assert::same('PAID', $result['legacy_sync']['estat_cobrament']);

        $invoice = $sifDb->query('SELECT TOTAL, DESC_IMPORT FROM factura')
            ->fetch(\PDO::FETCH_ASSOC);
        $line = $sifDb->query(
            'SELECT IMPORT_BASE, DESC_ORIGEN, DESC_MODE, DESC_CODI_PROMO,
                    DESC_PCT, DESC_IMPORT, DESC_TEXT_VISIBLE, TOTAL
             FROM factura_linia'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('90.00', $invoice['TOTAL']);
        Assert::same('30.00', $invoice['DESC_IMPORT']);
        Assert::same('120.00', $line['IMPORT_BASE']);
        Assert::same('CODI_PROMO', $line['DESC_ORIGEN']);
        Assert::same('PERCENT', $line['DESC_MODE']);
        Assert::same('MACABODETITULAR#400', $line['DESC_CODI_PROMO']);
        Assert::same('25.00', $line['DESC_PCT']);
        Assert::same('30.00', $line['DESC_IMPORT']);
        Assert::same('Descompte promocional aplicat', $line['DESC_TEXT_VISIBLE']);
        Assert::same('90.00', $line['TOTAL']);
    }

    public function testRejectsNonValidatedNotificationBeforeLoadingLegacySnapshot(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysCourseLegacySpyPdo([]);
        $notifications = new RedsysNotificationRepository();

        $notifications->recordReceived(
            $sifDb,
            'ORDER401',
            401,
            '95.50',
            '0101',
            true,
            ['source' => 'test'],
            'ERROR'
        );

        Assert::throws(SifException::class, function () use ($sifDb, $legacyDb, $notifications): void {
            $this->service($notifications, $sifDb)->issueFromValidatedNotification($sifDb, $legacyDb, 'ORDER401');
        }, 409);

        Assert::same([], $legacyDb->preparedSql);
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    private function service(RedsysNotificationRepository $notifications, \PDO $sifDb): RedsysCourseInvoiceService
    {
        $paymentRepository = new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        );
        $paymentService = new PaymentService(
            new TransactionRunner($sifDb),
            new PaymentPayloadValidator(),
            $paymentRepository
        );

        return new RedsysCourseInvoiceService(
            $notifications,
            new LegacyCourseSnapshotRepository(),
            new LegacyCourseInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($sifDb),
            null,
            null,
            null,
            '',
            'v1',
            null,
            new InvoiceBeforePaymentCoverageRepository(),
            $paymentService
        );
    }

    private function legacyInscription(): array
    {
        return [
            'ID' => 410,
            'ANY' => 2026,
            'MES' => '07',
            'CURS' => 'LM',
            'NOM' => 'Joan',
            'COGNOMS' => 'Mostra',
            'DNI' => '87654321Z',
            'CORREU' => 'joan@example.test',
            'ADRECA' => 'Carrer Musica 2',
            'Codi_Postal' => '08002',
            'Poblacio' => 'Barcelona',
            'FACTURA_RELACIONADA' => 810,
            'A_PAGAR' => '95.50',
            'INSC CURS' => '1',
            'PAGAMENT' => '0.00',
            'FRACCIO' => 0,
        ];
    }

    private function legacyCourse(): array
    {
        return [
            'NOM_CURS' => 'Llenguatge musical',
            'DATAI' => '2026-07-01',
            'DATAF' => '2026-07-31',
            'HORES' => '20',
        ];
    }
}

final class RedsysCourseLegacySpyPdo extends \PDO
{
    public array $preparedSql = [];
    public array $executedParams = [];

    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->preparedSql[] = $query;

        return new RedsysCourseLegacySpyStatement($this);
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

final class RedsysCourseLegacySpyStatement extends \PDOStatement
{
    public function __construct(private RedsysCourseLegacySpyPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->recordParams($params);

        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->db->nextRow();
    }
}
