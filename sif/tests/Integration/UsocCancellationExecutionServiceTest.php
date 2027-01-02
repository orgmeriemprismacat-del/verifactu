<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentCancellationEventRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Repository\UsocLifecycleExecutionRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\EnrollmentCancellationFundReconciliationService;
use Prisma\Sif\Service\ManualRefundPayloadBuilder;
use Prisma\Sif\Service\ManualRefundService;
use Prisma\Sif\Service\UsocCancellationExecutionService;
use Prisma\Sif\Service\RectificationDecisionFingerprint;
use Prisma\Sif\Service\RectificationCommandService;
use Prisma\Sif\Service\UsocCancellationFiscalCommandBridge;
use Prisma\Sif\Service\InternalRectificationScopeResolver;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\FiscalCorrectionApprovalService;
use Prisma\Sif\Service\FiscalCorrectionSourceGuard;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\FiscalRectificationTypeCompatibility;
use Prisma\Sif\Service\InternalFiscalCorrectionScopeResolver;
use Prisma\Sif\Service\UsocCancellationRecoveryInspector;
use Prisma\Sif\Service\UsocLifecycleGuardService;
use Prisma\Sif\Service\UsocLifecyclePlanService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class UsocCancellationExecutionServiceTest
{
    public function testFiscalProposalReturnsExactCorrectionForEachPayerWithoutMutation(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $proposal = $this->service($db)->fiscalProposal(
            $db, 880, 980, 'uc013-proposal-880',
            'secretaria-test', $this->executionInput()
        );

        Assert::same(true, $proposal['ok']);
        Assert::same(true, $proposal['read_only']);
        Assert::same($student['uuid_factura'], $proposal['payers']['student']['invoice_uuid']);
        Assert::same($entity['uuid_factura'], $proposal['payers']['entity']['invoice_uuid']);
        Assert::same('-75.00', $proposal['payers']['student']['correction']['amount']);
        Assert::same('-25.00', $proposal['payers']['entity']['correction']['amount']);
        Assert::same('DIFERENCIES', $proposal['payers']['entity']['correction']['mode']);
        Assert::same(true, str_contains(
            $proposal['payers']['student']['correction']['reference'], 'ROLE:STUDENT|RECT'
        ));
        Assert::same(true, $proposal['payers']['entity']['requires_uc74_approval']);

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
    }

    public function testCancellationHumanApprovalRecoversOnlyMatchingPayer():void
    {
        [$db]=$this->caseWithStudentPaidAndEntityPartiallyPaid();
        $request='cancel-fiscal-880';
        $proposal=$this->service($db)->fiscalProposal($db,880,980,$request,'secretaria-test',$this->executionInput());
        $service=new \Prisma\Sif\Service\UsocCourseChangeFiscalApprovalService($db,[
            'env'=>'test','fiscal_correction'=>['enabled'=>true,'policy_version'=>'UC074-TEST-2026-10','write_roles'=>['ADMIN']]]);
        $actor=['actor_id'=>'secretaria-test','roles'=>['ADMIN'],'request_id'=>'test-approval'];
        $read=['payer_role'=>'student'];
        $reason='BAIXA_SOLLICITADA';
        $preview=$service->cancellation($actor,$proposal,$read,$reason,true);
        Assert::same(null,$preview['approval']);
        $input=$read+['proposal_fingerprint'=>$preview['proposal_fingerprint'],'invoice_type'=>'R4',
            'legal_basis'=>'UC074 test-only human-selected rectification basis',
            'business_facts'=>'Synthetic cancellation with independent payer invoice and confirmed enrollment'];
        Assert::throws(\Prisma\Sif\Exception\SifException::class,fn()=>$service->cancellation($actor,$proposal,
            ['proposal_fingerprint'=>str_repeat('0',64)]+$input,$reason,false),409);
        $approved=$service->cancellation($actor,$proposal,$input,$reason,false);
        $again=$service->cancellation($actor,$proposal,$read,$reason,true);
        Assert::same($approved['approval']['decision_event_uuid'],$again['approval']['decision_event_uuid']);
        Assert::same(null,$service->cancellation($actor,$proposal,['payer_role'=>'entity'],$reason,true)['approval']);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
    }

    public function testCancellationExecutesPerPayerAndRetryDoesNotDuplicateFiscalOrEconomicEffects(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();

        $service = $this->service($db);
        $input = $this->approvedExecutionInput(
            $db, $student, $entity, 'uc013-cancel-880-1'
        );

        $first = $service->execute(
            $db,
            880,
            980,
            'uc013-cancel-880-1',
            'secretaria-test',
            ['ADMIN'],
            $input
        );
        $retry = $service->execute(
            $db,
            880,
            980,
            'uc013-cancel-880-1',
            'secretaria-test',
            ['ADMIN'],
            $input
        );

        Assert::same(true, $first['ok']);
        Assert::same(true, $first['requires_follow_up']);
        Assert::same(true, $first['requires_bank_reconciliation']);
        Assert::same(false, $first['bank_settlement_verified']);
        Assert::same(false, $first['payers']['student']['bank_settlement_verified']);
        Assert::same(false, $first['payers']['entity']['bank_settlement_verified']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $retry['idempotency_reused']);
        Assert::same(
            $first['payers']['student']['uuid_rectifying_invoice'],
            $retry['payers']['student']['uuid_rectifying_invoice']
        );
        Assert::same(
            $first['payers']['entity']['uuid_refund_payment'],
            $retry['payers']['entity']['uuid_refund_payment']
        );

        Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(
            2,
            (int) $db->query(
                "SELECT COUNT(*) FROM factura_rectificacio WHERE MODE_RECTIFICACIO = 'DIFERENCIES'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM factura WHERE TIPUS_SERIE = 'R' AND TOTAL = -75.00"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM factura WHERE TIPUS_SERIE = 'R' AND TOTAL = -25.00"
            )->fetchColumn()
        );
        Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE LIKE 'USOC_CANCELLATION_%'"
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM operational_event
             WHERE OPERATION_TYPE LIKE 'USOC_CANCELLATION_%'
               AND STATUS = 'COMPLETED_WITH_PENDING'"
        )->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM enrollment_cancellation_event')->fetchColumn());

        Assert::same('COMPLETED', (string) $db->query(
            'SELECT STATE FROM usoc_lifecycle_execution'
        )->fetchColumn());
        Assert::same('RECTIFIED', (string) $db->query(
            'SELECT ESTAT_FACTURA FROM factura WHERE UUID_FACTURA = ' . $db->quote($student['uuid_factura'])
        )->fetchColumn());
        Assert::same('RECTIFIED', (string) $db->query(
            'SELECT ESTAT_FACTURA FROM factura WHERE UUID_FACTURA = ' . $db->quote($entity['uuid_factura'])
        )->fetchColumn());

        $refundTotal = (string) $db->query(
            "SELECT COALESCE(SUM(IMPORT), 0) FROM payment_transaction WHERE TIPUS_MOVIMENT = 'REFUND'"
        )->fetchColumn();
        Assert::same('85.00', number_format((float) $refundTotal, 2, '.', ''));

        Assert::same('75.00', $first['payers']['student']['refund_amount']);
        Assert::same('10.00', $first['payers']['entity']['refund_amount']);
        Assert::same('R4', $first['payers']['student']['fiscal_invoice_type']);
        Assert::same('R1', $first['payers']['entity']['fiscal_invoice_type']);
        Assert::same(true, (bool) ($first['payers']['student']['uc005_preview_fingerprint'] ?? false));
        Assert::same(true, (bool) ($first['payers']['entity']['uc005_preview_fingerprint'] ?? false));
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event
             WHERE ACTION = 'RECTIFICATION_CONFIRM' AND RESULT = 'SUCCEEDED'"
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'RECTIFICATION_PREVIEW'"
        )->fetchColumn());
        // InvoiceService owns one PDF job per invoice, including on replay.
        $jobs = $db->query(
            "SELECT UUID_FACTURA, DOCUMENT_TYPE FROM document_job
             WHERE UUID_FACTURA IN (SELECT UUID_FACTURA FROM factura WHERE TIPUS_SERIE = 'R')"
        )->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same(2, count($jobs));
        $byInvoice = array_column($jobs, 'DOCUMENT_TYPE', 'UUID_FACTURA');
        foreach (['student', 'entity'] as $payer) {
            Assert::same('PDF', $byInvoice[$first['payers'][$payer]['uuid_rectifying_invoice']]);
        }
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM factura WHERE TIPUS_FACTURA = 'R4'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM factura WHERE TIPUS_FACTURA = 'R1' AND TIPUS_SERIE = 'R'"
        )->fetchColumn());
        Assert::same(4, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','REFUND_EXIT')"
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'REFUND_EXIT'"
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement_provenance p
             JOIN enrollment_fund_movement exits ON exits.UUID_MOVEMENT = p.UUID_MOVEMENT
             JOIN enrollment_fund_movement sources ON sources.UUID_MOVEMENT = p.UUID_SOURCE_MOVEMENT
             WHERE exits.MOVEMENT_TYPE = 'REFUND_EXIT'
               AND sources.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
               AND sources.UUID_FACTURA = exits.UUID_FACTURA
               AND exits.ID_INSC_ORIGEN = 880"
        )->fetchColumn());

        $inspection = (new UsocCancellationRecoveryInspector())->inspect(
            $db, 'uc013-cancel-880-1'
        );
        Assert::same('COMPLETED', $inspection['state']);
        Assert::same(true, $inspection['requires_manual_reconciliation']);
        Assert::same(true, $inspection['requires_bank_reconciliation']);
        Assert::same([], $inspection['warnings']);
        foreach (['student', 'entity'] as $payer) {
            Assert::same(true, $inspection['payer_evidence'][$payer]['fund_origin_provenance_verified']);
            Assert::same(true, $inspection['payer_evidence'][$payer]['refund_allocation_and_exit_verified']);
            Assert::same(true, $inspection['payer_evidence'][$payer]['rectification_source_and_amount_verified']);
            Assert::same(true, $inspection['payer_evidence'][$payer]['fiscal_alta_record_verified']);
            Assert::same(true, $inspection['payer_evidence'][$payer]['refund_matches_approved_amount']);
            Assert::same(1, $inspection['payer_evidence'][$payer]['refund_exit_count']);
            Assert::same(true, $inspection['payer_evidence'][$payer]['uc74_approval_source_verified']);
            Assert::same(
                $inspection['payer_evidence'][$payer]['uc74_approved_invoice_type'],
                $inspection['payer_evidence'][$payer]['issued_rectification_type']
            );
            Assert::same(false, $inspection['payer_evidence'][$payer]['bank_settlement_verified']);
        }
    }

    public function testInspectorFlagsInvalidatedUc074SourceFingerprint(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-inspection-fiscal-source-changed';
        $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        // Simulate source corruption AFTER both fiscal confirmations, only
        // within the isolated test DB. The inspector must not call an earlier
        // UC-074 event valid merely because its UUID and R type match.
        $stmt = $db->prepare('UPDATE factura SET TOTAL = TOTAL + 1 WHERE UUID_FACTURA = ?');
        $stmt->execute([$student['uuid_factura']]);

        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(false, $inspection['payer_evidence']['student']['uc74_approval_source_verified']);
        Assert::same(
            true, in_array(
                'student:UC074_APPROVAL_MISSING_OR_WRONG_SOURCE',
                $inspection['warnings'], true
            )
        );
        Assert::same(true, $inspection['requires_manual_reconciliation']);
    }

    public function testInspectorRejectsRectificationWithoutValidFiscalAltaPayload(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-inspect-rectification-alta-payload';
        $result = $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        // Alter the fiscal JSON only in the isolated disposable test DB.
        // The rectification invoice and its origin link still exist, but
        // there is no valid RegistroAlta payload to attest.
        $stmt = $db->prepare(
            'UPDATE factura_registres SET PAYLOAD_JSON = ?
             WHERE UUID_FACTURA = ?'
        );
        $stmt->execute([
            json_encode(['aeat' => ['type' => 'UNKNOWN']], JSON_THROW_ON_ERROR),
            $result['payers']['entity']['uuid_rectifying_invoice'],
        ]);

        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(
            false,
            $inspection['payer_evidence']['entity']['fiscal_alta_record_verified']
        );
        Assert::same(true, in_array(
            'entity:RECTIFICATION_FISCAL_ALTA_MISSING_OR_INVALID',
            $inspection['warnings'], true
        ));
        Assert::same(true, $inspection['requires_manual_reconciliation']);
    }

    public function testInspectorDetectsRectifyingInvoiceWithWrongDeltaAmount(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-inspect-fiscal-amount-mismatch';
        $result = $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        $stmt = $db->prepare(
            'UPDATE factura SET TOTAL = ? WHERE UUID_FACTURA = ?'
        );
        $stmt->execute(['-24.00', $result['payers']['entity']['uuid_rectifying_invoice']]);

        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(
            false, $inspection['payer_evidence']['entity']['rectification_source_and_amount_verified']
        );
        Assert::same(true, in_array(
            'entity:RECTIFICATION_SOURCE_OR_AMOUNT_MISMATCH',
            $inspection['warnings'], true
        ));
    }

    public function testInspectorDetectsRefundDifferingFromRecordedDecision(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-inspect-refund-authorized-amount';
        $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        // Isolated test: corrupt the stored decision, leaving the financial
        // ledger self-consistent. Inspector must check *both* authorizations.
        $row = $db->query(
            'SELECT REQUEST_JSON FROM usoc_lifecycle_execution'
        )->fetchColumn();
        $request = json_decode((string) $row, true, 512, JSON_THROW_ON_ERROR);
        $request['entity']['refund_amount'] = '9.00';
        $stmt = $db->prepare(
            'UPDATE usoc_lifecycle_execution SET REQUEST_JSON = ? WHERE REQUEST_ID = ?'
        );
        $stmt->execute([
            json_encode($request, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $requestId,
        ]);

        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(false, $inspection['payer_evidence']['entity']['refund_matches_approved_amount']);
        Assert::same(false, $inspection['payer_evidence']['entity']['refund_allocation_and_exit_verified']);
        Assert::same(true, in_array(
            'entity:REFUND_AMOUNT_DIFFERS_FROM_APPROVED_DECISION',
            $inspection['warnings'], true
        ));
    }

    public function testInspectorFlagsUnexpectedMoneyAndFiscalSideEffects(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-inspect-unexpected-effects';
        $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        $row = $db->query(
            'SELECT REQUEST_JSON FROM usoc_lifecycle_execution'
        )->fetchColumn();
        $request = json_decode((string) $row, true, 512, JSON_THROW_ON_ERROR);
        $request['student']['fiscal_action'] = 'NO_FISCAL_EFFECT';
        $request['student']['economic_action'] = 'NO_REFUND';
        $stmt = $db->prepare(
            'UPDATE usoc_lifecycle_execution SET REQUEST_JSON = ? WHERE REQUEST_ID = ?'
        );
        $stmt->execute([
            json_encode($request, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $requestId,
        ]);

        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(true, in_array(
            'student:UNEXPECTED_RECTIFICATION_FOR_DECISION',
            $inspection['warnings'], true
        ));
        Assert::same(true, in_array(
            'student:UNEXPECTED_REFUND_FOR_DECISION',
            $inspection['warnings'], true
        ));
        Assert::same(true, $inspection['requires_manual_reconciliation']);
    }

    public function testInspectorRejectsMultipleOriginalInvoiceLinksForOneUsocRectification(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-inspect-ambiguous-rectification-source';
        $result = $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        // The SQL schema enforces UNIQUE(rectification,original), NOT a
        // unique rectification: an extra distinct original can be attached.
        $stmt = $db->prepare(
            'INSERT INTO factura_rectificacio
             (UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA,
              MOTIU, MODE_RECTIFICACIO, DETAILS)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $result['payers']['student']['uuid_rectifying_invoice'],
            $entity['uuid_factura'],
            'TEST_SECOND_SOURCE',
            'DIFERENCIES',
            'Synthetic cross-invoice link must trigger review',
        ]);

        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(
            false, $inspection['payer_evidence']['student']['rectification_source_and_amount_verified']
        );
        Assert::same(true, in_array(
            'student:RECTIFICATION_SOURCE_OR_AMOUNT_MISMATCH',
            $inspection['warnings'], true
        ));
    }

    public function testInspectorRejectsWrongPaymentAllocationType(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-inspect-refund-allocation-type';
        $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        $stmt = $db->prepare(
            "UPDATE payment_allocation pa
             INNER JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             SET pa.TIPUS_ASSIGNACIO = 'INVOICE_PAYMENT'
             WHERE pt.TIPUS_MOVIMENT = 'REFUND'
               AND pa.UUID_FACTURA = ?"
        );
        $stmt->execute([$entity['uuid_factura']]);

        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(
            false, $inspection['payer_evidence']['entity']['refund_allocation_and_exit_verified']
        );
        Assert::same(true, in_array(
            'entity:REFUND_ALLOCATION_OR_EXIT_TOTAL_MISMATCH',
            $inspection['warnings'], true
        ));
    }

    public function testInspectorCatchesIncorrectRefundAllocationEvenWhenFundSourcesBalance(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-inspect-refund-allocations';
        $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        // Deliberate isolated-test corruption: economic ledger remains 10 EUR,
        // but only 9 EUR remains allocated to the entity source invoice.
        $stmt = $db->prepare(
            "UPDATE payment_allocation pa
             INNER JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             SET pa.IMPORT_ASSIGNAT = '9.00'
             WHERE pt.TIPUS_MOVIMENT = 'REFUND'
               AND pa.UUID_FACTURA = ?"
        );
        $stmt->execute([$entity['uuid_factura']]);

        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(
            false, $inspection['payer_evidence']['entity']['refund_allocation_and_exit_verified']
        );
        Assert::same(
            true, in_array(
                'entity:REFUND_ALLOCATION_OR_EXIT_TOTAL_MISMATCH',
                $inspection['warnings'], true
            )
        );
        Assert::same(true, $inspection['requires_manual_reconciliation']);
    }

    public function testRecoveryInspectorRejectsGloballyOverConsumedOriginalFundLot(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-overconsumed-direct-source';
        $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        // A source of 74 EUR cannot cover the recorded 75 EUR CONSUMES edge,
        // even when the REFUND payment/allocation and exit agree on 75 EUR.
        $stmt = $db->prepare(
            "UPDATE enrollment_fund_movement
             SET IMPORT = '74.00'
             WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
               AND UUID_FACTURA = ?"
        );
        $stmt->execute([$student['uuid_factura']]);

        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(
            false, $inspection['payer_evidence']['student']['fund_origin_provenance_verified']
        );
        Assert::same(true, in_array(
            'student:REFUND_PROVENANCE_INCOMPLETE_OR_WRONG_OWNER',
            $inspection['warnings'], true
        ));
    }

    public function testRecoveryInspectorRejectsUnconfirmedOriginalCharge(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-unconfirmed-charge-origin';
        $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        // Isolated corruption after the refund: source provenance still
        // references the payment, but it no longer establishes real funds.
        $stmt = $db->prepare(
            "UPDATE payment_transaction pt
             INNER JOIN payment_allocation pa
                ON pa.UUID_PAYMENT = pt.UUID_PAYMENT
             SET pt.ESTAT = 'PENDING'
             WHERE pt.TIPUS_MOVIMENT = 'CHARGE'
               AND pa.UUID_FACTURA = ?"
        );
        $stmt->execute([$student['uuid_factura']]);

        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(
            false, $inspection['payer_evidence']['student']['fund_origin_provenance_verified']
        );
        Assert::same(true, in_array(
            'student:REFUND_PROVENANCE_INCOMPLETE_OR_WRONG_OWNER',
            $inspection['warnings'], true
        ));
    }

    public function testInspectorRejectsRefundExitInWrongCurrency(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-inspect-refund-exit-currency';
        $result = $this->service($db)->execute(
            $db, 880, 980, $requestId,
            'secretaria-test', ['ADMIN'],
            $this->approvedExecutionInput($db, $student, $entity, $requestId)
        );

        $stmt = $db->prepare(
            "UPDATE enrollment_fund_movement m
             SET m.CURRENCY = 'USD'
             WHERE m.MOVEMENT_TYPE = 'REFUND_EXIT'
               AND m.UUID_PAYMENT = ?"
        );
        $stmt->execute([$result['payers']['entity']['uuid_refund_payment']]);
        $inspection = (new UsocCancellationRecoveryInspector())->inspect($db, $requestId);
        Assert::same(false, $inspection['payer_evidence']['entity']['fund_origin_provenance_verified']);
        Assert::same(true, in_array(
            'entity:REFUND_EXIT_WRONG_ORIGIN',
            $inspection['warnings'], true
        ));
        Assert::same(true, $inspection['requires_manual_reconciliation']);
    }

    public function testInspectorRejectsProvenanceLotWithWrongCurrency(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $input = $this->approvedExecutionInput(
            $db, $student, $entity, 'uc013-inspection-currency-corrupted'
        );
        $this->service($db)->execute(
            $db, 880, 980, 'uc013-inspection-currency-corrupted',
            'secretaria-test', ['ADMIN'], $input
        );

        // Corrupt a source lot ONLY in the isolated test database: a matching
        // invoice and amount cannot compensate for an invalid currency.
        $stmt = $db->prepare(
            "UPDATE enrollment_fund_movement SET CURRENCY = 'USD'
             WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION' AND UUID_FACTURA = ?"
        );
        $stmt->execute([$student['uuid_factura']]);
        $inspection = (new UsocCancellationRecoveryInspector())->inspect(
            $db, 'uc013-inspection-currency-corrupted'
        );
        Assert::same(
            false, $inspection['payer_evidence']['student']['fund_origin_provenance_verified']
        );
        Assert::same(
            true,
            in_array(
                'student:REFUND_PROVENANCE_INCOMPLETE_OR_WRONG_OWNER',
                $inspection['warnings'], true
            )
        );
        Assert::same(true, $inspection['requires_manual_reconciliation']);
    }

    public function testPreflightRejectsSpentSourceFundsBeforeAnyFiscalMutation(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();

        // Original CHARGEs stay CONFIRMED, but some of the student's source lot
        // has been used in A->B. The pooled enrollment amount is not a valid
        // per-invoice refund entitlement.
        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        (new EnrollmentCancellationFundReconciliationService(
            $db, new InvoiceReadRepository(), $funds
        ))->reconcile(880, [
            ['uuid_factura' => $student['uuid_factura']],
            ['uuid_factura' => $entity['uuid_factura']],
        ], 'USOC-TEST-PREFLIGHT');
        (new \Prisma\Sif\Database\TransactionRunner($db))->run(
            fn () => $funds->insertOrReuseInternalTransfer($db, [
                'idempotency_key' => 'USOC|TEST|TRANSFER|880|881',
                'order' => 1,
                'id_insc_origin' => 880,
                'id_insc_destination' => 881,
                'amount' => '10.00',
                'correlation_id' => 'USOC-TEST-SPENT-FUNDS',
            ])
        );

        $input = $this->approvedExecutionInput(
            $db, $student, $entity, 'uc013-spent-funds-preflight'
        );
        Assert::throws(SifException::class, fn () =>
            $this->service($db)->execute(
                $db, 880, 980, 'uc013-spent-funds-preflight',
                'secretaria-test', ['ADMIN'], $input
            ), 409);

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT = 'REFUND'"
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'REFUND_EXIT'"
        )->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
    }

    public function testMalformedSecondPayerRefundIsRejectedBeforeFirstRectification(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $input = $this->approvedExecutionInput(
            $db, $student, $entity, 'uc013-invalid-refund-before-fiscal'
        );
        $input['entity']['refund_reference'] = str_repeat('X', 121);

        Assert::throws(SifException::class, fn () =>
            $this->service($db)->execute(
                $db, 880, 980, 'uc013-invalid-refund-before-fiscal',
                'secretaria-test', ['ADMIN'], $input
            ), 422);

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT = 'REFUND'"
        )->fetchColumn());
    }

    public function testAlreadyRectifiedUsocPayerCannotBeCancelledAgainAsNoFiscalEffect(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();

        $stmt = $db->prepare(
            "UPDATE factura SET ESTAT_FACTURA = 'RECTIFIED' WHERE UUID_FACTURA = ?"
        );
        $stmt->execute([$student['uuid_factura']]);

        $input = $this->executionInput();
        $input['student']['fiscal_action'] = 'NO_FISCAL_EFFECT';
        $input['student']['fiscal_reason'] =
            'Already rectified invoice requires existing-history reconciliation';
        $input['student']['economic_action'] = 'NO_REFUND';
        $input['student']['economic_reason'] = 'Manual review of previous refund and status';

        Assert::throws(SifException::class, fn () =>
            $this->service($db)->fiscalProposal(
                $db, 880, 980, 'uc013-already-rectified-student',
                'secretaria-test', $input
            ), 409);
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM usoc_lifecycle_execution'
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM factura_rectificacio'
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='REFUND'"
        )->fetchColumn());
    }

    public function testSameSourceInvoiceForBothUsocPayersIsRejectedBeforeMutation(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();

        // The schema has two distinct unique indexes, not a cross-column
        // exclusion: explicitly exercise the case-level invariant.
        $db->exec(
            'UPDATE usoc_financing_case
             SET UUID_ENTITY_INVOICE = UUID_STUDENT_INVOICE
             WHERE ID_INSC = 880 AND IDPAG = 980'
        );

        Assert::throws(SifException::class, fn () =>
            $this->service($db)->fiscalProposal(
                $db, 880, 980, 'uc013-both-payers-same-invoice',
                'secretaria-test', $this->executionInput()
            ), 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testInvalidEntityFiscalPreviewBlocksBothRectificationsAndRefunds(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();

        // UC074 now validates the fiscal payload before authorizing UC005.
        $stmt = $db->prepare('UPDATE factura SET IVA_REGIM = ? WHERE UUID_FACTURA = ?');
        $stmt->execute(['GENERAL', $entity['uuid_factura']]);
        $error = Assert::throws(SifException::class, fn () =>
            $this->approvedExecutionInput($db, $student, $entity, 'uc013-second-payer-fiscal-failure'), 422);
        Assert::stringContainsString('explicit fiscal block', $error->getMessage());

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT = 'REFUND'"
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'REFUND_EXIT'"
        )->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'RECTIFICATION_PREVIEW'"
        )->fetchColumn());
    }

    public function testDurableClaimAndPayerCheckpointBlockSpeculativeReplay(): void
    {
        [$db] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $executions = new UsocLifecycleExecutionRepository(new UuidGenerator());

        $db->beginTransaction();
        $executions->begin(
            $db, 'uc013-crash-checkpoint', 'USOC|CANCELLATION|ID_INSC:880',
            880, 980, 'CANCELLATION', 'secretaria-test', ['ADMIN'],
            ['synthetic' => 'crash'], ['synthetic' => 'case']
        );
        $db->commit();

        $db->beginTransaction();
        $executions->claimForExecution($db, 'uc013-crash-checkpoint');
        $executions->checkpointPayer(
            $db, 'uc013-crash-checkpoint', 'student',
            [
                'phase' => 'FISCAL_REQUESTED',
                'invoice_uuid' => 'original-invoice',
                'uuid_rectifying_invoice' => null,
                'uuid_refund_payment' => null,
            ]
        );
        $db->commit();

        $snapshot = json_decode((string) $db->query(
            "SELECT RESULT_JSON FROM usoc_lifecycle_execution
             WHERE REQUEST_ID = 'uc013-crash-checkpoint'"
        )->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        Assert::same('EXECUTING', $snapshot['phase']);
        Assert::same(
            'FISCAL_REQUESTED',
            $snapshot['payer_progress']['student']['phase']
        );

        $db->beginTransaction();
        try {
            Assert::throws(SifException::class, fn () =>
                $executions->claimForExecution($db, 'uc013-crash-checkpoint'), 409);
        } finally {
            $db->rollBack();
        }

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
    }

    public function testDistinctRequestIdCannotStartSameUsocCancellation(): void
    {
        [$db] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $executions = new UsocLifecycleExecutionRepository(new UuidGenerator());

        $db->beginTransaction();
        $executions->begin(
            $db, 'uc013-original-request', 'USOC|CANCELLATION|ID_INSC:880',
            880, 980, 'CANCELLATION', 'secretaria-test', ['ADMIN'],
            ['case' => 1], ['plan' => 1]
        );
        $db->commit();

        $db->beginTransaction();
        try {
            Assert::throws(SifException::class, fn () =>
                $executions->begin(
                    $db, 'uc013-another-request', 'USOC|CANCELLATION|ID_INSC:880',
                    880, 980, 'CANCELLATION', 'secretaria-test', ['ADMIN'],
                    ['case' => 2], ['plan' => 2]
                ), 409);
        } finally {
            $db->rollBack();
        }

        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM usoc_lifecycle_execution WHERE ID_INSC = 880 AND IDPAG = 980"
        )->fetchColumn());
    }

    public function testEmptyFiscalCauseCannotUseApprovedEvent(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-uc074-empty-fiscal-cause';
        $input = $this->approvedExecutionInput($db, $student, $entity, $requestId);
        $input['entity']['fiscal_reason'] = '';

        Assert::throws(SifException::class, fn () =>
            $this->service($db)->execute(
                $db, 880, 980, $requestId,
                'secretaria-test', ['ADMIN'], $input
            ), 422);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testUc074DecisionIsMandatoryPerPayerBeforeAnyInvoiceOrRefund(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-uc074-missing-entity';
        $input = $this->approvedExecutionInput($db, $student, $entity, $requestId);
        unset($input['entity']['uc74_decision_event_uuid']);

        Assert::throws(SifException::class, fn () =>
            $this->service($db)->execute(
                $db, 880, 980, $requestId,
                'secretaria-test', ['ADMIN'], $input
            ), 422);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
    }

    public function testUc074RejectsAValidDecisionFromTheWrongPayerInvoice(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-uc074-swapped-payers';
        $input = $this->approvedExecutionInput($db, $student, $entity, $requestId);
        $studentEvent = $input['student']['uc74_decision_event_uuid'];
        $input['student']['uc74_decision_event_uuid'] =
            $input['entity']['uc74_decision_event_uuid'];
        $input['entity']['uc74_decision_event_uuid'] = $studentEvent;

        Assert::throws(SifException::class, fn () =>
            $this->service($db)->execute(
                $db, 880, 980, $requestId,
                'secretaria-test', ['ADMIN'], $input
            ), 409);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
    }

    public function testUc074RejectsAnAmountChangedAfterApprovalBeforeAnyFiscalMutation(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $requestId = 'uc013-uc074-payload-conflict';
        $input = $this->approvedExecutionInput($db, $student, $entity, $requestId);
        $input['entity']['rectification_amount'] = '-20.00';

        Assert::throws(SifException::class, fn () =>
            $this->service($db)->execute(
                $db, 880, 980, $requestId,
                'secretaria-test', ['ADMIN'], $input
            ), 409);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
    }

    public function testCancellationRejectsSubstitutionOfSignedDeltaBeforeAnyMutation(): void
    {
        [$db] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $input = $this->executionInput();
        $input['student']['rectification_mode'] = 'SUBSTITUCIO';

        Assert::throws(
            SifException::class,
            fn () => $this->service($db)->execute(
                $db, 880, 980, 'uc013-cancel-s-not-final', 'secretaria-test', ['ADMIN'], $input
            ),
            422
        );

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
    }

    public function testCancellationRejectsRefundBeyondEntityRealFundsBeforeAnyMutation(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $input = $this->approvedExecutionInput(
            $db, $student, $entity, 'uc013-cancel-880-overrefund'
        );
        $input['entity']['refund_amount'] = '25.00';

        Assert::throws(SifException::class, function () use ($db, $input): void {
            $this->service($db)->execute(
                $db,
                880,
                980,
                'uc013-cancel-880-overrefund',
                'secretaria-test',
                ['ADMIN'],
                $input
            );
        }, 422);

        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
    }

    public function testCancellationRequiresReasonWhenRealFundsAreExplicitlyNotRefunded(): void
    {
        [$db, $student, $entity] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $input = $this->approvedExecutionInput(
            $db, $student, $entity, 'uc013-cancel-880-no-reason'
        );
        $input['entity']['economic_action'] = 'NO_REFUND';
        $input['entity']['refund_amount'] = '0.00';
        $input['entity']['refund_reference'] = null;
        $input['entity']['refund_movement_date'] = null;
        $input['entity']['economic_reason'] = '';

        Assert::throws(SifException::class, function () use ($db, $input): void {
            $this->service($db)->execute(
                $db,
                880,
                980,
                'uc013-cancel-880-no-reason',
                'secretaria-test',
                ['ADMIN'],
                $input
            );
        }, 422);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
    }

    public function testCancellationCanDeferFiscalAndRefundWithExplicitReasons(): void
    {
        [$db] = $this->caseWithStudentPaidAndEntityPartiallyPaid();
        $input = $this->executionInput();

        foreach (['student', 'entity'] as $role) {
            $input[$role]['fiscal_action'] = 'DEFER_FISCAL';
            $input[$role]['rectification_amount'] = '0.00';
            $input[$role]['rectification_mode'] = null;
            $input[$role]['rectification_reason'] = null;
            $input[$role]['fiscal_reason'] = 'Pendent revisio fiscal posterior a la baixa';
            $input[$role]['economic_action'] = 'DEFER_REFUND';
            $input[$role]['refund_amount'] = '0.00';
            $input[$role]['refund_movement_date'] = null;
            $input[$role]['refund_reference'] = null;
            $input[$role]['economic_reason'] = 'Pendent executar retorn bancari';
        }

        $result = $this->service($db)->execute(
            $db,
            880,
            980,
            'uc013-cancel-880-deferred',
            'secretaria-test',
            ['ADMIN'],
            $input
        );

        Assert::same(true, $result['ok']);
        Assert::same(true, $result['requires_follow_up']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM usoc_lifecycle_execution')->fetchColumn());
        Assert::same('COMPLETED', (string) $db->query(
            'SELECT STATE FROM usoc_lifecycle_execution'
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM operational_event WHERE STATUS = 'COMPLETED_WITH_PENDING'"
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_cancellation_event WHERE ECONOMIC_DECISION = 'DEFER_REFUND'"
        )->fetchColumn());
    }

    public function testCancellationRejectsInvalidReasonCodeAndTimestampBeforeCheckpoint(): void
    {
        [$db] = $this->caseWithStudentPaidAndEntityPartiallyPaid();

        $badReason = $this->executionInput();
        $badReason['reason_code'] = 'Baixa lliure amb espais';

        Assert::throws(SifException::class, function () use ($db, $badReason): void {
            $this->service($db)->execute(
                $db,
                880,
                980,
                'uc013-cancel-invalid-reason',
                'secretaria-test',
                ['ADMIN'],
                $badReason
            );
        }, 422);

        $badDate = $this->executionInput();
        $badDate['effective_at'] = '02/10/2026 09:00';

        Assert::throws(SifException::class, function () use ($db, $badDate): void {
            $this->service($db)->execute(
                $db,
                880,
                980,
                'uc013-cancel-invalid-date',
                'secretaria-test',
                ['ADMIN'],
                $badDate
            );
        }, 422);

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM usoc_lifecycle_execution'
        )->fetchColumn());
    }

    public function caseWithStudentPaidAndEntityPartiallyPaid(): array
    {
        $db = TestDatabase::fresh();

        $student = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'REDSYS|USOC_ALUMNE|IDPAG:980|ORDER:CANCEL980',
                'source_channel' => 'REDSYS',
                'totals' => [
                    'import_base' => '75.00',
                    'taxable_base' => '75.00',
                    'total' => '75.00',
                ],
                'lines' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 880,
                    'unit_price' => '75.00',
                    'base' => '75.00',
                    'import_base' => '75.00',
                    'taxable_base' => '75.00',
                    'total' => '75.00',
                ]],
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 880,
                    'idpag' => 980,
                    'ds_order' => 'CANCEL980',
                    'visible_alumne' => 1,
                ]],
                'payment' => [
                    'idempotency_key' => 'PAYMENT|REDSYS|ORDER:CANCEL980',
                    'movement_type' => 'CHARGE',
                    'method' => 'REDSYS',
                    'source_channel' => 'REDSYS',
                    'amount' => '75.00',
                    'movement_date' => '2026-10-01 10:00:00',
                    'provider_ref' => 'CANCEL980',
                    'ds_order' => 'CANCEL980',
                    'idpag' => 980,
                ],
            ])
        );

        $entity = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'INTRANET|USOC_ENTITAT|ID_INSC:880|CANCEL',
                'source_channel' => 'INTRANET',
                'emesa_abans_cobrament' => 1,
                'totals' => [
                    'import_base' => '25.00',
                    'taxable_base' => '25.00',
                    'total' => '25.00',
                ],
                'lines' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 880,
                    'unit_price' => '25.00',
                    'base' => '25.00',
                    'import_base' => '25.00',
                    'taxable_base' => '25.00',
                    'total' => '25.00',
                ]],
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 880,
                    'relation_type' => 'USOC_ENTITY',
                    'idpag' => 980,
                    'visible_alumne' => 0,
                ]],
            ])
        );

        $cases = new UsocFinancingCaseRepository(new UuidGenerator());
        $cases->recordStudentInvoice(
            $db,
            880,
            980,
            $student['uuid_factura'],
            '75.00',
            '25.00',
            'CANCEL980'
        );
        $cases->recordEntityInvoice(
            $db,
            880,
            980,
            $student['uuid_factura'],
            $entity['uuid_factura'],
            '75.00',
            '25.00',
            'CANCEL980'
        );

        RegisterPaymentTest::paymentServiceFor($db)->registerPayment([
            'idempotency_key' => 'TRANSFERENCIA|USOC|CANCEL|10',
            'movement_type' => 'CHARGE',
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => '10.00',
            'movement_date' => '2026-10-01 11:00:00',
            'reference' => 'USOC-CANCEL-10',
            'allocations' => [[
                'uuid_factura' => $entity['uuid_factura'],
                'amount' => '10.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ]);

        return [$db, $student, $entity];
    }

    /**
     * Test-only UC-074 decisions: each event belongs to one invoice and
     * fingerprints the exact normalized rectification command. R1 and R4 here
     * exercise type propagation; they are NOT a general fiscal policy for USOC.
     */
    public function approvedExecutionInput(
        \PDO $db,
        array $student,
        array $entity,
        string $requestId,
        ?array $input = null
    ): array {
        $input ??= $this->executionInput();
        $approvalService = new FiscalCorrectionApprovalService(
            new ManualPaymentInvoiceRepository(),
            new SifAuditEventRepository(new UuidGenerator()),
            new FiscalCorrectionDecisionGuard(),
            new FiscalRectificationTypeCompatibility(),
            new FiscalCorrectionSourceGuard(),
            new FiscalCorrectionSourceFingerprint(),
            new RectificationDecisionFingerprint(),
            'test'
        );

        foreach ([
            'student' => [$student['uuid_factura'], 'R4'],
            'entity' => [$entity['uuid_factura'], 'R1'],
        ] as $role => [$invoiceUuid, $invoiceType]) {
            if (($input[$role]['fiscal_action'] ?? null) !== 'RECTIFY') {
                continue;
            }
            $correction = [
                'amount' => $input[$role]['rectification_amount'],
                'reason' => $input[$role]['rectification_reason'],
                'mode' => $input[$role]['rectification_mode'],
                'concept' => 'Baixa USOC · ' . $role,
                'detail' => $input[$role]['fiscal_reason'],
                'created_by' => 'secretaria-test',
                'reference' => 'USOC|CANCEL|'
                    . substr(hash('sha256', $requestId), 0, 32)
                    . '|ROLE:' . strtoupper($role) . '|RECT',
            ];
            $classification = [
                'decision' => 'RECTIFICATION',
                'source_uc' => 'UC-74',
                'reason_code' => 'BAIXA_SOLLICITADA',
                'policy_version' => 'UC074-TEST-2026-10',
                'invoice_type' => $invoiceType,
                'rectification_mode' => $input[$role]['rectification_mode'],
            ];
            $actor = (new InternalFiscalCorrectionScopeResolver(['ADMIN']))->resolve([
                'actor_id' => 'secretaria-test',
                'roles' => ['ADMIN'],
                'request_id' => 'UC074.' . hash('sha256', $requestId) . '.' . $role,
            ]);
            $approval = $approvalService->approve(
                $db,
                $actor,
                $invoiceUuid,
                $correction,
                $classification,
                [
                    'legal_basis' => 'UC074 test-only human-selected rectification basis',
                    'business_facts' => 'Synthetic cancellation with independent payer invoice and confirmed enrollment',
                ]
            );
            $input[$role]['uc74_decision_event_uuid'] =
                $approval['decision_event_uuid'];
        }
        return $input;
    }

    public function service(\PDO $db): UsocCancellationExecutionService
    {
        $cases = new UsocFinancingCaseRepository(new UuidGenerator());

        return new UsocCancellationExecutionService(
            new UsocLifecyclePlanService(
                $cases,
                new UsocLifecycleGuardService($cases)
            ),
            new UsocLifecycleExecutionRepository(new UuidGenerator()),
            new ManualRectificationService(
                new ManualPaymentInvoiceRepository(),
                new RectificationRepository(),
                new ManualRectificationPayloadBuilder(),
                IssueInvoiceTest::serviceFor($db)
            ),
            new ManualRefundService(
                new ManualPaymentInvoiceRepository(),
                new ManualRefundPayloadBuilder(),
                RegisterPaymentTest::paymentServiceFor($db)
            ),
            new OperationalEventRepository(new UuidGenerator()),
            new EnrollmentCancellationEventRepository(new UuidGenerator()),
            null,
            null,
            new UsocCancellationFiscalCommandBridge(
                new RectificationCommandService(
                    $db,
                    new ManualPaymentInvoiceRepository(),
                    new ManualRectificationPayloadBuilder(),
                    new ManualRectificationService(
                        new ManualPaymentInvoiceRepository(),
                        new RectificationRepository(),
                        new ManualRectificationPayloadBuilder(),
                        IssueInvoiceTest::serviceFor($db)
                    ),
                    new FiscalCorrectionDecisionGuard(),
                    new PayloadIdempotencyValidator(),
                    new SifAuditEventRepository(new UuidGenerator()),
                    new OperationalEventRepository(new UuidGenerator()),
                    'test',
                    null,
                    new DocumentJobRepository(new UuidGenerator()),
                    'uc013-test-documents-v1'
                ),
                new InternalRectificationScopeResolver(['ADMIN'])
            )
        );
    }

    public function testStructuredReasonAndDateValuesFailBeforePersistence(): void
    {
        $service=(new \ReflectionClass(UsocCancellationExecutionService::class))->newInstanceWithoutConstructor();
        $normalize=new \ReflectionMethod(UsocCancellationExecutionService::class,'normalizeRequest');
        foreach (['reason_code','effective_at','fiscal_reason','economic_reason'] as $field) {
            $input=$this->executionInput();
            if(in_array($field,['reason_code','effective_at'],true)) $input[$field]=['invalid'];else $input['student'][$field]=['invalid'];
            Assert::throws(SifException::class,fn()=> $normalize->invoke($service,$input,false),422);
        }
    }

    private function executionInput(): array
    {
        return [
            'reason_code' => 'BAIXA_SOLLICITADA',
            'effective_at' => '2026-10-02 09:00:00',
            'student' => [
                'fiscal_action' => 'RECTIFY',
                'rectification_amount' => '-75.00',
                'rectification_mode' => 'DIFERENCIES',
                'rectification_reason' => 'ANULACIO_TOTAL',
                'fiscal_reason' => 'Baixa USOC de la inscripcio',
                'economic_action' => 'REFUND',
                'refund_amount' => '75.00',
                'refund_movement_date' => '2026-10-02 09:30:00',
                'refund_reference' => 'RET-USOC-STUDENT-880',
                'refund_bank' => 'CAIXA',
                'economic_reason' => 'Retorn de fons reals alumne',
            ],
            'entity' => [
                'fiscal_action' => 'RECTIFY',
                'rectification_amount' => '-25.00',
                'rectification_mode' => 'DIFERENCIES',
                'rectification_reason' => 'ANULACIO_TOTAL',
                'fiscal_reason' => 'Baixa USOC de la inscripcio',
                'economic_action' => 'REFUND',
                'refund_amount' => '10.00',
                'refund_movement_date' => '2026-10-02 09:35:00',
                'refund_reference' => 'RET-USOC-ENTITY-880',
                'refund_bank' => 'CAIXA',
                'economic_reason' => 'Retorn limitat al cobrament real entitat',
            ],
        ];
    }
}
