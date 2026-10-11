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
