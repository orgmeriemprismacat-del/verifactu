<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\FiscalCorrectionApprovalService;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\FiscalCorrectionDecisionResolver;
use Prisma\Sif\Service\FiscalCorrectionSourceGuard;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\FiscalRectificationTypeCompatibility;
use Prisma\Sif\Service\InternalFiscalCorrectionScopeResolver;
use Prisma\Sif\Service\RectificationDecisionFingerprint;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class FiscalCorrectionApprovalServiceTest
{
    public function testUc074AuditFunctionalKeyLookupHasAnIndex(): void
    {
        $db = TestDatabase::fresh();
        $stmt = $db->prepare(
            "SELECT COLUMN_NAME
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'sif_audit_event'
               AND INDEX_NAME = 'idx_sif_audit_uc074_lookup'
             ORDER BY SEQ_IN_INDEX"
        );
        $stmt->execute();
        Assert::same(
            ['ACTION', 'REQUEST_ID', 'ID'],
            $stmt->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    public function testHumanApprovalProducesReusableBoundUc074Evidence(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|SOURCE|001'])
        );
        $actor = $this->fiscalActor('uc074-approve-case-001');
        $service = $this->service();

        $first = $service->approve(
            $db, $actor, $invoice['uuid_factura'],
            $this->correction(), $this->classification(), $this->evidence()
        );
        $retry = $service->approve(
            $db, $actor, $invoice['uuid_factura'],
            $this->correction(), $this->classification(), $this->evidence()
        );
        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $retry['idempotency_reused']);
        Assert::same($first['decision_event_uuid'], $retry['decision_event_uuid']);
        $snapshot = $db->prepare('SELECT CHANGESET_JSON FROM sif_audit_event WHERE UUID_EVENT = ?');
        $snapshot->execute([$first['decision_event_uuid']]);
        $changeset = json_decode((string) $snapshot->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        // MySQL JSON may reorder object keys. Keep strict field and type equality.
        $expected = $this->correction();
        ksort($expected);
        ksort($changeset['correction']);
        Assert::same($expected, $changeset['correction']);
        Assert::same($first['correction_fingerprint'], $changeset['correction_fingerprint']);
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());

        $resolved = (new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(),
            new FiscalCorrectionDecisionGuard()
        ))->resolve(
            $db, $first['decision_event_uuid'],
            $invoice['uuid_factura'], $this->correction()
        );
        Assert::same('R4', $resolved['invoice_type']);
        Assert::same('UC-74', $resolved['source_uc']);
    }

    public function testHumanApprovalRejectsMissingFiscalJustificationBeforeMutation(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|SOURCE|002'])
        );
        Assert::throws(SifException::class, fn () => $this->service()->approve(
            $db, $this->fiscalActor('uc074-approve-case-002'),
            $invoice['uuid_factura'],
            $this->correction(), $this->classification(),
            ['legal_basis' => 'unknown', 'business_facts' => 'unknown']
        ), 422);
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
    }

    public function testHumanApprovalDoesNotTrustUnresolvedCallerScope(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|SOURCE|003'])
        );
        Assert::throws(SifException::class, fn () => $this->service()->approve(
            $db,
            [
                'actor_id' => 'user-without-fiscal-role',
                'roles' => ['USOC_MANAGE'],
                'request_id' => 'uc074-approve-case-003',
            ],
            $invoice['uuid_factura'], $this->correction(),
            $this->classification(), $this->evidence()
        ), 403);
    }

    public function testHumanApprovalRejectsRequestIdReusedForDifferentPayload(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|SOURCE|004'])
        );
        $actor = $this->fiscalActor('uc074-approve-case-004');
        $this->service()->approve(
            $db, $actor, $invoice['uuid_factura'],
            $this->correction(), $this->classification(), $this->evidence()
        );
        $other = $this->correction();
        $other['amount'] = '-10.00';
        Assert::throws(SifException::class, fn () => $this->service()->approve(
            $db, $actor, $invoice['uuid_factura'],
            $other, $this->classification(), $this->evidence()
        ), 409);
    }

    public function testConcurrentApprovalKeyFailsClosedWhileHeldByAnotherMysqlSession(): void
    {
        $primary = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($primary)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|LOCKED|SOURCE'])
        );
        $otherConnection = TestDatabase::connect();
        $businessId = 'uc074-concurrency-held-001';
        $lockName = 'sif:uc074:' . substr(hash('sha256', $businessId), 0, 48);

        $lock = $primary->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$lockName]);
        Assert::same(1, (int) $lock->fetchColumn());

        try {
            // Simulate a concurrent writer owning the idempotency key.
            // GET_LOCK runs outside the approval transaction: the second
            // connection must reject instead of inserting another approval.
            Assert::throws(SifException::class, fn () => $this->service()->approve(
                $otherConnection,
                $this->fiscalActor('separate-hmac-request-001'),
                $invoice['uuid_factura'],
                $this->correction(),
                $this->classification(),
                $this->evidence(),
                $businessId
            ), 409);
            Assert::same(0, (int) $primary->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
            )->fetchColumn());
        } finally {
            $release = $primary->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }

        $approved = $this->service()->approve(
            $otherConnection,
            $this->fiscalActor('separate-hmac-request-002'),
            $invoice['uuid_factura'],
            $this->correction(),
            $this->classification(),
            $this->evidence(),
            $businessId
        );
        Assert::same(false, $approved['idempotency_reused']);
    }

    public function testOneApprovalRequestCannotAuthorizeDifferentInvoices(): void
    {
        $db = TestDatabase::fresh();
        $invoices = IssueInvoiceTest::serviceFor($db);
        $a = $invoices->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|SOURCE|A'])
        );
        $b = $invoices->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|SOURCE|B'])
        );

        $actor = $this->fiscalActor('uc074-same-business-key');
        $this->service()->approve(
            $db, $actor, $a['uuid_factura'],
            $this->correction(), $this->classification(), $this->evidence()
        );
        Assert::throws(SifException::class, fn () =>
            $this->service()->approve(
                $db, $actor, $b['uuid_factura'],
                $this->correction(), $this->classification(), $this->evidence()
            ), 409);

        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event
             WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
    }

    public function testFiscalApprovalIsInvalidatedIfOriginalFiscalSourceChanges(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|SOURCE|005'])
        );
        $result = $this->service()->approve(
            $db, $this->fiscalActor('uc074-approve-case-005'),
            $invoice['uuid_factura'],
            $this->correction(), $this->classification(), $this->evidence()
        );

        // The approval is bound to the original SIF fiscal/source snapshot:
        // changing even a mutable amount must invalidate its use.
        $stmt = $db->prepare('UPDATE factura SET TOTAL = TOTAL + 1 WHERE UUID_FACTURA = ?');
        $stmt->execute([$invoice['uuid_factura']]);

        Assert::throws(SifException::class, fn () =>
            (new FiscalCorrectionDecisionResolver(
                new FiscalCorrectionDecisionRepository(),
                new FiscalCorrectionDecisionGuard()
            ))->resolve(
                $db, $result['decision_event_uuid'],
                $invoice['uuid_factura'], $this->correction()
            ), 409);
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"
        )->fetchColumn());
    }

    public function testExplicitBusinessKeyCanBeReusedWithDifferentSignedTransportIds(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'UC074|SOURCE|006'])
        );
        $first = $this->service()->approve(
            $db, $this->fiscalActor('http-transport-001'),
            $invoice['uuid_factura'], $this->correction(),
            $this->classification(), $this->evidence(), 'uc074-business-006'
        );
        $second = $this->service()->approve(
            $db, $this->fiscalActor('http-transport-002'),
            $invoice['uuid_factura'], $this->correction(),
            $this->classification(), $this->evidence(), 'uc074-business-006'
        );
        Assert::same($first['decision_event_uuid'], $second['decision_event_uuid']);
        Assert::same(true, $second['idempotency_reused']);
    }

    public function testHumanReviewFingerprintIsRecheckedUnderInvoiceLockBeforeApproval(): void
    {
        $db=TestDatabase::fresh();
        $invoice=IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['idempotency_key'=>'UC074|EXPECTED|SOURCE']));
        $actor=$this->fiscalActor('uc074-expected-source'); $service=$this->service();
        Assert::throws(SifException::class,fn()=>$service->approve($db,$actor,$invoice['uuid_factura'],
            $this->correction(),$this->classification(),$this->evidence(),'expected-source-key',str_repeat('0',64)),409);
        Assert::same(0,(int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='FISCAL_CORRECTION_CLASSIFIED'")->fetchColumn());
        $repo=new ManualPaymentInvoiceRepository();
        $fingerprint=(new FiscalCorrectionSourceFingerprint())->calculate($repo->findByUuid($db,$invoice['uuid_factura']),$repo->findLatestFiscalRecordByUuid($db,$invoice['uuid_factura']));
        $approved=$service->approve($db,$actor,$invoice['uuid_factura'],$this->correction(),$this->classification(),$this->evidence(),'expected-source-key',$fingerprint);
        Assert::same(true,$approved['ok']);
    }

    private function fiscalActor(string $requestId): array
    {
        return (new InternalFiscalCorrectionScopeResolver(['RESPONSABLE_FISCAL']))
            ->resolve([
                'actor_id' => 'fiscal-controller',
                'roles' => ['RESPONSABLE_FISCAL'],
                'request_id' => $requestId,
            ]);
    }

    private function correction(): array
    {
        return [
            'amount' => '-20.00',
            'reason' => 'BAIXA_SOLLICITADA',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio fiscal autoritzada',
            'detail' => 'Import corregit per baixa',
        ];
    }

    private function classification(): array
    {
        return [
            'decision' => 'RECTIFICATION',
            'source_uc' => 'UC-74',
            'reason_code' => 'BAIXA_SOLLICITADA',
            'policy_version' => 'UC074-TEST-2026-10',
            'invoice_type' => 'R4',
            'rectification_mode' => 'DIFERENCIES',
        ];
    }

    private function evidence(): array
    {
        return [
            'legal_basis' => 'Justificacio fiscal seleccionada manualment per prova',
            'business_facts' => 'Baixa de curs amb import fiscal rectificat i economicament independent',
        ];
    }

    private function service(): FiscalCorrectionApprovalService
    {
        return new FiscalCorrectionApprovalService(
            new ManualPaymentInvoiceRepository(),
            new SifAuditEventRepository(new UuidGenerator()),
            new FiscalCorrectionDecisionGuard(),
            new FiscalRectificationTypeCompatibility(),
            new FiscalCorrectionSourceGuard(),
            new FiscalCorrectionSourceFingerprint(),
            new RectificationDecisionFingerprint(),
            'test'
        );
    }
}
