<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Repository\UsocStudentInvoiceLinkRepository;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\ManualPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualPaymentService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysUsocInvoiceService;
use Prisma\Sif\Service\UsocCaseReconciler;
use Prisma\Sif\Service\UsocEntityInvoiceService;
use Prisma\Sif\Service\UsocEntityPaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class UsocEndToEndFlowTest
{
    public function testStudentRetryEntityRetryPartialAndFinalPaymentReachSingleReconciledCase(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyFixture($db);
        $snapshot = (new LegacyUsocSnapshotRepository())->loadByIdpag($legacy, 980, '10.00', '90.00', 880);
        // Frozen postal confirmation is supplied by checkout, not invented
        // as a column on the historical WEB enrollment table.
        $snapshot['confirmed_billing'] = $this->studentBilling();
        $intentUuid = (new UuidGenerator())->generate();
        $db->beginTransaction();
        try {
            (new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->insert($db, [
                'uuid_intent' => $intentUuid, 'ds_order' => 'ORDERUSOC-E2E-980',
                'idpag' => 980, 'source_type' => 'USOC_ALUMNE', 'source_id' => '880',
                'expected_amount' => '10.00', 'currency' => 'EUR', 'terminal' => '1',
                'snapshot_json' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'status' => 'CREATED', 'created_by' => 'uc-013-e2e', 'expires_at' => null,
            ]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }

        $notifications = new RedsysNotificationRepository();
        $notifications->recordReceived(
            $db,
            'ORDERUSOC-E2E-980',
            980,
            '10.00',
            '0000',
            true,
            ['source' => 'uc-013-e2e'],
            'VALIDATED'
        );

        $cases = new UsocFinancingCaseRepository(new UuidGenerator());
        $studentService = new RedsysUsocInvoiceService(
            $notifications,
            new LegacyUsocSnapshotRepository(),
            new LegacyUsocInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db),
            $cases
        );

        $studentFirst = $studentService->issueFromIntentSnapshot($db, 'ORDERUSOC-E2E-980', $snapshot);
        $studentRetry = $studentService->issueFromIntentSnapshot($db, 'ORDERUSOC-E2E-980', $snapshot);

        Assert::same(false, $studentFirst['idempotency_reused']);
        Assert::same(true, $studentRetry['idempotency_reused']);
        Assert::same($studentFirst['uuid_factura'], $studentRetry['uuid_factura']);
        Assert::same($studentFirst['uuid_payment'], $studentRetry['uuid_payment']);

        $caseAfterStudent = $cases->findByInscriptionAndIdpag($db, 880, 980);
        Assert::same('PENDING_ENTITY_INVOICE', $caseAfterStudent['STATUS']);
        Assert::same($studentFirst['uuid_factura'], $caseAfterStudent['UUID_STUDENT_INVOICE']);
        Assert::same(null, $caseAfterStudent['UUID_ENTITY_INVOICE']);

        $entityService = new UsocEntityInvoiceService(
            new LegacyUsocSnapshotRepository(),
            new LegacyUsocInvoicePayloadBuilder(),
            IssueInvoiceTest::serviceFor($db),
            new UsocStudentInvoiceLinkRepository(),
            $cases
        );
        $entityInput = [
            'idpag' => 980,
            'id_insc' => 880,
            'student_amount' => '10.00',
            'amount' => '90.00',
            'student_invoice_uuid' => $studentFirst['uuid_factura'],
            'created_by' => 'uc-013-e2e',
            'correlation_id' => 'UC013-E2E-980',
            'billing' => [
                'name' => 'USOC E2E',
                'nif' => 'G00000000',
                'address' => 'Carrer Entitat 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'province' => 'Barcelona',
                'country' => 'ES',
                'email' => 'facturacio-usoc@example.test',
            ],
        ];

        $entityFirst = $entityService->issueEntityFromExplicitInput($db, $legacy, $entityInput);
        $entityRetry = $entityService->issueEntityFromExplicitInput($db, $legacy, $entityInput);

        Assert::same(false, $entityFirst['idempotency_reused']);
        Assert::same(true, $entityRetry['idempotency_reused']);
        Assert::same($entityFirst['uuid_factura'], $entityRetry['uuid_factura']);

        $caseAfterEntity = $cases->findByInscriptionAndIdpag($db, 880, 980);
        Assert::same('ENTITY_INVOICED', $caseAfterEntity['STATUS']);
        Assert::same($entityFirst['uuid_factura'], $caseAfterEntity['UUID_ENTITY_INVOICE']);

        $entityPaymentService = new UsocEntityPaymentService(
            $cases,
            new ManualPaymentService(
                new ManualPaymentInvoiceRepository(),
                new ManualPaymentPayloadBuilder(),
                RegisterPaymentTest::paymentServiceFor($db)
            ),
            new UsocCaseReconciler($cases)
        );

        $partial = $entityPaymentService->registerByEntityInvoiceUuid(
            $db,
            $entityFirst['uuid_factura'],
            [
                'amount' => '30.00',
                'movement_date' => '2026-09-30 09:00:00',
                'reference' => 'UC013-E2E-PARTIAL',
                'method' => 'TRANSFERENCIA',
            ]
        );
        Assert::same(false, $partial['reconciliation_pending']);
        Assert::same('ENTITY_PARTIAL', $partial['usoc_case']['STATUS']);
        Assert::same('PARTIAL', $partial['usoc_case']['ENTITY_PAYMENT_STATUS']);

        $completed = $entityPaymentService->registerByEntityInvoiceUuid(
            $db,
            $entityFirst['uuid_factura'],
            [
                'amount' => '60.00',
                'movement_date' => '2026-09-30 10:00:00',
                'reference' => 'UC013-E2E-FINAL',
                'method' => 'TRANSFERENCIA',
            ]
        );

        Assert::same(false, $completed['reconciliation_pending']);
        Assert::same('FINANCING_RECONCILED', $completed['usoc_case']['STATUS']);
        Assert::same('PAID', $completed['usoc_case']['STUDENT_PAYMENT_STATUS']);
        Assert::same('PAID', $completed['usoc_case']['ENTITY_PAYMENT_STATUS']);

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());
        Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());

        $studentOperation = $db->query(
            "SELECT UUID_OPERATION, UUID_INTENT, SOURCE_TYPE, SOURCE_ID, UUID_FACTURA
             FROM commercial_operation
             WHERE SOURCE_TYPE='USOC_ALUMNE'"
        )->fetch(\PDO::FETCH_ASSOC);
        $entityOperation = $db->query(
            "SELECT UUID_OPERATION, UUID_INTENT, SOURCE_TYPE, SOURCE_ID, UUID_FACTURA
             FROM commercial_operation
             WHERE SOURCE_TYPE='USOC_ENTITAT'"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same($intentUuid, $studentOperation['UUID_INTENT']);
        Assert::same('USOC_ALUMNE', $studentOperation['SOURCE_TYPE']);
        Assert::same('ID_INSC:880|IDPAG:980', $studentOperation['SOURCE_ID']);
        Assert::same($studentFirst['uuid_factura'], $studentOperation['UUID_FACTURA']);
        Assert::same('USOC_ENTITAT', $entityOperation['SOURCE_TYPE']);
        Assert::same(
            'ID_INSC:880|IDPAG:980|FACT_ALUMNE:' . $studentFirst['uuid_factura'],
            $entityOperation['SOURCE_ID']
        );
        Assert::same($entityFirst['uuid_factura'], $entityOperation['UUID_FACTURA']);
        Assert::same(
            false,
            $studentOperation['UUID_OPERATION'] === $entityOperation['UUID_OPERATION']
        );
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM usoc_financing_case')->fetchColumn());

        $finalCase = $cases->findByInscriptionAndIdpag($db, 880, 980);
        Assert::same('FINANCING_RECONCILED', $finalCase['STATUS']);
        Assert::same($studentFirst['uuid_factura'], $finalCase['UUID_STUDENT_INVOICE']);
        Assert::same($entityFirst['uuid_factura'], $finalCase['UUID_ENTITY_INVOICE']);
    }

    public function testRevokedQuoteCannotAuthorizeAnEntityObligation(): void
    {
        $db = TestDatabase::fresh(); $legacy = $this->legacyFixture($db);
        $legacy->exec('INSERT INTO usoc_enrollment_quote_revocation VALUES (1)');
        Assert::throws(\Prisma\Sif\Exception\SifException::class,
            fn () => (new LegacyUsocSnapshotRepository())->loadByIdpag($legacy, 980, '10.00', '90.00', 880), 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testAffiliateDiscountCannotBecomeEntityFinancing(): void
    {
        $db = TestDatabase::fresh(); $legacy = $this->legacyFixture($db);
        $legacy->exec("UPDATE inscripcions SET USOC_PAYMENT_MODEL='AFFILIATE_DISCOUNT'");
        Assert::throws(\Prisma\Sif\Exception\SifException::class,
            fn () => (new LegacyUsocSnapshotRepository())->loadByIdpag($legacy, 980, '10.00', '90.00', 880), 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
    }

    private function studentBilling(): array
    {
        return ['name'=>'Alumna USOC', 'nif'=>'12345678Z', 'address'=>'Carrer Alumna 10',
            'cp'=>'08002', 'city'=>'Barcelona', 'province'=>'Barcelona',
            'country'=>'ES', 'email'=>'alumna@example.test'];
    }

    private function legacyFixture(\PDO $sifDb): \PDO
    {
        return \Prisma\Sif\Tests\Support\UsocCheckoutWebFixture::create($sifDb);
    }
}
