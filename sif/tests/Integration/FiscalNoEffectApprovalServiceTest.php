<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\CancellationNoFiscalEffectEvidenceGuard;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\FiscalCorrectionSourceGuard;
use Prisma\Sif\Service\FiscalNoEffectApprovalPolicy;
use Prisma\Sif\Service\FiscalNoEffectApprovalService;
use Prisma\Sif\Service\FiscalNoEffectSourceVerifier;
use Prisma\Sif\Service\FiscalNoEffectSourceUnavailableVerifier;
use Prisma\Sif\Service\FiscalNoEffectSourceEvidenceGuard;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Requires dedicated disposable MySQL8 fixture. Never run against real data.
 */
final class FiscalNoEffectApprovalServiceTest
{
    public function testApprovalProducesSourceBoundNoEffectWithZeroNewFiscalAndMoneyOperations(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|NO-EFFECT|001'])
        );
        $before = (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn();
        $result = $this->service()->approve(
            $db, $this->actor('transport-no-effect-001'),
            $invoice['uuid_factura'], $this->proposal(), 'uc074-no-effect-business-001'
        );

        Assert::same(false, $result['idempotency_reused']);
        Assert::same('NO_FISCAL_EFFECT', $result['classification']['decision']);
        $stmt = $db->prepare(
            "SELECT ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID, CHANGESET_JSON
               FROM sif_audit_event WHERE UUID_EVENT = ?"
        );
        $stmt->execute([$result['decision_event_uuid']]);
        $event = $stmt->fetch(\PDO::FETCH_ASSOC);
        (new CancellationNoFiscalEffectEvidenceGuard())->assertApproved(
            $event, $invoice['uuid_factura']
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_rectificacio')->fetchColumn());
        Assert::same($before, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE = 'FISCAL_CORRECTION_CLASSIFICATION'
               AND FISCAL_IMPACT = 'NONE' AND ECONOMIC_IMPACT = 'NONE'"
        )->fetchColumn());
    }

    public function testEquivalentRetryReturnsSameApprovalWithNoDuplicateEvent(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|NO-EFFECT|002'])
        );
        $first = $this->service()->approve(
            $db, $this->actor('transport-no-effect-002a'),
            $invoice['uuid_factura'], $this->proposal(), 'uc074-no-effect-business-002'
        );
        $second = $this->service()->approve(
            $db, $this->actor('transport-no-effect-002b'),
            $invoice['uuid_factura'], $this->proposal(), 'uc074-no-effect-business-002'
        );
        Assert::same($first['decision_event_uuid'], $second['decision_event_uuid']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
    }

    public function testReplayWithChangedFactsRejectsWithoutSecondAuditEvent(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|NO-EFFECT|003'])
        );
        $this->service()->approve(
            $db, $this->actor('transport-no-effect-003'),
            $invoice['uuid_factura'], $this->proposal(), 'uc074-no-effect-business-003'
        );
        $changed = $this->proposal();
        $changed['approval_evidence']['business_facts'] = 'Contact change was cancelled afterwards';
        Assert::throws(SifException::class, fn () => $this->service()->approve(
            $db, $this->actor('transport-no-effect-003b'),
            $invoice['uuid_factura'], $changed, 'uc074-no-effect-business-003'
        ), 409);
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
    }

    public function testRequestCannotBeReusedForAnotherSourceInvoice(): void
    {
        $db = TestDatabase::fresh();
        $issue = IssueInvoiceTest::serviceFor($db);
        $a = $issue->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC074|NO-EFFECT|004a']));
        $b = $issue->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC074|NO-EFFECT|004b']));
        $this->service()->approve(
            $db, $this->actor('transport-no-effect-004a'),
            $a['uuid_factura'], $this->proposal(), 'uc074-no-effect-business-004'
        );
        Assert::throws(SifException::class, fn () => $this->service()->approve(
            $db, $this->actor('transport-no-effect-004b'),
            $b['uuid_factura'], $this->proposal(), 'uc074-no-effect-business-004'
        ), 409);
    }

    public function testNoEffectCannotBeApprovedWithRectificationScopeOnly(): void
    {
        $db = TestDatabase::fresh();
        $actor = $this->actor('transport-no-effect-005');
        $actor['fiscal_correction_scope'] = ['approve_rectification' => true];
        Assert::throws(SifException::class, fn () => $this->service()->approve(
            $db, $actor, '11111111-1111-4111-8111-111111111111',
            $this->proposal(), 'uc074-no-effect-business-005'
        ), 403);
    }

    public function testNoSourceVerifierBlocksBeforeApprovalAudit(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|NO-EFFECT|DENY'])
        );

        Assert::throws(SifException::class, fn () => $this->service(true)->approve(
            $db,
            $this->actor('transport-no-effect-deny'),
            $invoice['uuid_factura'],
            $this->proposal(),
            'uc074-no-effect-business-deny'
        ), 409);
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
    }

    public function testBusinessSourceBindingFailsWhenVerifierReturnsStaleEvidence(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|NO-EFFECT|STALE'])
        );
        Assert::throws(SifException::class, fn () => $this->service(false, true)->approve(
            $db,
            $this->actor('transport-no-effect-stale'),
            $invoice['uuid_factura'],
            $this->proposal(),
            'uc074-no-effect-business-stale'
        ), 409);
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
    }

    private function service(bool $unavailable = false, bool $stale = false): FiscalNoEffectApprovalService
    {
        return new FiscalNoEffectApprovalService(
            new ManualPaymentInvoiceRepository(),
            new SifAuditEventRepository(new UuidGenerator()),
            new OperationalEventRepository(new UuidGenerator()),
            new FiscalCorrectionSourceGuard(),
            new FiscalCorrectionSourceFingerprint(),
            new FiscalNoEffectApprovalPolicy(
                'DEC-AEAT-CORR-2026-10-04',
                ['NO_PRICE_OR_SERVICE_CHANGE'],
                ['CONTACT_CHANGE']
            ),
            $unavailable
                ? new FiscalNoEffectSourceUnavailableVerifier()
                : new class($stale) implements FiscalNoEffectSourceVerifier {
                    public function __construct(private bool $stale) {}
                    public function verify(
                        \PDO $db, array $invoice, array $fiscalRecord, array $classification
                    ): array {
                        $invoiceSource = (new FiscalCorrectionSourceFingerprint())->calculate(
                            $invoice, $fiscalRecord
                        );
                        return [
                            'invoice_uuid' => (string) $invoice['UUID_FACTURA'],
                            'source_operation_type' => $classification['source_operation_type'],
                            'source_operation_id' => $classification['source_operation_id'],
                            'source_fingerprint' => $this->stale ? str_repeat('0', 64) : $invoiceSource,
                            'business_source_fingerprint' => hash('sha256', 'fixture-business-source-123'),
                            'no_fiscal_change' => true,
                        ];
                    }
                },
            new FiscalNoEffectSourceEvidenceGuard(),
            'TEST'
        );
    }

    private function actor(string $request): array
    {
        return [
            'actor_id' => 'uc074-no-effect-operator',
            'roles' => ['SECRETARIA'],
            'request_id' => $request,
            'fiscal_correction_role' => 'SECRETARIA',
            'fiscal_correction_scope' => ['approve_no_fiscal_effect' => true],
        ];
    }

    private function proposal(): array
    {
        return [
            'reason_code' => 'NO_PRICE_OR_SERVICE_CHANGE',
            'source_operation_type' => 'CONTACT_CHANGE',
            'source_operation_id' => 'INSCRIPTION:123',
            'approval_evidence' => [
                'legal_basis' => 'The invoice fiscal identity is unchanged',
                'business_facts' => 'Only a contact phone number is updated',
                'no_fiscal_change_confirmed' => true,
            ],
        ];
    }
}
