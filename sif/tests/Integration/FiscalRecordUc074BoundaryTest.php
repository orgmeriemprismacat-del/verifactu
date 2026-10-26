<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\FiscalRecordPayloadBuilder;
use Prisma\Sif\Service\FiscalRecordService;
use Prisma\Sif\Service\FiscalRecordLegacyTestAuthorization;
use Prisma\Sif\Service\FiscalRecordUc074ApprovalService;
use Prisma\Sif\Service\FiscalRecordUc074EvidenceGuard;
use Prisma\Sif\Service\FiscalRecordUc074Fingerprint;
use Prisma\Sif\Service\FiscalRecordUc075ExecutionContext;
use Prisma\Sif\Service\FiscalRecordUc074SubsanationSourceVerifier;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Destructive tests only in TestDatabase::fresh(), dedicated localhost sif_test*.
 */
final class FiscalRecordUc074BoundaryTest
{
    public function testHumanApprovalAllowsOnlyBoundCancellationAndReusesSameFiscalRecord(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|REG|ANUL|001'])
        );
        $input = [
            'reason' => 'FACTURA_EMESA_PER_ERROR',
            'cancellation_mode' => 'NORMAL',
            'reference' => 'UC074-REG-001',
        ];
        $approved = $this->producer()->approve(
            $db, $this->actor(), $issued['uuid_factura'],
            'ANULACIO', $input, $this->evidence(), 'uc074-record-approval-001'
        );
        Assert::same('REGISTER_CANCELLATION', $approved['classification']['decision']);
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());

        $beforeMoney = (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn();
        $writer = $this->writer($db);
        $first = $writer->createApprovedCancellationByUuid(
            $issued['uuid_factura'], $input, $approved['decision_event_uuid'], $this->executor()
        );
        $second = $writer->createApprovedCancellationByUuid(
            $issued['uuid_factura'], $input, $approved['decision_event_uuid'], $this->executor()
        );
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        $approvalReplay = $this->producer()->approve(
            $db, $this->actor(), $issued['uuid_factura'],
            'ANULACIO', $input, $this->evidence(), 'uc074-record-approval-001'
        );
        Assert::same(true, $approvalReplay['idempotency_reused']);
        Assert::same($approved['decision_event_uuid'], $approvalReplay['decision_event_uuid']);
        Assert::same($first['hash'], $second['hash']);
        Assert::same('ANULACIO', $first['record_type']);
        Assert::same($beforeMoney, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        $fiscalPayload = json_decode((string) $db->query(
            'SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1'
        )->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        Assert::same($approved['decision_event_uuid'], $fiscalPayload['uc074_classification_event_uuid']);
        Assert::same('uc075-test-executor', $fiscalPayload['uc075_execution']['actor_id']);
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_RECORD_EXECUTED'"
        )->fetchColumn());
        $execution = $db->query(
            "SELECT ACTOR_ID, CAUSATION_ID, RESOURCE_ID FROM sif_audit_event
             WHERE ACTION = 'FISCAL_RECORD_EXECUTED'"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('uc075-test-executor', $execution['ACTOR_ID']);
        Assert::same($approved['decision_event_uuid'], $execution['CAUSATION_ID']);
        Assert::same((string) $first['fiscal_order'], $execution['RESOURCE_ID']);
    }

    public function testChangesAfterApprovalAreDeniedBeforeFiscalRecordWrite(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|REG|ANUL|002'])
        );
        $input = ['reason' => 'FACTURA_EMESA_PER_ERROR', 'reference' => 'UC074-REG-002'];
        $approved = $this->producer()->approve(
            $db, $this->actor(), $issued['uuid_factura'], 'ANULACIO',
            $input, $this->evidence(), 'uc074-record-approval-002'
        );
        $altered = $input;
        $altered['reason'] = 'DIFFERENT_REASON';
        Assert::throws(SifException::class, fn () =>
            $this->writer($db)->createApprovedCancellationByUuid(
                $issued['uuid_factura'], $altered, $approved['decision_event_uuid'], $this->executor()
            ), 409
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }

    public function testApprovalCannotAuthorizeDifferentFiscalRecordType(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|REG|ANUL|003'])
        );
        $input = ['reason' => 'FACTURA_EMESA_PER_ERROR', 'reference' => 'UC074-REG-003'];
        $approved = $this->producer()->approve(
            $db, $this->actor(), $issued['uuid_factura'], 'ANULACIO',
            $input, $this->evidence(), 'uc074-record-approval-003'
        );
        $subsanation = [
            'reason' => 'FACTURA_EMESA_PER_ERROR',
            'subsanation_kind' => 'SUBSANACION',
            'reference' => 'UC074-REG-003-SUB',
            'corrected_fields' => json_decode((string) $db->query(
                'SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1'
            )->fetchColumn(), true, 512, JSON_THROW_ON_ERROR)['aeat']['record'],
        ];
        Assert::throws(SifException::class, fn () =>
            $this->writer($db, true)->createApprovedSubsanationByUuid(
                $issued['uuid_factura'], $subsanation, $approved['decision_event_uuid']
            ), 409
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }

    public function testApprovalIsInvalidatedByChangedOriginalFiscalSource(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|REG|ANUL|004'])
        );
        $input = ['reason' => 'FACTURA_EMESA_PER_ERROR', 'reference' => 'UC074-REG-004'];
        $approved = $this->producer()->approve(
            $db, $this->actor(), $issued['uuid_factura'], 'ANULACIO',
            $input, $this->evidence(), 'uc074-record-approval-004'
        );
        $db->prepare('UPDATE factura SET TOTAL = TOTAL + 1 WHERE UUID_FACTURA = ?')
            ->execute([$issued['uuid_factura']]);
        Assert::throws(SifException::class, fn () =>
            $this->writer($db)->createApprovedCancellationByUuid(
                $issued['uuid_factura'], $input, $approved['decision_event_uuid'], $this->executor()
            ), 409
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }

    public function testSubsanationRequiresItsOwnApprovedTypeAndMode(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|REG|SUB|001'])
        );
        $db->prepare(
            "UPDATE factura_registres SET ESTAT_AEAT = 'REJECTED' WHERE UUID_FACTURA = ?"
        )->execute([$issued['uuid_factura']]);
        $original = json_decode(
            (string) $db->query(
                "SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1"
            )->fetchColumn(),
            true, 512, JSON_THROW_ON_ERROR
        );
        $input = [
            'reason' => 'REBUIG_AEAT',
            'subsanation_kind' => 'RECHAZO_PREVIO',
            'correction_summary' => 'Subsanar registre rebutjat',
            'corrected_fields' => $original['aeat']['record'],
            'reference' => 'UC074-REG-SUB-001',
        ];

        $approved = $this->producer(true)->approve(
            $db, $this->actor(), $issued['uuid_factura'], 'SUBSANACIO',
            $input, $this->evidence(), 'uc074-record-approval-sub-001'
        );
        Assert::same('REGISTER_SUBSANATION', $approved['classification']['decision']);
        $result = $this->writer($db, true)->createApprovedSubsanationByUuid(
            $issued['uuid_factura'], $input, $approved['decision_event_uuid']
        );
        Assert::same('SUBSANACIO', $result['record_type']);
        Assert::same('ISSUED', (string) $db->query('SELECT ESTAT_FACTURA FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }

    public function testSubsanationWithoutAuthoritativeSourceFailsBeforeApproval(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|SUB|NO-VERIFIER'])
        );
        $db->prepare(
            "UPDATE factura_registres SET ESTAT_AEAT = 'REJECTED' WHERE UUID_FACTURA = ?"
        )->execute([$issued['uuid_factura']]);
        $old = json_decode((string) $db->query(
            'SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1'
        )->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        $input = [
            'reason' => 'REBUIG_AEAT',
            'subsanation_kind' => 'RECHAZO_PREVIO',
            'corrected_fields' => $old['aeat']['record'],
            'reference' => 'UC074-SUB-NO-VERIFIER',
        ];
        Assert::throws(SifException::class, fn () => $this->producer()->approve(
            $db, $this->actor(), $issued['uuid_factura'], 'SUBSANACIO',
            $input, $this->evidence(), 'uc074-sub-no-verifier'
        ), 503);
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }

    public function testSubsanationRequiresSourceRevalidationAtExecution(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|SUB|EXEC-VERIFIER'])
        );
        $db->prepare(
            "UPDATE factura_registres SET ESTAT_AEAT = 'REJECTED' WHERE UUID_FACTURA = ?"
        )->execute([$issued['uuid_factura']]);
        $old = json_decode((string) $db->query(
            'SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1'
        )->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        $input = [
            'reason' => 'REBUIG_AEAT',
            'subsanation_kind' => 'RECHAZO_PREVIO',
            'corrected_fields' => $old['aeat']['record'],
            'reference' => 'UC074-SUB-EXEC-VERIFIER',
        ];
        $approved = $this->producer(true)->approve(
            $db, $this->actor(), $issued['uuid_factura'], 'SUBSANACIO',
            $input, $this->evidence(), 'uc074-sub-exec-verifier'
        );
        Assert::throws(SifException::class, fn () => $this->writer($db)->createApprovedSubsanationByUuid(
            $issued['uuid_factura'], $input, $approved['decision_event_uuid']
        ), 503);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }

    public function testCannotReuseLegacyFiscalRecordThatNeverPersistedUc074Decision(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|REG|LEGACY|001'])
        );
        $input = [
            'reason' => 'FACTURA_EMESA_PER_ERROR',
            'reference' => 'UC074-REG-LEGACY-001',
        ];
        $approved = $this->producer()->approve(
            $db, $this->actor(), $issued['uuid_factura'], 'ANULACIO',
            $input, $this->evidence(), 'uc074-record-approval-legacy-001'
        );

        // Deliberately simulate a historical local CLI calling the old method
        // with the same textual approval UUID, WITHOUT the guarded writer.
        // Its immutable payload must NOT count as an approved fiscal record.
        $oldInput = $input;
        $oldInput['classification_event_uuid'] = $approved['decision_event_uuid'];
        $legacyWriter = new FiscalRecordService(
            new TransactionRunner($db),
            new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()),
            new FiscalRecordPayloadBuilder(),
            null,
            null,
            FiscalRecordLegacyTestAuthorization::forIsolatedTest(
                'test',
                (string) ((require dirname(__DIR__, 2) . '/config/sif.php')['db']['dsn'] ?? '')
            )
        );
        $legacyWriter->createCancellationByUuid($issued['uuid_factura'], $oldInput);

        Assert::throws(SifException::class, fn () =>
            $this->writer($db)->createApprovedCancellationByUuid(
                $issued['uuid_factura'], $input, $approved['decision_event_uuid'], $this->executor()
            ), 409
        );
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }

    public function testMissingOfficialAeatSourceCannotBeApproved(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|RECORD|NO-AEAT'])
        );
        // Synthetic, isolated corrupted source fixture only.
        $stmt = $db->prepare('UPDATE factura_registres SET PAYLOAD_JSON = ? WHERE UUID_FACTURA = ?');
        $stmt->execute(['{"record_type":"ALTA"}', $issued['uuid_factura']]);

        Assert::throws(SifException::class, fn () => $this->producer()->approve(
            $db, $this->actor(), $issued['uuid_factura'], 'ANULACIO',
            ['reason' => 'FACTURA_EMESA_PER_ERROR', 'reference' => 'UC074-NO-AEAT'],
            $this->evidence(), 'uc074-record-no-aeat-approval'
        ), 409);

        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }

    public function testForeignAeAtInvoiceNumberCannotAuthorizeThisSifInvoice(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|RECORD|FOREIGN-ALTA'])
        );

        // Synthetic corrupt immutable source in a disposable DB only.
        $query = $db->prepare(
            'SELECT PAYLOAD_JSON FROM factura_registres WHERE UUID_FACTURA = ?'
        );
        $query->execute([$issued['uuid_factura']]);
        $source = json_decode((string) $query->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        $source['aeat']['record']['IDFactura']['NumSerieFactura'] = 'OTHER/999999';
        $update = $db->prepare(
            'UPDATE factura_registres SET PAYLOAD_JSON = ? WHERE UUID_FACTURA = ?'
        );
        $update->execute([
            json_encode($source, JSON_THROW_ON_ERROR),
            $issued['uuid_factura'],
        ]);

        Assert::throws(SifException::class, fn () => $this->producer()->approve(
            $db, $this->actor(), $issued['uuid_factura'], 'ANULACIO',
            ['reason' => 'FACTURA_EMESA_PER_ERROR', 'reference' => 'UC074-FOREIGN-ALTA'],
            $this->evidence(), 'uc074-record-foreign-aeat-source'
        ), 409);
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM factura_registres'
        )->fetchColumn());
    }

    public function testApprovalGateMustBeInstalled(): void
    {
        $db = TestDatabase::fresh();
        $legacy = new FiscalRecordService(
            new TransactionRunner($db),
            new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()),
            new FiscalRecordPayloadBuilder()
        );
        Assert::throws(SifException::class, fn () =>
            $legacy->createApprovedCancellationByUuid(
                'b7f4db7f-1a1e-4977-b162-969de21a06d5',
                ['reason' => 'FACTURA_EMESA_PER_ERROR'],
                '7bbdfe22-4e6d-4aa2-97fb-115451c7a001', $this->executor()
            ), 503
        );
    }

    private function executor(): FiscalRecordUc075ExecutionContext
    {
        return FiscalRecordUc075ExecutionContext::fromAuthenticatedActor([
            'actor_id' => 'uc075-test-executor',
            'roles' => ['FACTURACIO'],
            'request_id' => '34b43374-0075-4000-8000-000000000001',
            'fiscal_record_execution_scope' => true,
            'fiscal_record_execution_role' => 'FACTURACIO',
        ], 'test');
    }

    private function producer(bool $allowSyntheticSubsanation = false): FiscalRecordUc074ApprovalService
    {
        return new FiscalRecordUc074ApprovalService(
            new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()),
            new FiscalRecordPayloadBuilder(),
            new SifAuditEventRepository(new UuidGenerator()),
            new FiscalCorrectionSourceFingerprint(),
            new FiscalRecordUc074Fingerprint(),
            'TEST',
            'UC074-RECORD-POLICY-1',
            ['ANULACIO', 'SUBSANACIO'],
            [
                'ANULACIO' => ['FACTURA_EMESA_PER_ERROR'],
                'SUBSANACIO' => ['REBUIG_AEAT'],
            ],
            $allowSyntheticSubsanation ? $this->syntheticSubsanationFixtureVerifier() : null
        );
    }

    private function writer(\PDO $db, bool $allowSyntheticSubsanation = false): FiscalRecordService
    {
        return new FiscalRecordService(
            new TransactionRunner($db),
            new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()),
            new FiscalRecordPayloadBuilder(),
            new FiscalRecordUc074EvidenceGuard('TEST', 'UC074-RECORD-POLICY-1'),
            $allowSyntheticSubsanation ? $this->syntheticSubsanationFixtureVerifier() : null
        );
    }

    /** TEST ONLY. Never wire this fixture into production API or SIF config. */
    private function syntheticSubsanationFixtureVerifier(): FiscalRecordUc074SubsanationSourceVerifier
    {
        return new class implements FiscalRecordUc074SubsanationSourceVerifier {
            public function assertAuthoritative(
                \PDO $db,
                array $invoice,
                array $previousFiscalRecord,
                array $input
            ): void {
                $old = json_decode(
                    (string) ($previousFiscalRecord['PAYLOAD_JSON'] ?? ''),
                    true, 512, JSON_THROW_ON_ERROR
                );
                if (!is_array($input['corrected_fields'] ?? null)
                    || ($old['aeat']['record']['IDFactura'] ?? null)
                        !== ($input['corrected_fields']['IDFactura'] ?? null)
                    || !isset($invoice['UUID_FACTURA'])
                ) {
                    throw SifException::conflict('Test fixture source identity mismatch');
                }
            }
        };
    }

    private function actor(): array
    {
        return [
            'actor_id' => 'uc074-test-human',
            'request_id' => 'uc074-signed-hmac-request',
            'fiscal_correction_role' => 'FACTURACIO',
            'fiscal_correction_scope' => ['approve_record_correction' => true],
        ];
    }

    private function evidence(): array
    {
        return [
            'legal_basis' => 'The original registration was created in error',
            'business_facts' => 'Operator verified the issued invoice was improper',
        ];
    }
}
