<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacyUsocPriceSnapshotResolver;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;
use Prisma\Sif\Service\RedsysCourseSifBalanceGuard;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Service\UsocCommercialStager;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysCoursePaymentIntentServiceTest
{
    public function testCreatesIntentFromAuthoritativePendingBalance(): void
    {
        $sifDb = $this->freshCourseSif('20.00');
        $legacyDb = $this->legacyDb(false);
        $service = $this->service();

        $result = $service->create($sifDb, $legacyDb, [
            'idpag' => 700,
            'requested_amount' => '100.00',
            'terminal' => '1',
            'ds_order' => '700000000001',
        ]);

        Assert::same('700000000001', $result['ds_order']);
        Assert::same('100.00', $result['amount']);
        Assert::same('100.00', $result['pending_before']);
        Assert::same('710', (string) $result['source_id']);

        $row = $sifDb->query("SELECT EXPECTED_AMOUNT, SOURCE_TYPE, SOURCE_ID, SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER='700000000001'")
            ->fetch(\PDO::FETCH_ASSOC);
        Assert::same('100.00', number_format((float) $row['EXPECTED_AMOUNT'], 2, '.', ''));
        Assert::same('CURS', $row['SOURCE_TYPE']);
        Assert::same('710', (string) $row['SOURCE_ID']);

        $snapshot = json_decode((string) $row['SNAPSHOT_JSON'], true);
        Assert::same('100.00', $snapshot['payment']['amount']);
        Assert::same('20.00', $snapshot['payment']['paid_before']);
        Assert::same('120.00', $snapshot['payment']['contract_total']);
    }

    public function testNormalCourseStagesCommercialOperationLineAndParticipantBeforeIntent(): void
    {
        $sifDb = $this->freshCourseSif('20.00');

        $result = $this->service()->create($sifDb, $this->legacyDb(false), [
            'idpag' => 700,
            'requested_amount' => '100.00',
            'terminal' => '1',
            'ds_order' => '700000000011',
            'created_by' => 'pay-prisma-cat',
        ]);

        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation_line']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());

        $operation = $sifDb->query('SELECT * FROM commercial_operation')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('COURSE_PAYMENT', $operation['OPERATION_TYPE']);
        Assert::same('CURS_PAYMENT', $operation['SOURCE_TYPE']);
        Assert::same('ID_INSC:710|IDPAG:700|PAID_BEFORE:2000', $operation['SOURCE_ID']);
        Assert::same('100.00', (string) $operation['NET_AMOUNT']);
        Assert::same('INTENT_CREATED', $operation['STATUS']);
        Assert::same($result['uuid_intent'], $operation['UUID_INTENT']);

        $intent = $sifDb->query(
            "SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER='700000000011'"
        )->fetchColumn();
        $snapshot = json_decode((string) $intent, true, 512, JSON_THROW_ON_ERROR);
        Assert::same($result['uuid_operation'], $snapshot['operation']['uuid']);
        Assert::same($result['uuid_operation_line'], $snapshot['operation']['line_uuid']);
    }

    public function testNormalCourseRetryWithoutOrderReusesSamePaymentEventAndIntent(): void
    {
        $sifDb = $this->freshCourseSif('20.00');
        $service = $this->service();

        $first = $service->create($sifDb, $this->legacyDb(false), [
            'idpag' => 700,
            'requested_amount' => '100.00',
            'terminal' => '1',
        ]);
        $second = $service->create($sifDb, $this->legacyDb(false), [
            'idpag' => 700,
            'requested_amount' => '100.00',
            'terminal' => '1',
        ]);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same($first['ds_order'], $second['ds_order']);
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same($first['uuid_operation_line'], $second['uuid_operation_line']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testFractionalCourseUsesPendingStateAsCommercialEventIdentity(): void
    {
        $sifDb = $this->freshCourseSif('20.00');
        $service = $this->service();

        $first = $service->create($sifDb, $this->legacyDb(true), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000012',
        ]);

        Assert::same('50.00', $first['amount']);
        Assert::same(
            'ID_INSC:710|IDPAG:700|PAID_BEFORE:2000',
            (string) $sifDb->query('SELECT SOURCE_ID FROM commercial_operation')->fetchColumn()
        );

        Assert::throws(SifException::class, function () use ($sifDb, $service): void {
            $service->create($sifDb, $this->legacyDb(true), [
                'idpag' => 700,
                'requested_amount' => '40.00',
                'terminal' => '1',
                'ds_order' => '700000000013',
            ]);
        }, 409);

        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testCourseRetryRejectsNonPendingIntentEvenWithoutCallback(): void
    {
        $sifDb = $this->freshCourseSif('20.00');
        $service = $this->service();

        $first = $service->create($sifDb, $this->legacyDb(true), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000025',
        ]);

        $sifDb->prepare(
            'UPDATE redsys_payment_intent SET STATUS = ? WHERE UUID_INTENT = ?'
        )->execute(['FAILED', $first['uuid_intent']]);

        // A terminal status must prevent reuse even before any local Redsys
        // callback has been recorded; otherwise the checkout might revive it.
        Assert::throws(SifException::class, function () use ($sifDb, $service): void {
            $service->create($sifDb, $this->legacyDb(true), [
                'idpag' => 700,
                'requested_amount' => '50.00',
                'terminal' => '1',
            ]);
        }, 409);

        Assert::same(
            1,
            (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()
        );
        Assert::same(
            1,
            (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn()
        );
    }

    public function testCourseRetryAfterCallbackFailsClosedUntilLegacyStateAdvances(): void
    {
        $sifDb = $this->freshCourseSif('20.00');
        $service = $this->service();

        $first = $service->create($sifDb, $this->legacyDb(true), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000014',
        ]);

        (new RedsysNotificationRepository())->recordReceived(
            $sifDb,
            $first['ds_order'],
            700,
            '50.00',
            '0000',
            true,
            ['source' => 'course-retry-test'],
            'VALIDATED'
        );

        Assert::throws(SifException::class, function () use ($sifDb, $service): void {
            $service->create($sifDb, $this->legacyDb(true), [
                'idpag' => 700,
                'requested_amount' => '50.00',
                'terminal' => '1',
            ]);
        }, 409);

        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testReconciledFractionCreatesNewCommercialPaymentEvent(): void
    {
        $sifDb = $this->freshCourseSif('20.00');
        $service = $this->service();

        $first = $service->create($sifDb, $this->legacyDb(true, '120.00', '20.00'), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000015',
        ]);
        $this->recordConfirmedSifInstallment($sifDb, $first, '50.00');

        $second = $service->create($sifDb, $this->legacyDb(true, '120.00', '70.00'), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000016',
        ]);

        Assert::notSame($first['uuid_operation'], $second['uuid_operation']);
        Assert::notSame($first['uuid_intent'], $second['uuid_intent']);
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());

        $sources = $sifDb->query(
            'SELECT SOURCE_ID FROM commercial_operation ORDER BY SOURCE_ID'
        )->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same([
            'ID_INSC:710|IDPAG:700|PAID_BEFORE:2000',
            'ID_INSC:710|IDPAG:700|PAID_BEFORE:7000',
        ], $sources);
    }

    public function testMigratedSifOpeningEnablesSeveralOrdersWithIndependentAmounts(): void
    {
        $sifDb = TestDatabase::fresh();
        $this->recordMigratedOpening($sifDb, '20.00');
        $service = $this->service(false);

        $first = $service->create($sifDb, $this->legacyDb(true, '120.00', '20.00'), [
            'idpag' => 700,
            'requested_amount' => '40.00',
            'terminal' => '1',
            'ds_order' => '700000000028',
        ]);
        Assert::same('40.00', $first['amount']);
        $this->recordConfirmedSifInstallment($sifDb, $first, '40.00');

        $second = $service->create($sifDb, $this->legacyDb(true, '120.00', '60.00'), [
            'idpag' => 700,
            'requested_amount' => '60.00',
            'terminal' => '1',
            'ds_order' => '700000000029',
        ]);
        Assert::notSame($first['ds_order'], $second['ds_order']);
        Assert::notSame($first['uuid_intent'], $second['uuid_intent']);
        Assert::same('60.00', $second['amount']);
        Assert::same('60.00', $second['pending_before']);
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    private function freshCourseSif(string $opening): \PDO
    {
        $db=TestDatabase::fresh();
        $this->recordMigratedOpening($db,$opening);
        return $db;
    }

    private function recordReceiptCoverage(\PDO $db,string $payment,string $amount): void
    {
        $payload=\Prisma\Sif\Tests\Support\Fixtures::invoicePayload([
            'idempotency_key'=>'TEST|COURSE|COVERAGE|'.$payment,
            'totals'=>['import_base'=>$amount,'taxable_base'=>$amount,'total'=>$amount],
            'lines'=>[['unit_price'=>$amount,'base'=>$amount,'import_base'=>$amount,
                'taxable_base'=>$amount,'total'=>$amount,'source_id'=>710]],
            'relations'=>[['source_id'=>710,'idpag'=>700,'ds_order'=>null]],
        ]);
        $invoice=IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);
        $db->prepare('INSERT INTO payment_allocation (UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT) VALUES (?,?,?)')
            ->execute([$payment,$invoice['uuid_factura'],$amount]);
        $db->prepare("UPDATE factura SET ESTAT_COBRAMENT='PAID' WHERE UUID_FACTURA=?")
            ->execute([$invoice['uuid_factura']]);
    }

    private function recordMigratedOpening(\PDO $sifDb, string $amount): void
    {
        $uuidPayment = '6a53711b-3e14-4d3b-8aaa-112233445566';
        $sifDb->prepare(
            "INSERT INTO payment_transaction (
                UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL,
                IMPORT, DATA_MOVIMENT, IDPAG, PAYLOAD_HASH, ESTAT
             ) VALUES (?, 'TEST|HISTORIC|700', 'CHARGE', 'TRANSFERENCIA', 'INTRANET',
                       ?, NOW(), 700, ?, 'CONFIRMED')"
        )->execute([$uuidPayment, $amount, hash('sha256', $amount)]);

        $sifDb->prepare(
            "INSERT INTO enrollment_fund_movement (
                UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                UUID_PAYMENT, ID_INSC_DESTI, IMPORT, CURRENCY, CORRELATION_ID
             ) VALUES ('6a53711b-3e14-4d3b-8aaa-667788990011',
                       'TEST|FUND|HISTORIC|700', 'EXTERNAL_ALLOCATION', 1,
                       ?, 710, ?, 'EUR', 'MIGRATION|700')"
        )->execute([$uuidPayment, $amount]);
        $this->recordReceiptCoverage($sifDb,$uuidPayment,$amount);
    }

    public function testProductionRejectsUnmigratedLegacyOpeningBalance(): void
    {
        $sifDb = TestDatabase::fresh();
        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->service(false)->create($sifDb, $this->legacyDb(true), [
                'idpag' => 700,
                'requested_amount' => '50.00',
                'terminal' => '1',
                'ds_order' => '700000000027',
            ]);
        }, 409);
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testCoursePriceChangeRequiresFiscalReconciliationBeforeNewOrder(): void
    {
        $sifDb = $this->freshCourseSif('20.00');
        $service = $this->service();
        $service->create($sifDb, $this->legacyDb(true, '120.00', '20.00'), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000031',
        ]);

        Assert::throws(SifException::class, function () use ($sifDb, $service): void {
            $service->create($sifDb, $this->legacyDb(true, '130.00', '20.00'), [
                'idpag' => 700,
                'requested_amount' => '50.00',
                'terminal' => '1',
                'ds_order' => '700000000032',
            ]);
        }, 409);

        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testSecondOrderIsBlockedIfOnlyLegacyPaidAmountAdvances(): void
    {
        $sifDb = $this->freshCourseSif('20.00');
        $service = $this->service();
        $service->create($sifDb, $this->legacyDb(true, '120.00', '20.00'), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000021',
        ]);

        Assert::throws(SifException::class, function () use ($sifDb, $service): void {
            $service->create($sifDb, $this->legacyDb(true, '120.00', '70.00'), [
                'idpag' => 700,
                'requested_amount' => '50.00',
                'terminal' => '1',
                'ds_order' => '700000000022',
            ]);
        }, 409);

        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testSecondOrderIsBlockedWhenSifReceiptHasNoEnrollmentAllocation(): void
    {
        $sifDb = $this->freshCourseSif('20.00');
        $service = $this->service();
        $first = $service->create($sifDb, $this->legacyDb(true), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000023',
        ]);
        $this->recordConfirmedSifInstallment($sifDb, $first, '50.00', false);

        Assert::throws(SifException::class, function () use ($sifDb, $service): void {
            $service->create($sifDb, $this->legacyDb(true, '120.00', '70.00'), [
                'idpag' => 700,
                'requested_amount' => '50.00',
                'terminal' => '1',
                'ds_order' => '700000000024',
            ]);
        }, 409);
    }

    public function testSecondOrderCannotExceedRemainingConfirmedSifBalance(): void
    {
        $sifDb = $this->freshCourseSif('20.00');
        $service = $this->service();
        $first = $service->create($sifDb, $this->legacyDb(true), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000025',
        ]);
        $this->recordConfirmedSifInstallment($sifDb, $first, '50.00');

        Assert::throws(SifException::class, function () use ($sifDb, $service): void {
            $service->create($sifDb, $this->legacyDb(true, '120.00', '70.00'), [
                'idpag' => 700,
                'requested_amount' => '50.01',
                'terminal' => '1',
                'ds_order' => '700000000026',
            ]);
        }, 422);
    }

    private function recordConfirmedSifInstallment(
        \PDO $sifDb,
        array $intent,
        string $amount,
        bool $withAllocation = true
    ): void {
        $order = (string) $intent['ds_order'];
        $uuidPayment = '8f34711b-3e14-4d3b-8aaa-' . substr(hash('sha256', $order), 0, 12);
        $uuidMovement = '1accc11b-3e14-4d3b-8aaa-' . substr(hash('sha256', $order), 0, 12);

        $sifDb->prepare(
            "INSERT INTO payment_transaction (
                UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL,
                IMPORT, DATA_MOVIMENT, PROVIDER_REF, DS_ORDER, IDPAG, PAYLOAD_HASH, ESTAT
             ) VALUES (?, ?, 'CHARGE', 'REDSYS', 'REDSYS', ?, NOW(), ?, ?, 700, ?, 'CONFIRMED')"
        )->execute([
            $uuidPayment,
            'TEST|REDSYS|ORDER:' . $order,
            $amount,
            $order,
            $order,
            hash('sha256', $order),
        ]);

        if ($withAllocation) {
            $sifDb->prepare(
                "INSERT INTO enrollment_fund_movement (
                    UUID_MOVEMENT, IDEMPOTENCY_KEY, MOVEMENT_TYPE, ORDRE,
                    UUID_PAYMENT, ID_INSC_DESTI, IMPORT, CURRENCY, CORRELATION_ID
                 ) VALUES (?, ?, 'EXTERNAL_ALLOCATION', 1, ?, 710, ?, 'EUR', ?)"
            )->execute([
                $uuidMovement,
                'TEST|FUND|COURSE|' . $order,
                $uuidPayment,
                $amount,
                'REDSYS|' . $order,
            ]);
        }
        $this->recordReceiptCoverage($sifDb,$uuidPayment,$amount);
        (new RedsysNotificationRepository())->recordReceived(
            $sifDb,$order,700,$amount,'0000',true,['fixture'=>'settled-course-receipt'],'VALIDATED'
        );
    }

    public function testValidatedUsocCheckoutFreezesStudentAndEntityAmountsBeforeRedsys(): void
    {
        $sifDb = TestDatabase::fresh();
        $service = $this->usocService();

        $result = $service->create($sifDb, $this->usocLegacyDb(), [
            'idpag' => 980,
            'requested_amount' => '10.00',
            'terminal' => '1',
            'ds_order' => '980000000001',
            'created_by' => 'usoc-web-test',
        ]);

        Assert::same('10.00', $result['amount']);
        Assert::same('25.00', $result['entity_amount']);
        Assert::same('100.00', $result['base_amount']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation_line']);

        $intent = $sifDb->query(
            "SELECT SOURCE_TYPE, SOURCE_ID, EXPECTED_AMOUNT, SNAPSHOT_JSON
             FROM redsys_payment_intent
             WHERE DS_ORDER='980000000001'"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('USOC_ALUMNE', $intent['SOURCE_TYPE']);
        Assert::same('880', (string) $intent['SOURCE_ID']);
        Assert::same('10.00', number_format((float) $intent['EXPECTED_AMOUNT'], 2, '.', ''));

        $snapshot = json_decode(
            (string) $intent['SNAPSHOT_JSON'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        Assert::same('100.00', $snapshot['usoc']['base_amount']);
        Assert::same('65.00', $snapshot['usoc']['discount_amount']);
        Assert::same('35.00', $snapshot['usoc']['contract_amount']);
        Assert::same('10.00', $snapshot['usoc']['student_amount']);
        Assert::same('25.00', $snapshot['usoc']['entity_amount']);
        Assert::same($result['uuid_operation'], $snapshot['operation']['uuid']);
        Assert::same($result['uuid_operation_line'], $snapshot['operation']['line_uuid']);

        Assert::same(
            1,
            (int) $sifDb->query(
                "SELECT COUNT(*) FROM commercial_operation WHERE SOURCE_TYPE='USOC_ALUMNE'"
            )->fetchColumn()
        );
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
    }

    public function testValidatedUsocCheckoutRetryReusesCanonicalIntent(): void
    {
        $sifDb = TestDatabase::fresh();
        $service = $this->usocService();

        $first = $service->create($sifDb, $this->usocLegacyDb(), [
            'idpag' => 980,
            'requested_amount' => '10.00',
            'terminal' => '1',
            'ds_order' => '980000000011',
        ]);
        $second = $service->create($sifDb, $this->usocLegacyDb(), [
            'idpag' => 980,
            'requested_amount' => '10.00',
            'terminal' => '1',
            'ds_order' => '980000000099',
        ]);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same($first['ds_order'], $second['ds_order']);
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
    }

    public function testValidatedUsocCheckoutRejectsBrowserAmountDifferentFromAuthoritativeDiscount(): void
    {
        $sifDb = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->usocService()->create($sifDb, $this->usocLegacyDb(), [
                'idpag' => 980,
                'requested_amount' => '9.00',
                'terminal' => '1',
                'ds_order' => '980000000021',
            ]);
        }, 409);

        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
    }

    public function testUsocCheckoutRejectsUnvalidatedOrResumedInscription(): void
    {
        $sifDb = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->usocService()->create($sifDb, $this->usocLegacyDb('10.00', '0.00', 0), [
                'idpag' => 980,
                'requested_amount' => '10.00',
                'terminal' => '1',
                'ds_order' => '980000000031',
            ]);
        }, 409);

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->usocService()->create($sifDb, $this->usocLegacyDb('10.00', '5.00', 1), [
                'idpag' => 980,
                'requested_amount' => '5.00',
                'terminal' => '1',
                'ds_order' => '980000000032',
            ]);
        }, 409);

        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testRejectsPartialAmountWhenEnrollmentIsNotFractional(): void
    {
        $sifDb = $this->freshCourseSif('20.00');

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->service()->create($sifDb, $this->legacyDb(false), [
                'idpag' => 700,
                'requested_amount' => '50.00',
                'terminal' => '1',
                'ds_order' => '700000000002',
            ]);
        }, 409);

        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testAllowsPartialAmountWhenEnrollmentIsFractional(): void
    {
        $sifDb = $this->freshCourseSif('20.00');

        $result = $this->service()->create($sifDb, $this->legacyDb(true), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000003',
        ]);

        Assert::same('50.00', $result['amount']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testUsesExactCentsForDecimalPendingBalance(): void
    {
        $sifDb = $this->freshCourseSif('0.10');

        $result = $this->service()->create($sifDb, $this->legacyDb(true, '0.30', '0.10'), [
            'idpag' => 700,
            'requested_amount' => '0.20',
            'terminal' => '1',
            'ds_order' => '700000000005',
        ]);

        Assert::same('0.20', $result['amount']);
        Assert::same('0.20', $result['pending_before']);

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->service()->create($sifDb, $this->legacyDb(true, '0.30', '0.10'), [
                'idpag' => 700,
                'requested_amount' => '0.21',
                'terminal' => '1',
                'ds_order' => '700000000006',
            ]);
        }, 422);
    }

    public function testRejectsMissingOrInvalidTerminal(): void
    {
        $sifDb = $this->freshCourseSif('20.00');

        foreach ([null, '', '1234', 'A'] as $terminal) {
            Assert::throws(SifException::class, function () use ($sifDb, $terminal): void {
                $input = [
                    'idpag' => 700,
                    'requested_amount' => '100.00',
                    'ds_order' => '700000000099',
                ];
                if ($terminal !== null) {
                    $input['terminal'] = $terminal;
                }
                $this->service()->create($sifDb, $this->legacyDb(false), $input);
            }, 422);
        }
    }

    public function testRejectsCourseOrderThatDoesNotMatchRedsysContract(): void
    {
        $sifDb = $this->freshCourseSif('20.00');

        foreach (['ABC000000001', '7000000000001', '12-INVALID'] as $invalidOrder) {
            Assert::throws(SifException::class, function () use ($sifDb, $invalidOrder): void {
                $this->service()->create($sifDb, $this->legacyDb(false), [
                    'idpag' => 700,
                    'requested_amount' => '100.00',
                    'terminal' => '1',
                    'ds_order' => $invalidOrder,
                ]);
            }, 422);
        }

        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
    }

    public function testRejectsAmountAboveAuthoritativePendingBalance(): void
    {
        $sifDb = $this->freshCourseSif('20.00');

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->service()->create($sifDb, $this->legacyDb(true), [
                'idpag' => 700,
                'requested_amount' => '100.01',
                'terminal' => '1',
                'ds_order' => '700000000004',
            ]);
        }, 422);
    }

    public function testCanonicalPayReusesPendingDsOrderAcrossTwoRequests(): void
    {
        $db = $this->freshCourseSif('20.00');
        $service = $this->service();
        $input = [
            'idpag' => 700, 'requested_amount' => '100.00',
            'terminal' => '1', 'created_by' => 'pay-prisma-cat', 'billing_confirmation' => $this->canonicalConfirmation(),
        ];
        $first = $service->createForPayCheckout($db, $this->legacyDb(false), $input);
        $second = $service->createForPayCheckout($db, $this->legacyDb(false), $input);

        Assert::same($first['ds_order'], $second['ds_order']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        $expiry = $db->query('SELECT EXPIRES_AT FROM redsys_payment_intent')->fetchColumn();
        Assert::same(true, is_string($expiry) && $expiry !== '');
    }

    public function testCanonicalPayRejectsChangedInstallmentWhilePreviousIntentIsPending(): void
    {
        $db = $this->freshCourseSif('20.00');
        $service = $this->service();
        $service->createForPayCheckout($db, $this->legacyDb(true), [
            'idpag' => 700, 'requested_amount' => '50.00',
            'terminal' => '1', 'created_by' => 'pay-prisma-cat', 'billing_confirmation' => $this->canonicalConfirmation(),
        ]);
        Assert::throws(SifException::class, function () use ($service, $db): void {
            $service->createForPayCheckout($db, $this->legacyDb(true), [
                'idpag' => 700, 'requested_amount' => '40.00',
                'terminal' => '1', 'created_by' => 'pay-prisma-cat', 'billing_confirmation' => $this->canonicalConfirmation(),
            ]);
        }, 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testCanonicalPayDoesNotReviveReviewedOrExpiredOrders(): void
    {
        foreach (['REVIEW', 'EXPIRED'] as $case) {
            $db = $this->freshCourseSif('20.00');
            $service = $this->service();
            $input = [
                'idpag' => 700, 'requested_amount' => '50.00',
                'terminal' => '1', 'created_by' => 'pay-prisma-cat', 'billing_confirmation' => $this->canonicalConfirmation(),
            ];
            $service->createForPayCheckout($db, $this->legacyDb(true), $input);
            if ($case === 'REVIEW') {
                $db->exec("UPDATE redsys_payment_intent SET STATUS='REVIEW'");
            } else {
                $db->exec("UPDATE redsys_payment_intent SET EXPIRES_AT='2020-01-01 00:00:00'");
            }
            Assert::throws(SifException::class, function () use ($service, $db, $input): void {
                $service->createForPayCheckout($db, $this->legacyDb(true), $input);
            }, 409);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        }
    }

    public function testCanonicalPayRejectsConflictingTerminalAndExplicitOrder(): void
    {
        $db = $this->freshCourseSif('20.00');
        $service = $this->service();
        $first = $service->createForPayCheckout($db, $this->legacyDb(false), [
            'idpag' => 700, 'requested_amount' => '100.00',
            'terminal' => '1', 'created_by' => 'pay-prisma-cat', 'billing_confirmation' => $this->canonicalConfirmation(),
        ]);
        foreach ([
            ['terminal' => '2'],
            ['ds_order' => '700000000098'],
        ] as $override) {
            Assert::throws(SifException::class, function () use ($service, $db, $override): void {
                $service->createForPayCheckout($db, $this->legacyDb(false), $override + [
                    'idpag' => 700, 'requested_amount' => '100.00',
                    'terminal' => '1', 'created_by' => 'pay-prisma-cat', 'billing_confirmation' => $this->canonicalConfirmation(),
                ]);
            }, 409);
        }
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }


    /** Stable trusted PAY fixture; unlike generic create(), canonical PAY requires confirmation. */
    private function canonicalConfirmation(): array
    {
        return [
            'billing' => [
                'name' => 'Persona destinataria', 'nif' => '12345678Z',
                'address' => 'Carrer de Proves 10', 'cp' => '17001',
                'city' => 'Girona', 'province' => 'Girona',
                'country' => 'ES', 'email' => 'factures@example.org',
            ],
            'payer' => [
                'name' => 'Persona pagadora', 'document' => '12345678Z',
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'confirmed_at' => gmdate('Y-m-d\\TH:i:s\\Z'),
        ];
    }

    public function testCanonicalPayRejectsChangedBillingOnRetry(): void
    {
        $db = $this->freshCourseSif('20.00');
        $service = $this->service();
        $input = [
            'idpag' => 700, 'requested_amount' => '100.00',
            'terminal' => '1', 'created_by' => 'pay-prisma-cat',
            'billing_confirmation' => $this->canonicalConfirmation(),
        ];
        $first = $service->createForPayCheckout($db, $this->legacyDb(false), $input);
        $changed = $input;
        $changed['billing_confirmation']['billing']['nif'] = 'B12345678';
        Assert::throws(SifException::class, function () use ($db, $service, $changed): void {
            $service->createForPayCheckout($db, $this->legacyDb(false), $changed);
        }, 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same($first['ds_order'], (string) $db->query('SELECT DS_ORDER FROM redsys_payment_intent')->fetchColumn());
    }

    public function testCanonicalPayRequiresBillingBeforeCreatingAnIntent(): void
    {
        $db = $this->freshCourseSif('20.00');
        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->createForPayCheckout($db, $this->legacyDb(false), [
                'idpag' => 700, 'requested_amount' => '100.00', 'terminal' => '1',
            ]);
        }, 422);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    private function service(bool $allowLegacyFixture = true): RedsysCoursePaymentIntentService
    {
        return new RedsysCoursePaymentIntentService(
            new LegacyCourseSnapshotRepository(),
            new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            ),
            new RedsysDsOrderGenerator(),
            sifBalance: new RedsysCourseSifBalanceGuard($allowLegacyFixture)
        );
    }

    private function usocService(): RedsysCoursePaymentIntentService
    {
        return new RedsysCoursePaymentIntentService(
            new LegacyCourseSnapshotRepository(),
            new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            ),
            new RedsysDsOrderGenerator(),
            usocPrices: new LegacyUsocPriceSnapshotResolver(),
            usocPayloads: new LegacyUsocInvoicePayloadBuilder(),
            usocCommercialStager: new UsocCommercialStager(new UuidGenerator())
        );
    }

    private function usocLegacyDb(
        string $studentAmount = '10.00',
        string $alreadyPaid = '0.00',
        int $validDesc = 1
    ): RedsysCourseIntentLegacySpyPdo {
        return new RedsysCourseIntentLegacySpyPdo([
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
            [['USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING', 'ENTITAT' => 'USOC']],
            [
                'NOM_CURS' => 'Comunicacio assertiva',
                'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20',
                'HORES' => 12,
                'ID_PREU' => 10,
            ],
            [[
                'ID_INSC' => 880, 'IDPAG' => 980, 'ID_PREU' => 10,
                'COURSE_YEAR' => 2026, 'COURSE_MONTH' => '06', 'COURSE_CODE' => 'COM',
                'CONTRACT_REF' => 'SYNTHETIC-UC014-USOC-CONTRACT',
                'APPROVAL_REF' => 'SYNTHETIC-UC014-USOC-APPROVAL', 'APPROVED_BY' => 'test-only',
                'APPROVED_AT' => '2026-01-01 00:00:00', 'VALID_UNTIL' => null,
                'REVOKED_QUOTE_ID' => null, 'BASE_AMOUNT' => '100.00',
                'DISCOUNT_AMOUNT' => '65.00', 'CONTRACT_AMOUNT' => '35.00',
                'STUDENT_AMOUNT' => '10.00', 'ENTITY_AMOUNT' => '25.00',
            ]],
            [['BASE_AMOUNT' => '100.00']],
        ]);
    }

    private function legacyDb(
        bool $fractional,
        string $contractTotal = '120.00',
        string $alreadyPaid = '20.00'
    ): RedsysCourseIntentLegacySpyPdo {
        return new RedsysCourseIntentLegacySpyPdo([
            [
                'ID' => 710,
                'ANY' => 2026,
                'MES' => '10',
                'CURS' => 'ABC',
                'NOM' => 'Persona',
                'COGNOMS' => 'Prova',
                'DNI' => '00000000T',
                'CORREU' => 'prova@example.invalid',
                'ADRECA' => 'Carrer prova',
                'Codi_Postal' => '17000',
                'Poblacio' => 'Girona',
                'FACTURA_RELACIONADA' => null,
                'A_PAGAR' => $contractTotal,
                'INSC CURS' => '0',
                'PAGAMENT' => $alreadyPaid,
                'FRACCIONAT' => $fractional ? 1 : 0,
                'FRACCIO' => '',
                'TIPUS_DESC' => 0,
                'VALID_DESC' => 1,
            ],
            [
                'NOM_CURS' => 'Curs de prova',
                'DATAI' => '2026-10-01',
                'DATAF' => '2026-10-31',
                'HORES' => 30,
            ],
        ]);
    }
}

final class RedsysCourseIntentLegacySpyPdo extends \PDO
{
    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysCourseIntentLegacySpyStatement($this);
    }

    public function nextRow(): mixed
    {
        return array_shift($this->rows) ?: false;
    }
}

final class RedsysCourseIntentLegacySpyStatement extends \PDOStatement
{
    public function __construct(private RedsysCourseIntentLegacySpyPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->db->nextRow();
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = $this->db->nextRow();

        return is_array($rows) ? $rows : [];
    }

}

