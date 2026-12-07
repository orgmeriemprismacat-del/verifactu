<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Integration;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CreditCreationWorkflow;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\CreditCreationFixture as Fixture;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CreditCreationWorkflowTest
{
    public function testPreviewConfirmRecoverAreAtomicAndDoNotGenerateAnotherFiscalOrBankEntry(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db); $service = $this->service($db);
        $preview = $service->run(Fixture::actor(), $input);
        Assert::same('PREVIEWED', $preview['state']);
        Assert::same('80.00', $preview['proposal']['available']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        $result = $service->run(Fixture::actor(), $this->confirmation($preview));
        Assert::same('COMPLETED', $result['state']); Assert::same(false, $result['idempotency_reused']);
        $retry = $service->run(Fixture::actor(), $this->confirmation($preview));
        Assert::same(true, $retry['idempotency_reused']); Assert::same($result['uuid_credit'], $retry['uuid_credit']);
        $status = $service->run(Fixture::actor(), ['action' => 'credit_status', 'case_id' => $preview['case_id']]);
        Assert::same($result['uuid_credit'], $status['uuid_credit']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same('B12345678', $db->query('SELECT HOLDER_NIF_CIF FROM credit_balance')->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE='CREDIT_BALANCE_CREATE'")->fetchColumn());
        Assert::same(['REQUESTED','SUCCEEDED','REQUESTED','REUSED'], $db->query("SELECT RESULT FROM payment_action_event WHERE ACTION='CREATE' ORDER BY ID")->fetchAll(PDO::FETCH_COLUMN));
        $case = json_decode($db->query("SELECT CHANGESET_JSON FROM sif_audit_event WHERE ACTION='CREDIT_CREATION_COMPLETED'")->fetchColumn(), true)['case'];
        Assert::same('ACCOUNTING_APPROVED', $case['ownership_approval']['evidence_source']);
        Assert::same('secretaria', $case['ownership_approval']['verified_by']);
    }

    public function testChangedHolderOrAmountCannotCreateAnotherCreditForTheSameRight(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db); $service = $this->service($db);
        $preview = $service->run(Fixture::actor(), $input);
        $service->run(Fixture::actor(), $this->confirmation($preview));
        $input['holder_nif_cif'] = '12345678Z';
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $input), 409);
        $bad = $this->confirmation($preview); $bad['amount'] = '1.00';
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $bad), 422);
        $bad = $this->confirmation($preview); $bad['preview_hash'] = str_repeat('0',64);
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $bad), 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
    }

    public function testRolesFlagsAndApproverAreRevalidatedOnEveryCommand(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db); $service = $this->service($db);
        $preview = $service->run(Fixture::actor(), $input);
        $actor = Fixture::actor(); $actor['roles'] = ['LECTURA'];
        Assert::throws(SifException::class, fn () => $service->run($actor, $this->confirmation($preview)), 403);
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor('altra-secretaria'), $this->confirmation($preview)), 403);
        $config = Fixture::config(); $config['credit_creation']['enabled'] = false;
        Assert::throws(SifException::class, fn () => (new CreditCreationWorkflow($db, $config))->run(Fixture::actor(), $input), 403);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
    }

    public function testPartialPaymentDoesNotTurnUnpaidRectifiedDebtIntoCash(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db, '50.00'); $service = $this->service($db);
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $input), 409);
        $input['amount'] = '10.00'; $preview = $service->run(Fixture::actor(), $input);
        Assert::same('10.00', $preview['proposal']['available']);
        Assert::same('10.00', $service->run(Fixture::actor(), $this->confirmation($preview))['import_disponible']);
    }

    public function testUnrelatedRectificationAndMissingOwnershipConsentAreRejected(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db); $service = $this->service($db);
        foreach (['ownership_confirmed', 'consent_confirmed'] as $field) {
            $bad = $input; $bad[$field] = false;
            Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $bad), 422);
        }
        $input['uuid_factura_rectificativa'] = $input['uuid_factura_origen'];
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $input), 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
    }

    public function testSnapshotChangeAndForeignEnrollmentCannotCommit(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db); $service = $this->service($db);
        $bad = $input; $bad['source_enrollment_id'] = 11;
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $bad), 409);
        $preview = $service->run(Fixture::actor(), $input);
        // Synthetic change of confirmed receipt state after preview; no production record is touched.
        $db->exec("UPDATE payment_transaction SET ESTAT='PENDING'");
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $this->confirmation($preview)), 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
    }

    public function testRequiredOperationalAuditFailureRollsBackCreditAndDecision(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db); $service = $this->service($db);
        $preview = $service->run(Fixture::actor(), $input);
        $db->exec("CREATE TRIGGER uc029_test_reject_operational BEFORE INSERT ON operational_event FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic mandatory audit failure'");
        try {
            Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $this->confirmation($preview)), 503);
        } finally { $db->exec('DROP TRIGGER uc029_test_reject_operational'); }
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='CREDIT_CREATE'")->fetchColumn());
        Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='CREDIT_CREATION_COMPLETED'")->fetchColumn());
        Assert::same('PREVIEWED', $service->run(Fixture::actor(), ['action'=>'credit_status', 'case_id'=>$preview['case_id']])['state']);
        Assert::same('COMPLETED', $service->run(Fixture::actor(), $this->confirmation($preview))['state']);
    }

    public function testManualReviewPreservesMoneyAndDoesNotExpireOldCredit(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db); $service = $this->service($db);
        $preview = $service->run(Fixture::actor(), $input); $credit = $service->run(Fixture::actor(), $this->confirmation($preview));
        $db->exec("UPDATE credit_balance SET REVIEW_AFTER='2020-01-01'");
        Assert::same(1, count($service->run(Fixture::actor(), ['action'=>'review_credits'])['credits']));
        $result = $service->run(Fixture::actor(), ['action'=>'review_credit', 'uuid_credit'=>$credit['uuid_credit'],
            'review_after'=>'2035-01-01', 'review_evidence_ref'=>'REVISIO-UC029-001']);
        Assert::same('ACTIVE', $result['estat']); Assert::same('80.00', $result['import_disponible']);
        Assert::same([], $service->run(Fixture::actor(), ['action'=>'review_credits'])['credits']);
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='CREDIT_MANUALLY_REVIEWED'")->fetchColumn());
    }

    public function testDraftCanBeCorrectedButPreviousConfirmationCannotBeUsed(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db); $service = $this->service($db);
        $first = $service->run(Fixture::actor(), $input);
        $input['holder_name'] = 'Titular corregit amb la mateixa prova';
        $latest = $service->run(Fixture::actor(), $input);
        Assert::same($first['case_id'], $latest['case_id']);
        Assert::notSame($first['preview_hash'], $latest['preview_hash']);
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $this->confirmation($first)), 409);
        Assert::same('COMPLETED', $service->run(Fixture::actor(), $this->confirmation($latest))['state']);
    }

    public function testRecordedRefundAndCreditShareTheSameAvailableRight(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db); $service = $this->service($db);
        $refunds = new \Prisma\Sif\Service\ManualRefundService(
            new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository(), new \Prisma\Sif\Service\ManualRefundPayloadBuilder(),
            RegisterPaymentTest::paymentServiceFor($db));
        $refunds->registerByUuid($db, $input['uuid_factura_origen'], ['idempotency_key'=>'UC029-REFUND-20',
            'amount'=>'20.00', 'movement_date'=>'2026-10-10', 'reference'=>'UC029-REFUND-BANK', 'source_enrollment_id'=>10]);
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $input), 409);
        $input['amount'] = '60.00';
        $preview = $service->run(Fixture::actor(), $input);
        Assert::same('60.00', $preview['proposal']['available']);
        Assert::same('60.00', $service->run(Fixture::actor(), $this->confirmation($preview))['import_disponible']);
    }

    public function testRejectedFiscalStateCannotBeMonetizedAfterPreview(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db); $service = $this->service($db);
        $preview = $service->run(Fixture::actor(), $input);
        $db->exec("UPDATE factura SET ESTAT_AEAT='REJECTED'");
        $db->exec("UPDATE factura_registres SET ESTAT_AEAT='REJECTED'");
        Assert::throws(SifException::class, fn () => $service->run(Fixture::actor(), $this->confirmation($preview)), 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
    }

    private function service(PDO $db): CreditCreationWorkflow { return new CreditCreationWorkflow($db, Fixture::config()); }
    private function confirmation(array $preview): array { return ['action'=>'confirm_credit', 'case_id'=>$preview['case_id'], 'preview_hash'=>$preview['preview_hash']]; }
}
