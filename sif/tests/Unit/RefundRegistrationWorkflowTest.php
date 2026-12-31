<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource;
use Prisma\Sif\Service\RefundRegistrationJournal;
use Prisma\Sif\Service\RefundRegistrationRequest;
use Prisma\Sif\Service\RefundRegistrationSourceResolver;
use Prisma\Sif\Service\RefundRegistrationWorkflow;
use Prisma\Sif\Service\RefundRegistrationNotificationService;
use Prisma\Sif\Service\RefundRegistrationReceiptClaim;
use Prisma\Sif\Service\RefundRegistrationMonetaryLineage;
use Prisma\Sif\Service\RefundRegistrationFundWriter;
use Prisma\Sif\Domain\CreditCompensationReceiptIdentity;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RefundWorkflowPdo;
use Prisma\Sif\Tests\Support\RefundCourseChangeFixture;
use Prisma\Sif\Tests\Support\RefundCancellationFixture;

/** Real workflow, gateway, writers and repositories. PDO models selected SQL, transactions and savepoints only. */
final class RefundRegistrationWorkflowTest
{
    public function testPreviewDoesNotCreateAnyMoneyAndRedactsPrivateEvidence(): void
    {
        $f = $this->fixture(); $view = $this->preview($f);
        Assert::same('PREVIEWED', $view['state']);
        Assert::same([2, 2, 3, 0], $this->money($f->db));
        Assert::same('60.00', $view['proposal']['amount']);
        Assert::same(2, count($view['proposal']['allocations']));
        Assert::same(false, str_contains(json_encode($view), $f->evidence['beneficiary']['destination_sha256']));
        Assert::same(false, str_contains(json_encode($view), $f->evidence['source_evidence_sha256']));
        Assert::same(false, str_contains(json_encode($view), $f->evidence['beneficiary']['ref']));
        Assert::same(['REQUESTED', 'SUCCEEDED'], array_column($f->db->state['audit_events'], 'RESULT'));
        Assert::same(['acquire', 'release'], array_column($f->db->lockCalls, 0));
    }

    public function testConfirmCreatesOneRefundForNInvoicesAndCompleteProvenance(): void
    {
        $f = $this->fixture(); $preview = $this->preview($f); $result = $this->confirm($f, $preview);
        Assert::same('COMPLETED', $result['state']);
        Assert::same('QUEUED', $result['notification']['status']);
        Assert::same([3, 4, 5, 3], $this->money($f->db));
        Assert::same(1, $f->db->paymentInsertAttempts);
        Assert::same(2, $result['result']['allocation_count']);
        Assert::same(1, count($f->db->state['operational']));
        Assert::same(3, count($f->db->state['sif_audit']));
        $payment = $f->db->state['payments'][$result['uuid_payment']];
        Assert::same(null, $payment['DS_ORDER']);
        Assert::same($f->evidence['external_refund_id'], $payment['PROVIDER_REF']);
        Assert::same($f->evidence['reference'], $payment['REFERENCIA_BANCARIA']);
        $events = $f->db->state['audit_events'];
        Assert::same(['VIEW', 'VIEW', 'LINK_REFUND', 'LINK_REFUND', 'VIEW', 'VIEW'], array_column($events, 'ACTION'));
        Assert::same(3, count(array_unique(array_column($events, 'REQUEST_ID'))));
        foreach ([0, 2, 4] as $i) {
            $terminal = json_decode($events[$i + 1]['CHANGESET_JSON'], true);
            Assert::same($events[$i]['UUID_EVENT'], $terminal['_uc086']['request_event_uuid']);
        }
    }

    public function testTransitionalScopeRegistersDirectRefundOnlyOnce(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $p = $this->preview($f);
        $first = $this->confirm($f, $p);
        $again = $this->confirm($f, $p);
        Assert::same('COMPLETED', $first['state']);
        Assert::same($first['uuid_payment'], $again['uuid_payment']);
        Assert::same(1, $f->db->paymentInsertAttempts);
        Assert::same([], $f->db->state['credits']);
    }

    public function testTransitionalNoticeHandoffNeverQueuesBeneficiaryEvenOnReplayOrModeChange(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $p = $this->preview($f);
        $first = $this->confirm($f, $p);
        Assert::same('INTERNAL_HANDOFF', $first['notification']['state']);
        Assert::same([], $f->db->state['notices']);
        $before = $this->money($f->db);
        $f->config['refund_registration']['transitional_only'] = false;
        $replay = $this->confirm($f, $p);
        $notice = $this->command($f, ['action' => 'queue_refund_notice', 'case_id' => $p['case_id']]);
        Assert::same('INTERNAL_HANDOFF', $replay['notification']['state']);
        Assert::same('INTERNAL_HANDOFF', $notice['notification']['state']);
        Assert::same($first['uuid_payment'], $replay['uuid_payment']);
        Assert::same($before, $this->money($f->db));
        Assert::same([], $f->db->state['notices']);
        $case = (new RefundRegistrationJournal())->load($f->db, $p['case_id'], false);
        Assert::throws(SifException::class, fn () => (new RefundRegistrationNotificationService($f->config))->plan($f->db, $case), 409);
    }

    public function testTransitionalMissingOriginalChargeFailsWithoutInventingMoney(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        unset($f->db->state['payments'][RefundWorkflowPdo::CHARGE]);
        $before = $this->money($f->db);
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        Assert::same($before, $this->money($f->db));
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testTransitionalScopeRejectsCreditAndUnspecifiedManualMethod(): void
    {
        $f = $this->creditFixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $before = $this->money($f->db);
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        Assert::same($before, $this->money($f->db));
        Assert::same(0, $f->db->paymentInsertAttempts);

        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $f->evidence['method'] = 'MANUAL';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testTransitionalScopeRevalidatesPreviouslyPreviewedCredit(): void
    {
        $f = $this->creditFixture();
        $p = $this->preview($f);
        $f->config['refund_registration']['transitional_only'] = true;
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }


    public function testTransitionalProjectionPlanUsesCommittedMovementsAndIsStableOnReplay(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $preview = $this->preview($f);
        $workflow = new RefundRegistrationWorkflow($f->db, $f->config, $f->readEvidence, $f->queueNotice);
        $f->db->beginTransaction();
        try {
            Assert::throws(SifException::class, fn () => $workflow->verifiedTransitionalProjectionPlan($preview['case_id']), 409);
        } finally {
            $f->db->rollBack();
        }
        $confirmed = $this->confirm($f, $preview);
        $before = $this->money($f->db);
        $f->db->beginTransaction();
        try {
            $first = $workflow->verifiedTransitionalProjectionPlan($preview['case_id']);
            Assert::same($first, $workflow->verifiedTransitionalProjectionPlan($preview['case_id']));
            Assert::same($confirmed['uuid_payment'], $first['uuid_payment']);
            Assert::same(6000, $first['refund_cents']);
            Assert::same([28, 29], array_column($first['enrollments'], 'enrollment_id'));
            Assert::same([4000, 2000], array_column($first['enrollments'], 'refund_cents'));
            Assert::same([1, 1], array_map(static fn ($row) => count($row['movement_uuids']), $first['enrollments']));
            Assert::same($before, $this->money($f->db));
        } finally {
            $f->db->rollBack();
        }
        Assert::same(1, $f->db->paymentInsertAttempts);
    }


    public function testSettledProjectionHandoffReadsOnlyOriginalJournalBaseline(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $preview = $this->preview($f);
        $confirmed = $this->confirm($f, $preview);
        $workflow = new RefundRegistrationWorkflow($f->db, $f->config, $f->readEvidence, $f->queueNotice);
        $rows = [28 => ['idpag' => 1028, 'before_cents' => 10000],
            29 => ['idpag' => 1029, 'before_cents' => 6000]];
        // Synthetic journal fixture only: capture is a separate, real WEB
        // transaction integration test; no production backfill is permitted.
        $this->mutateLatestCase($f->db, static function (&$case) use ($rows): void {
            $case['projection_baseline'] = $rows;
        });
        $before = $this->money($f->db);
        $f->db->beginTransaction();
        try {
            Assert::throws(SifException::class, fn () => $workflow->verifiedSettledTransitionalProjectionBaseline($preview['case_id']), 409);
            $handoff = $workflow->verifiedTransitionalSettlementHandoff($preview['case_id']);
            Assert::same($rows, $handoff['baseline']);
            Assert::same(RefundWorkflowPdo::PENDING_CASE, $handoff['pending_case_id']);
            Assert::same(1, $handoff['reservation_version']);
            Assert::same(6000, $handoff['plan']['refund_cents']);
            Assert::same([28, 29], array_keys($handoff['reserved_selection']));
            $f->db->state['pending_settlements'][$preview['case_id']] = [
                'case_id' => RefundWorkflowPdo::PENDING_CASE, 'uuid_payment' => $confirmed['uuid_payment'], 'cents' => 6000, 'version' => 2, 'action_name' => 'COMPLETED'];
            Assert::same($rows, $workflow->verifiedSettledTransitionalProjectionBaseline($preview['case_id']));
            $f->db->state['pending_settlements'][$preview['case_id']]['version'] = 1;
            Assert::throws(SifException::class, fn () => $workflow->verifiedSettledTransitionalProjectionBaseline($preview['case_id']), 409);
            $f->db->state['pending_settlements'][$preview['case_id']]['version'] = 3;
            $f->db->state['pending_settlements'][$preview['case_id']]['action_name'] = 'INCIDENT';
            Assert::throws(SifException::class, fn () => $workflow->verifiedSettledTransitionalProjectionBaseline($preview['case_id']), 409);
            $f->db->state['pending_settlements'][$preview['case_id']]['action_name'] = 'COMPLETED';
            Assert::same($rows, $workflow->verifiedSettledTransitionalProjectionBaseline($preview['case_id']));
            $this->mutateLatestCase($f->db, static function (&$case): void {
                $case['projection_baseline'][29]['idpag'] = 1028;
            });
            Assert::throws(SifException::class, fn () => $workflow->verifiedSettledTransitionalProjectionBaseline($preview['case_id']), 409);
            Assert::same($before, $this->money($f->db));
        } finally {
            $f->db->rollBack();
        }
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testTransitionalRegistrationRequiresAuthorizedExactReservedLots(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $before = $this->money($f->db);
        $raw = $this->previewInput($f);
        $raw['decision_ref'] = 'DEC-UNBOUND';
        Assert::throws(SifException::class, fn () => $this->command($f, $raw), 409);
        $f->db->state['pending_case']['state'] = 'DECISION_REQUIRED';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        $f->db->state['pending_case']['state'] = 'AUTHORIZED';
        $f->db->state['pending_lots'][0]['reserved_cents'] = 1000;
        $f->db->state['pending_lots'][1]['reserved_cents'] = 2000;
        $f->db->state['pending_lots'][2]['reserved_cents'] = 3000;
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        Assert::same($before, $this->money($f->db));
        Assert::same(0, $f->db->paymentInsertAttempts);
    }


    public function testTransitionalRegistrationSelectsReservedLotInsteadOfFirstFifoLot(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $f->db->state['pending_lots'][0]['reserved_cents'] = 0;
        $f->db->state['pending_lots'][1]['reserved_cents'] = 4000;
        $result = $this->confirm($f, $this->preview($f));
        Assert::same('COMPLETED', $result['state']);
        $edges = $f->db->state['provenance'];
        Assert::same(false, in_array(RefundWorkflowPdo::SOURCE_ONE, array_column($edges, 'UUID_SOURCE_MOVEMENT'), true));
        Assert::same(true, in_array(RefundWorkflowPdo::SOURCE_TWO, array_column($edges, 'UUID_SOURCE_MOVEMENT'), true));
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testTransitionalReceiptCannotBeReboundToAnotherPendingCase(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $first = $this->preview($f);
        $other = array_replace($this->previewInput($f), [
            'decision_ref' => 'FAC044:99999999-9999-4999-8999-999999999999',
        ]);
        Assert::throws(SifException::class, fn () => $this->command($f, $other), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
        Assert::same('COMPLETED', $this->confirm($f, $first)['state']);
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testCommittedReservationProofSurvivesReconciliationAndRejectsChangedLots(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $p = $this->preview($f);
        $r = $this->confirm($f, $p);
        $before = $this->money($f->db);
        $workflow = new RefundRegistrationWorkflow($f->db, $f->config, $f->readEvidence, $f->queueNotice);
        // FAC044 may consume/release the live reserve after registration.
        $f->db->state['pending_settlements'][$p['case_id']] = [
            'case_id' => RefundWorkflowPdo::PENDING_CASE, 'uuid_payment' => $r['uuid_payment'], 'cents' => 6000, 'version' => 2, 'action_name' => 'COMPLETED'];
        $f->db->state['pending_case']['version'] = 2;
        foreach ($f->db->state['pending_lots'] as &$lot) $lot['reserved_cents'] = 0;
        unset($lot);
        Assert::same($r['uuid_payment'], $this->confirm($f, $p)['uuid_payment']);
        $f->db->beginTransaction();
        try {
            Assert::same(6000, $workflow->verifiedSettledTransitionalProjectionPlan($p['case_id'])['refund_cents']);
            $this->mutateLatestCase($f->db, static function (&$case): void {
                $case['reservation_proof']['selection'][28] = ['99999999-9999-4999-8999-999999999999' => 4000];
            });
            Assert::throws(SifException::class, fn () => $workflow->verifiedSettledTransitionalProjectionPlan($p['case_id']), 409);
        } finally {
            $f->db->rollBack();
        }
        // Repeat outside the read transaction to exercise the ordinary ACK recovery.
        $this->mutateLatestCase($f->db, static function (&$case): void {
            $case['reservation_proof']['case_id'] = '99999999-9999-4999-8999-999999999999';
        });
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::same($before, $this->money($f->db));
        Assert::same(1, $f->db->paymentInsertAttempts);
        Assert::same([], $f->db->state['notices']);
    }

    public function testNewFac044ConfirmationRequiresBaselineButCompletedReplayDoesNot(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $f->withoutProjectionBaseline = true;
        $p = $this->preview($f);
        $before = $this->money($f->db);
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 503);
        Assert::same($before, $this->money($f->db));
        Assert::same(0, $f->db->paymentInsertAttempts);
        $f->withoutProjectionBaseline = false;
        $r = $this->confirm($f, $p);
        $f->withoutProjectionBaseline = true;
        Assert::same($r['uuid_payment'], $this->confirm($f, $p)['uuid_payment']);
        Assert::same(1, $f->db->paymentInsertAttempts);
        Assert::same([], $f->db->state['notices']);
    }

    public function testTransitionalRegistrationRevalidatesReservationVersionBeforeWrite(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $preview = $this->preview($f);
        $f->db->state['pending_case']['version'] = 2;
        Assert::throws(SifException::class, fn () => $this->confirm($f, $preview), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }


    public function testTransitionalRegistrationBlocksAnotherReceiptUntilFirstIsLinked(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $first = $this->confirm($f, $this->preview($f));
        $workflow = new RefundRegistrationWorkflow($f->db, $f->config, $f->readEvidence, $f->queueNotice);
        $f->db->beginTransaction();
        try {
            Assert::throws(SifException::class, fn () => $workflow->verifiedSettledTransitionalProjectionPlan($first['case_id']), 409);
        } finally {
            $f->db->rollBack();
        }
        // A distinct independently attested receipt must not spend an
        // authorization whose earlier confirmed movement has no settlement.
        $f->evidence['external_refund_id'] = 'SECOND-RETURN';
        $f->evidence['reference'] = 'SECOND-REFERENCE';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        Assert::same(1, $f->db->paymentInsertAttempts);
        $f->db->state['pending_settlements'][$first['case_id']] = [
            'case_id' => RefundWorkflowPdo::PENDING_CASE, 'uuid_payment' => $first['uuid_payment'], 'cents' => 6000, 'version' => 2, 'action_name' => 'COMPLETED'];
        $f->db->beginTransaction();
        try {
            $plan = $workflow->verifiedSettledTransitionalProjectionPlan($first['case_id']);
            Assert::same(RefundWorkflowPdo::PENDING_CASE, $plan['pending_case_id']);
            Assert::same(6000, $plan['refund_cents']);
            // Old completed refunds remain readable but cannot reconstruct a pre-return baseline.
            $this->mutateLatestCase($f->db, static function (&$case): void { unset($case['projection_baseline']); });
            Assert::throws(SifException::class, fn () => $workflow->verifiedSettledTransitionalProjectionBaseline($first['case_id']), 409);
            $f->db->state['pending_settlements'][$first['case_id']]['cents'] = 5999;
            Assert::throws(SifException::class, fn () => $workflow->verifiedSettledTransitionalProjectionPlan($first['case_id']), 409);
        } finally {
            $f->db->rollBack();
        }
        Assert::same(1, $f->db->paymentInsertAttempts);
    }


    public function testSuccessivePartialReturnsRequireExactPriorSettlementAndDoNotRepeatMoney(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $firstEvidence = $f->evidence;
        $firstEvidence['amount'] = '20.00';
        $firstEvidence['allocations'] = [array_replace($firstEvidence['allocations'][0], ['amount' => '20.00'])];
        $f->evidence = $firstEvidence;
        $p1 = $this->preview($f);
        $r1 = $this->confirm($f, $p1);
        Assert::same('INTERNAL_HANDOFF', $r1['notification']['state']);

        $secondEvidence = $firstEvidence;
        $secondEvidence['external_refund_id'] = 'SECOND-PARTIAL-RETURN';
        $secondEvidence['reference'] = 'SECOND-PARTIAL-REFERENCE';
        $secondEvidence['source_evidence_sha256'] = str_repeat('d', 64);
        $secondEvidence['evidence_id'] = str_repeat('b', 64);
        $f->db->state['imported_refund_evidence'][$secondEvidence['source_evidence_sha256']] =
            [['RESOURCE_ID' => $secondEvidence['evidence_id']]];
        $f->evidence = $secondEvidence;

        // Simulate FAC044's separately owned reconciliation; no production
        // settlement writer is added to UC028.
        $f->db->state['pending_case'] = array_replace($f->db->state['pending_case'], [
            'state' => 'PARTIAL', 'version' => 2, 'confirmed_cents' => 2000, 'reserved_cents' => 4000]);
        $f->db->state['pending_lots'][0]['reserved_cents'] = 0;
        $settlement = ['case_id' => RefundWorkflowPdo::PENDING_CASE, 'uuid_payment' => $r1['uuid_payment'], 'cents' => 2000, 'version' => 2, 'action_name' => 'PARTIAL'];
        $before = $this->money($f->db);
        $f->db->state['pending_settlements'][$p1['case_id']] = $settlement;
        // A settlement alone cannot release the next refund without the WEB ACK.
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        $workflow = new RefundRegistrationWorkflow($f->db, $f->config, $f->readEvidence, $f->queueNotice);
        $f->db->beginTransaction();
        try {
            $first = $workflow->verifiedTransitionalProjectionPlan($p1['case_id']);
        } finally {
            $f->db->rollBack();
        }
        $plan = \Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection::plan('REFUND', [[
            'movement_uuid' => $first['enrollments'][0]['movement_uuids'][0], 'origin' => 28, 'cents' => 2000,
        ]], [28 => ['idpag' => 1028, 'before_cents' => 10000]], $p1['case_id']);
        $prepared = ['UUID_EVENT' => '00000000-0000-4000-8000-000000000001',
            'RESOURCE_TYPE' => 'TRANSITIONAL_FUND_PROJECTION', 'RESOURCE_ID' => '28',
            'CORRELATION_ID' => $plan['operation'], 'ACTION' => 'FUND_PROJECTION_PREPARED',
            'RESULT' => 'PENDING', 'CAUSATION_ID' => null, 'BEFORE_HASH' => null,
            'AFTER_HASH' => $plan['sha256'], 'CHANGESET_JSON' => json_encode($plan, JSON_THROW_ON_ERROR)];
        $f->db->state['sif_audit'][] = $prepared;
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        Assert::same($before, $this->money($f->db));
        $f->db->state['sif_audit'][] = ['UUID_EVENT' => '00000000-0000-4000-8000-000000000002',
            'CAUSATION_ID' => $prepared['UUID_EVENT'], 'ACTION' => 'FUND_PROJECTION_ACK', 'RESULT' => 'APPLIED'] + $prepared;
        foreach ([
            ['case_id' => 'another-case'],
            ['uuid_payment' => RefundWorkflowPdo::CHARGE],
            ['cents' => 1999],
            ['version' => 1],
            ['action_name' => 'INCIDENT'],
        ] as $wrong) {
            $f->db->state['pending_settlements'][$p1['case_id']] = array_replace($settlement, $wrong);
            Assert::throws(SifException::class, fn () => $this->preview($f), 409);
            Assert::same($before, $this->money($f->db));
        }
        $f->db->state['pending_settlements'][$p1['case_id']] = $settlement;
        $p2 = $this->preview($f);
        $r2 = $this->confirm($f, $p2);
        Assert::same('COMPLETED', $r2['state']);
        Assert::same(false, $r1['uuid_payment'] === $r2['uuid_payment']);
        Assert::same(2, $f->db->paymentInsertAttempts);
        $after = $this->money($f->db);
        Assert::same($r2['uuid_payment'], $this->confirm($f, $p2)['uuid_payment']);
        $f->evidence = $firstEvidence;
        Assert::same($r1['uuid_payment'], $this->confirm($f, $p1)['uuid_payment']);
        Assert::same($after, $this->money($f->db));
        Assert::same([], $f->db->state['notices']);
    }

    public function testNewTransitionalConfirmCannotRunWhileReceiptIntakeOwnsLock(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $preview = $this->preview($f);
        $name = RefundRegistrationReceiptClaim::lockName('TEST', $f->evidence['source_evidence_sha256']);
        $f->db->refuseLock = $name;
        $before = $this->money($f->db);
        Assert::throws(SifException::class, fn () => $this->confirm($f, $preview), 409);
        Assert::same($before, $this->money($f->db));
        Assert::same(0, $f->db->paymentInsertAttempts);
        $f->db->refuseLock = null;
        $result = $this->confirm($f, $preview);
        Assert::same('COMPLETED', $result['state']);
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testNewFac044RefundCannotBypassBoundaryAfterModeChange(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $input = $this->previewInput($f);
        $preview = $this->preview($f);
        $f->config['refund_registration']['transitional_only'] = false;
        $before = $this->money($f->db);
        Assert::throws(SifException::class, fn () => $this->command($f, $input), 403);
        Assert::throws(SifException::class, fn () => $this->confirm($f, $preview), 403);
        Assert::same($before, $this->money($f->db));
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testDirectTransitionalPreviewAndConfirmRequireUniqueCommittedIntake(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $digest = $f->evidence['source_evidence_sha256'];
        $id = $f->evidence['evidence_id'];
        unset($f->db->state['imported_refund_evidence'][$digest]);
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        $f->db->state['imported_refund_evidence'][$digest] = [['RESOURCE_ID' => str_repeat('b', 64)]];
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        $f->db->state['imported_refund_evidence'][$digest] = [['RESOURCE_ID' => $id]];
        $preview = $this->preview($f);
        $f->db->state['imported_refund_evidence'][$digest][] = ['RESOURCE_ID' => str_repeat('b', 64)];
        $before = $this->money($f->db);
        Assert::throws(SifException::class, fn () => $this->confirm($f, $preview), 409);
        Assert::same($before, $this->money($f->db));
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testContextualPreviewResolvesOnlyUniqueImportedVerifiedReceipt(): void
    {
        $f = $this->fixture();
        $f->config['refund_registration']['transitional_only'] = true;
        $digest = $f->evidence['source_evidence_sha256'];
        unset($f->db->state['imported_refund_evidence'][$digest]);
        $command = ['action' => 'preview_pending_refund', 'pending_case_id' => RefundWorkflowPdo::PENDING_CASE,
            'source_sha256' => $digest];
        Assert::throws(SifException::class, fn () => $this->command($f, $command), 409);
        $f->db->state['imported_refund_evidence'][$digest] = [
            ['RESOURCE_ID' => $f->evidence['evidence_id']], ['RESOURCE_ID' => str_repeat('b', 64)]];
        Assert::throws(SifException::class, fn () => $this->command($f, $command), 409);
        $f->db->state['imported_refund_evidence'][$digest] = [['RESOURCE_ID' => $f->evidence['evidence_id']]];
        Assert::throws(SifException::class, fn () => $this->command($f, $command + ['amount' => '60.00']), 422);
        $preview = $this->command($f, $command);
        Assert::same('PREVIEWED', $preview['state']);
        Assert::same('FAC044:' . RefundWorkflowPdo::PENDING_CASE, $preview['proposal']['decision_ref']);
        Assert::same('60.00', $preview['proposal']['amount']);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testMultipleEnrollmentsOfOneInvoiceAreAggregatedExactly(): void
    {
        $f = $this->fixture();
        $newSource = '99999999-9999-4999-8999-999999999999';
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_TWO]['IMPORT'] = '60.00';
        $f->db->state['funds'][$newSource] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_TWO],
            ['ID' => 4, 'UUID_MOVEMENT' => $newSource, 'IDEMPOTENCY_KEY' => 'SOURCE-4', 'ID_INSC_DESTI' => 30, 'IMPORT' => '20.00']);
        $f->evidence['allocations'][] = array_replace($f->evidence['allocations'][0], ['source_enrollment_id' => 30, 'amount' => '10.00']);
        $f->evidence['amount'] = '70.00';
        $r = $this->confirm($f, $this->preview($f));
        Assert::same(3, $r['result']['allocation_count']); Assert::same(2, $r['result']['invoice_count']);
        $rows = array_values(array_filter($f->db->state['allocations'], fn ($a) => $a['UUID_PAYMENT'] === $r['uuid_payment']));
        Assert::same(['50.00', '20.00'], array_column($rows, 'IMPORT_ASSIGNAT'));
    }

    public function testReplayAndStatusUseCommittedEffectsWithoutRecalculatingSpentFunds(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $first = $this->confirm($f, $p);
        $before = $this->money($f->db); $second = $this->confirm($f, $p);
        Assert::same($first['uuid_payment'], $second['uuid_payment']); Assert::same(true, $second['idempotency_reused']);
        Assert::same($before, $this->money($f->db)); Assert::same(1, $f->db->paymentInsertAttempts);
        $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
        Assert::same($first['uuid_payment'], $status['uuid_payment']);
        Assert::same(1, count($f->db->state['notices']));
        Assert::same(1, count($f->db->state['operational']));
    }

    public function testSourceDriftRejectsConfirmationAndCanBePreviewedAgain(): void
    {
        $f = $this->fixture(); $p = $this->preview($f);
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_TWO]['NOTES'] = 'reconciled source';
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
        $next = $this->preview($f); Assert::notSame($p['preview_hash'], $next['preview_hash']);
        Assert::same('COMPLETED', $this->confirm($f, $next)['state']);
    }

    public function testExpiredPreviewRejectsBeforeMoney(): void
    {
        $f = $this->fixture(); $p = $this->preview($f);
        $this->mutateLatestCase($f->db, static function (&$case) { $case['expires_at'] = time() - 1; });
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testChangedEvidenceCannotRewriteFrozenDestinationOrDecision(): void
    {
        $f = $this->fixture(); $p = $this->preview($f);
        $f->evidence['beneficiary']['destination_sha256'] = str_repeat('9', 64);
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testUnavailableEvidencePreservesFinancialStatusAndPreventsConfirmation(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $r = $this->confirm($f, $p); $f->evidenceUnavailable = true;
        $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
        Assert::same('COMPLETED', $status['state']); Assert::same($r['uuid_payment'], $status['uuid_payment']);
        Assert::same('UNAVAILABLE', $status['external_evidence_state']);
        Assert::same(false, $status['proposal']['beneficiary']['destination_verified']);
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 503);
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testWrongActorAndReadOnlyRoleAreAuditedRejections(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $f->actor['actor_id'] = 'another-operator';
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 403);
        $f->actor['actor_id'] = 'accounting-test'; $f->actor['roles'] = ['AUDITOR'];
        Assert::same('PREVIEWED', $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']])['state']);
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 403);
        Assert::same('REJECTED', end($f->db->state['audit_events'])['RESULT']);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testBrowserMoneyAndActorFieldsAreRejectedBeforeEvidenceRead(): void
    {
        foreach (['amount', 'actor_id', 'provider_verified', 'destination', 'idempotency_key'] as $field) {
            $f = $this->fixture(); $raw = $this->previewInput($f) + [$field => 'spoof'];
            Assert::throws(SifException::class, fn () => $this->command($f, $raw), 422);
            Assert::same(0, $f->evidenceReads); Assert::same(['REQUESTED', 'REJECTED'], array_column($f->db->state['audit_events'], 'RESULT'));
        }
    }

    public function testPlanRejectsUnbalancedMoneyDuplicateSourcesAndMoreThanFiftyParts(): void
    {
        $f = $this->fixture(); $resolver = new RefundRegistrationSourceResolver();
        $bad = $f->evidence; $bad['amount'] = '60.01'; Assert::throws(SifException::class, fn () => $resolver->plan($bad), 409);
        $bad = $f->evidence; $bad['allocations'][] = $bad['allocations'][0]; $bad['amount'] = '100.00';
        Assert::throws(SifException::class, fn () => $resolver->plan($bad), 409);
        $bad = $f->evidence; $bad['allocations'] = array_fill(0, 51, $bad['allocations'][0]);
        Assert::throws(SifException::class, fn () => $resolver->plan($bad), 409);
        foreach ([60, 60.0, '60.001', '6e1'] as $amount) {
            Assert::throws(SifException::class, fn () => RefundRegistrationSourceResolver::cents($amount), 409);
        }
    }

    public function testAttestedOwnerAndConsentAreRequiredWithoutFiscalRecipientInference(): void
    {
        $f = $this->fixture(); $f->evidence['beneficiary']['ref'] = 'different-owner';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        foreach ($f->evidence['allocations'] as &$part) { $part['ownership_basis'] = 'ASSIGNMENT'; $part['consent_evidence_ref'] = 'SIGNED-CONSENT-28'; }
        unset($part);
        Assert::same('PREVIEWED', $this->preview($f)['state']);
    }

    public function testUnconfirmedChargeAndAnotherInvoiceCannotFundRefund(): void
    {
        $f = $this->fixture(); $f->db->state['payments'][RefundWorkflowPdo::CHARGE]['ESTAT'] = 'PENDING';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        $f = $this->fixture(); $f->evidence['allocations'][0]['uuid_factura'] = RefundWorkflowPdo::INVOICE_TWO;
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
    }

    public function testTransferredSourcesAndIncompleteOriginalReceiptListAreRejected(): void
    {
        $f = $this->fixture(); $f->db->state['funds'][RefundWorkflowPdo::SOURCE_TWO]['MOVEMENT_TYPE'] = 'INTERNAL_TRANSFER';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        $f = $this->fixture(); $f->evidence['allocations'][0]['origin_payment_uuids'] = [RefundWorkflowPdo::CHARGE_TWO];
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
    }

    public function testNthFundFailureRollsBackRefundAllocationsAndFirstProvenance(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $before = $this->money($f->db); $f->db->failure = 'second-fund';
        $error = Assert::throws(\RuntimeException::class, fn () => $this->confirm($f, $p));
        Assert::same('injected second fund failure', $error->getMessage());
        Assert::same($before, $this->money($f->db)); Assert::same([], $f->db->state['claims']);
        Assert::same(1, count($f->db->state['sif_audit'])); Assert::same([], $f->db->state['operational']);
        Assert::same(['REQUESTED', 'FAILED'], array_column(array_slice($f->db->state['audit_events'], -2), 'RESULT'));
        $f->db->failure = null; Assert::same('COMPLETED', $this->confirm($f, $p)['state']);
    }

    public function testPartialProvenanceAndSuccessTraceFailuresRollBackAllEconomicEffects(): void
    {
        foreach (['second-provenance' => 'injected second provenance failure', 'terminal' => 'injected refund terminal failure',
            'completed-journal' => 'injected case journal failure', 'operational' => 'injected operational event failure'] as $failure => $message) {
            $f = $this->fixture(); $p = $this->preview($f); $before = $this->money($f->db); $f->db->failure = $failure;
            $error = Assert::throws(\RuntimeException::class, fn () => $this->confirm($f, $p));
            Assert::same($message, $error->getMessage());
            Assert::same($before, $this->money($f->db)); Assert::same(1, count($f->db->state['sif_audit']));
            Assert::same([], $f->db->state['operational']); Assert::same(false, $f->db->inTransaction());
        }
    }

    public function testCheckedLockAndSourceSqlFailClosedForPrepareExecuteAndSqlstate(): void
    {
        foreach (['GET_LOCK', 'SELECT UUID_FACTURA, NUM_VISIBLE'] as $sql) {
            foreach (['prepare', 'execute', 'state'] as $mode) {
                $f = $this->fixture(); $f->db->failSql = $sql; $f->db->failMode = $mode;
                Assert::throws(SifException::class, fn () => $this->preview($f), 503);
                Assert::same([2, 2, 3, 0], $this->money($f->db));
            }
        }
    }

    public function testRejectedBeginAndCommitCannotReturnFinancialSuccess(): void
    {
        foreach (['refuseBegin', 'refuseCommit'] as $field) {
            $f = $this->fixture(); $p = $this->preview($f); $f->db->$field = true;
            Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 503);
            Assert::same([2, 2, 3, 0], $this->money($f->db)); Assert::same(false, $f->db->inTransaction());
        }
    }

    public function testLostCommitAcknowledgementRecoversStatusWithoutSecondRefund(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $f->db->loseCommitAck = true;
        $error = Assert::throws(\RuntimeException::class, fn () => $this->confirm($f, $p));
        Assert::same('lost commit acknowledgement', $error->getMessage());
        $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
        Assert::same('COMPLETED', $status['state']); Assert::same('PENDING', $status['notification']['status']);
        $replay = $this->confirm($f, $p); Assert::same($status['uuid_payment'], $replay['uuid_payment']);
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testPostCommitNoticeFailureIsRecoverableWithoutRepeatingMoney(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $f->failNotice = true; $r = $this->confirm($f, $p);
        Assert::same('COMPLETED', $r['state']); Assert::same('PENDING', $r['notification']['status']);
        Assert::same([], $f->db->state['notices']); $before = $this->money($f->db);
        $f->failNotice = false; $notice = $this->command($f, ['action' => 'queue_refund_notice', 'case_id' => $p['case_id']]);
        Assert::same('QUEUED', $notice['notification']['status']); Assert::same($before, $this->money($f->db));
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testQueueBeforeFinancialCompletionIsRejected(): void
    {
        $f = $this->fixture(); $p = $this->preview($f);
        Assert::throws(SifException::class, fn () => $this->command($f, ['action' => 'queue_refund_notice', 'case_id' => $p['case_id']]), 409);
        Assert::same([], $f->db->state['notices']);
    }

    public function testReleaseFailurePreservesConfirmedFinancialResultAndIsVisible(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $f->db->refuseRelease = true;
        $r = $this->confirm($f, $p); Assert::same('COMPLETED', $r['state']); Assert::same('REVIEW_REQUIRED', $r['lock_release_state']);
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testExternalReceiptReuseChecksMetadataAndEntirePlanBeforeAdoption(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $first = $this->confirm($f, $p);
        $uuid = $first['uuid_payment']; $f->db->state['sif_audit'] = []; $f->db->state['payments'][$uuid]['IDEMPOTENCY_KEY'] = 'REFUND|REF:' . $f->evidence['reference'];
        $p = $this->preview($f); $r = $this->confirm($f, $p);
        Assert::same($uuid, $r['uuid_payment']); Assert::same(true, $r['idempotency_reused']); Assert::same(1, $f->db->paymentInsertAttempts);
        Assert::same(false, str_contains(json_encode($r), $f->evidence['reference']));
        $terminals = array_values(array_filter($f->db->state['audit_events'], static fn ($e) => $e['ACTION'] === 'LINK_REFUND' && $e['RESULT'] === 'REUSED'));
        Assert::same('REFUND|REF:' . $f->evidence['reference'], end($terminals)['PAYMENT_IDEMPOTENCY_KEY']);
        $f->db->state['sif_audit'] = []; $f->db->state['payments'][$uuid]['METODE'] = 'MANUAL';
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
    }

    public function testCompletedCaseDoesNotHideMissingProvenanceOrExtraFundExits(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $this->confirm($f, $p); array_pop($f->db->state['provenance']);
        Assert::throws(SifException::class, fn () => $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]), 409);
    }

    public function testExistingMonetaryCreditIsConsumedWithoutSecondEnrollmentExit(): void
    {
        $f = $this->creditFixture(); $p = $this->preview($f); $beforeFunds = count($f->db->state['funds']);
        $r = $this->confirm($f, $p);
        Assert::same('COMPLETED', $r['state']); Assert::same('30.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
        Assert::same($beforeFunds, count($f->db->state['funds']));
        Assert::same(0, count(array_filter($f->db->state['funds'], static fn ($m) => $m['MOVEMENT_TYPE'] === 'REFUND_EXIT')));
        $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE'] = '10.00';
        $replay = $this->confirm($f, $p); Assert::same($r['uuid_payment'], $replay['uuid_payment']);
        Assert::same('10.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
    }

    public function testHistoricalCashRedemptionReusesCompletedNativeApprovalWithoutWriting(): void
    {
        $f = $this->creditFixture(); $p = $this->preview($f); $result = $this->confirm($f, $p);
        $db = $f->db; $credit = RefundWorkflowPdo::CREDIT;
        $before = $db->state;
        $db->beginTransaction();
        try {
            $read = static fn () => RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db, $db->state['credits'][$credit]);
            $proof = $read();
            $redemption = $proof['historical_redemptions'][$credit][$result['uuid_payment']];
            Assert::same($result['uuid_payment'], $redemption['payment']['UUID_PAYMENT']);
            Assert::same('20.00', $redemption['record']['amount']);
            Assert::same([], $redemption['receipt_movements']);
            Assert::same($before, $db->state);
            // The aggregate debit and its digest are not a sufficient approval.
            $db->state['sif_audit'] = array_values(array_filter($before['sif_audit'],
                static fn ($r) => $r['RESOURCE_TYPE'] !== 'REFUND_REGISTRATION_CASE'
                    || (json_decode($r['CHANGESET_JSON'],true)['case']['state'] ?? null) !== 'COMPLETED'));
            Assert::throws(SifException::class, $read, 409);
            $db->state = $before;
            $db->state['credits'][$credit]['IMPORT_DISPONIBLE'] = '29.99';
            Assert::throws(SifException::class, $read, 409);
            $db->state = $before;
        } finally { $db->rollBack(); }
        Assert::same($before, $db->state);
    }

    public function testHistoricalForeignTransferUsesNativeRetainedInvoiceBinding(): void
    {
        $f = $this->courseChangeFixture('NONE');
        $db = $f->db; $uuid = $f->courseTransfer['uuid_movement']; $before = $db->state;
        $db->beginTransaction();
        try {
            $read = static fn () => RefundRegistrationMonetaryLineage::inspectHistoricalTransferBinding($db, $db->state['funds'][$uuid]);
            $binding = $read();
            Assert::same(RefundWorkflowPdo::INVOICE, $binding['source_invoice']);
            Assert::same(RefundWorkflowPdo::INVOICE, $binding['destination_invoice']);
            Assert::same(28, $binding['source_enrollment_id']);
            Assert::same(29, $binding['destination_enrollment_id']);
            Assert::same($before, $db->state);
            $db->state['funds'][$uuid]['IDEMPOTENCY_KEY'] = 'UNBOUND';
            Assert::throws(SifException::class, $read, 409);
            $db->state = $before;
        } finally { $db->rollBack(); }
    }

    public function testCreditZeroRemainderBecomesUsedAndReplayRemainsReadable(): void
    {
        $f = $this->creditFixture(); $f->evidence['amount'] = '50.00'; $f->evidence['allocations'][0]['amount'] = '50.00';
        $p = $this->preview($f); $this->confirm($f, $p);
        Assert::same('USED', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['ESTAT']);
        Assert::same('COMPLETED', $this->confirm($f, $p)['state']);
    }

    public function testPromotionalWrongOwnerAndInsufficientCreditAreRejected(): void
    {
        foreach (['no-backing', 'wrong-owner', 'insufficient'] as $defect) {
            $f = $this->creditFixture();
            if ($defect === 'no-backing') $f->db->state['funds'] = array_filter($f->db->state['funds'], static fn ($r) => $r['MOVEMENT_TYPE'] !== 'CREDIT_CREATE');
            if ($defect === 'wrong-owner') $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['HOLDER_ID'] = 'other-owner';
            if ($defect === 'insufficient') $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE'] = '10.00';
            Assert::throws(SifException::class, fn () => $this->preview($f), 409); Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testCreditUpdateMustAffectExactlyOneRowAndRollbackRefundOnFailure(): void
    {
        $f = $this->creditFixture(); $p = $this->preview($f); $before = $this->money($f->db); $f->db->failure = 'credit-update';
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::same($before, $this->money($f->db)); Assert::same('50.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
        Assert::same(1, count($f->db->state['sif_audit']));
    }

    public function testMixedDirectAndCreditPlanRollsBackCreditWhenLaterTraceFails(): void
    {
        $f = $this->creditFixture(); $other = $this->fixture()->evidence['allocations'][1];
        $f->evidence['allocations'][] = $other; $f->evidence['amount'] = '40.00';
        $p = $this->preview($f); $f->db->failure = 'operational';
        $error = Assert::throws(\RuntimeException::class, fn () => $this->confirm($f, $p));
        Assert::same('injected operational event failure', $error->getMessage());
        Assert::same('50.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
        Assert::same(2, count($f->db->state['payments'])); Assert::same(1, count($f->db->state['sif_audit']));
    }

    public function testCreditCannotUseProvenanceFromAnEqualOrFutureLedgerId(): void
    {
        foreach ([4, 5] as $sourceId) {
            $f = $this->creditFixture(); $f->db->state['funds'][RefundWorkflowPdo::SOURCE_TWO]['ID'] = $sourceId;
            Assert::throws(SifException::class, fn () => $this->preview($f), 409);
            Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testRealPrivateSignedSourceConnectsToWorkflowForTransferAndRedsys(): void
    {
        foreach (['TRANSFERENCIA', 'REDSYS'] as $method) {
            $f = $this->fixture();
            $directory = sys_get_temp_dir() . '/uc028-workflow-proof-' . bin2hex(random_bytes(8));
            if (!mkdir($directory, 0700)) throw new \RuntimeException('Could not create synthetic proof directory');
            $paths = [];
            try {
                $keyPair = sodium_crypto_sign_keypair(); $secret = sodium_crypto_sign_secretkey($keyPair);
                $public = sodium_crypto_sign_publickey($keyPair);
                $bytes = 'Synthetic settled refund source only; no bank or personal data.';
                $document = $f->evidence; unset($document['evidence_id']);
                $document['method'] = $method; $document['source_evidence_sha256'] = hash('sha256', $bytes);
                $document['signature'] = base64_encode(sodium_crypto_sign_detached(RefundRegistrationEvidenceVerifier::signingMessage($document), $secret));
                $f->config['refund_registration'] += ['private_evidence_dir' => $directory, 'evidence_import_enabled' => true,
                    'evidence_keys' => ['SYNTHETIC' => ['public_key_hex' => bin2hex($public), 'environment' => 'test',
                        'methods' => [$method], 'providers' => ['SYNTHETIC-BANK']]]];
                $source = new RefundRegistrationEvidenceSource($f->config);
                $imported = $source->import($document, $bytes);
                $id = $imported['evidence_id']; $paths = [$directory . '/' . $id . '.json', $directory . '/' . $id . '.source'];
                $f->evidence['evidence_id'] = $id; $f->readEvidence = null;
                $p = $this->preview($f); $r = $this->confirm($f, $p);
                Assert::same('COMPLETED', $r['state']); Assert::same($method, $r['proposal']['method']);
                Assert::same('VERIFIED', $r['external_evidence_state']);
                Assert::same(1, $f->db->paymentInsertAttempts); Assert::same(null, $f->db->state['payments'][$r['uuid_payment']]['DS_ORDER']);
                file_put_contents($paths[1], 'tampered synthetic source');
                $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
                Assert::same('REVIEW', $status['external_evidence_state']); Assert::same($r['uuid_payment'], $status['uuid_payment']);
                Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
            } finally {
                foreach ($paths as $path) if (is_file($path)) unlink($path);
                rmdir($directory);
            }
        }
    }

    public function testSilentSharedReceiptClaimAndProvenanceWritesCannotCommitIncompleteMoney(): void
    {
        foreach (['INSERT INTO payment_external_receipt_claim', 'INSERT INTO enrollment_fund_movement_provenance'] as $sql) {
            $f = $this->fixture(); $p = $this->preview($f); $before = $this->money($f->db);
            $f->db->failSql = $sql; $f->db->failMode = 'execute';
            Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 503);
            Assert::same($before, $this->money($f->db)); Assert::same(1, count($f->db->state['sif_audit']));
            Assert::same([], $f->db->state['operational']);
        }
    }

    public function testTwoScopedTransfersPreservePartialAmountsAndConsumeOnlyImmediateSource(): void
    {
        $f = $this->transferFixture(); $f->db->beginTransaction();
        $part = $f->evidence['allocations'][0];
        $plan = (new RefundRegistrationMonetaryLineage($f->db, $part))->availableSources();
        Assert::same([['uuid_source_movement' => $f->transferTwo, 'amount' => '10.00']], $plan['selection']);
        Assert::same('30.00', $plan['sources'][0]['available']);
        $before = $f->db->state['provenance'];
        $payment = $this->seedRefund($f, '10.00');
        $caseId = str_repeat('b', 64);
        $written = (new RefundRegistrationFundWriter())->persist($f->db, $part, $payment, $caseId, 1);
        Assert::same($before, array_slice($f->db->state['provenance'], 0, count($before)));
        Assert::same($f->transferTwo, end($f->db->state['provenance'])['UUID_SOURCE_MOVEMENT']);
        Assert::same('10.00', end($f->db->state['provenance'])['IMPORT']);
        $after = (new RefundRegistrationMonetaryLineage($f->db, $part))->availableSources();
        Assert::same('20.00', $after['sources'][0]['available']);
        Assert::same('10.00', $written['amount']);
        $f->db->rollBack();
    }

    public function testIndirectWorkflowCommitsOnlyProvenExitAndReplaysWithoutDuplication(): void
    {
        $f = $this->transferFixture(); $p = $this->preview($f);
        $this->assertCompatibleIndirectExit($f, $p);
        $f = $this->transferFixture(); $p = $this->preview($f); $before = $this->money($f->db);
        $f->db->failure = 'operational';
        Assert::throws(\RuntimeException::class, fn () => $this->confirm($f, $p));
        Assert::same($before, $this->money($f->db));
        Assert::same('PREVIEWED', $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']])['state']);
    }

    /** The shared #903 consumer now accepts a completed, proven UC028 indirect exit. */
    private function assertCompatibleIndirectExit(\stdClass $f, array $p): void
    {
        $before = $this->money($f->db);
        $funds = $f->db->state['funds'];
        $edges = $f->db->state['provenance'];
        $result = $this->confirm($f, $p);
        Assert::same('COMPLETED', $result['state']);
        $after = $this->money($f->db);
        Assert::same($before[0]+1, $after[0]);
        Assert::same($before[1]+1, $after[1]);
        Assert::same($before[2]+1, $after[2]);
        Assert::same($before[3]+1, $after[3]);
        foreach ($funds as $id=>$row) Assert::same($row, $f->db->state['funds'][$id]);
        Assert::same($edges, array_slice($f->db->state['provenance'], 0, count($edges)));
        $new = array_values(array_diff_key($f->db->state['funds'], $funds));
        Assert::same('REFUND_EXIT', $new[0]['MOVEMENT_TYPE']);
        Assert::same($result['uuid_payment'], $new[0]['UUID_PAYMENT']);
        Assert::same($f->evidence['amount'], $new[0]['IMPORT']);
        Assert::same($result['uuid_payment'], $this->confirm($f, $p)['uuid_payment']);
        Assert::same($after, $this->money($f->db));
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testMissingTransferScopesReversedAncestorsAndCyclesAreRejected(): void
    {
        foreach (['missing-scope', 'reversed', 'cycle'] as $defect) {
            $f = $this->transferFixture();
            if ($defect === 'missing-scope') $f->db->state['funds'][$f->transferOne]['SOURCE_UUID_FACTURA'] = null;
            if ($defect === 'reversed') {
                $uuid = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
                $f->db->state['funds'][$uuid] = array_replace($f->db->state['funds'][$f->transferOne],
                    ['ID' => 6, 'UUID_MOVEMENT' => $uuid, 'MOVEMENT_TYPE' => 'REVERSAL', 'REVERSES_UUID_MOVEMENT' => $f->transferOne]);
            }
            if ($defect === 'cycle') $f->db->state['provenance'][0]['UUID_SOURCE_MOVEMENT'] = $f->transferTwo;
            Assert::throws(SifException::class, fn () => $this->preview($f), 409);
            Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testAWholeForeignPayerLotIsPreservedWhileTheAttestedLotFundsTheReturn(): void
    {
        $f = $this->fixture();
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE]['UUID_FACTURA'] = RefundWorkflowPdo::INVOICE;
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE]['ID_INSC_DESTI'] = 28;
        $f->db->state['allocations'][1]['UUID_FACTURA'] = RefundWorkflowPdo::INVOICE;
        $f->evidence['allocations'] = [array_replace($f->evidence['allocations'][0], ['amount' => '10.00'])]; $f->evidence['amount'] = '10.00';
        $r = $this->confirm($f, $this->preview($f)); Assert::same('COMPLETED', $r['state']);
        Assert::same('60.00', $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE]['IMPORT']);
        Assert::same(0, count(array_filter($f->db->state['provenance'], static fn ($r) => $r['UUID_SOURCE_MOVEMENT'] === RefundWorkflowPdo::SOURCE_THREE)));
    }

    public function testPartialRefundCannotAttributeAMixedTransferToOnlyItsFirstRoot(): void
    {
        $f = $this->transferFixture();
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE]['UUID_FACTURA'] = RefundWorkflowPdo::INVOICE;
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE]['ID_INSC_DESTI'] = 28;
        $f->db->state['allocations'][1]['UUID_FACTURA'] = RefundWorkflowPdo::INVOICE;
        $f->db->state['provenance'][1]['UUID_SOURCE_MOVEMENT'] = RefundWorkflowPdo::SOURCE_THREE;
        Assert::throws(SifException::class, fn () => $this->preview($f), 409);
        $f->evidence['allocations'][0]['origin_payment_uuids'][] = RefundWorkflowPdo::CHARGE_TWO;
        Assert::same('PREVIEWED', $this->preview($f)['state']);
    }

    public function testCreditCreatedFromTransferredMoneyCanBeRefundedWithoutNewFundExit(): void
    {
        $f = $this->transferredCreditFixture(); $p = $this->preview($f); $funds = $f->db->state['funds']; $edges = $f->db->state['provenance'];
        $r = $this->confirm($f, $p);
        Assert::same('COMPLETED', $r['state']); Assert::same('20.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
        Assert::same($funds, $f->db->state['funds']); Assert::same($edges, $f->db->state['provenance']);
        Assert::same($r['uuid_payment'], $this->confirm($f, $p)['uuid_payment']);
    }

    public function testAppliedCreditBridgeUsesCanonicalReceiptIdentityAndPreservesAncestorDebit(): void
    {
        $f = $this->appliedCreditFixture(); $p = $this->preview($f);
        $this->assertCompatibleIndirectExit($f, $p);
        Assert::same('30.00', $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE']);
        $f = $this->appliedCreditFixture();
        $f->db->state['payments'][$f->compensation]['PROVIDER_REF'] = RefundWorkflowPdo::CREDIT;
        Assert::same('PREVIEWED', $this->preview($f)['state']); // Historical canonical identity is still accepted.
    }

    public function testWrongCreditBridgeOverspentBalanceAndContradictoryAllocationCannotAuthorizeMoney(): void
    {
        foreach (['reference', 'balance', 'allocation', 'foreign-credit-owner'] as $defect) {
            $f = $this->appliedCreditFixture();
            if ($defect === 'reference') $f->db->state['payments'][$f->compensation]['PROVIDER_REF'] = 'WRONG-CREDIT';
            if ($defect === 'balance') $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE'] = '40.00';
            if ($defect === 'allocation') $f->db->state['allocations'][1]['TIPUS_ASSIGNACIO'] = 'INVOICE_REFUND';
            if ($defect === 'foreign-credit-owner') $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['HOLDER_ID'] = 'ANOTHER-OWNER';
            Assert::throws(SifException::class, fn () => $this->preview($f), 409); Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testUnattributedAndPartiallyAttributedHistoricalRefundsBlockAnotherReturn(): void
    {
        foreach (['no-exit', 'no-provenance', 'partial-provenance'] as $defect) {
            $f = $this->fixture(); $f->evidence['amount'] = '50.00';
            $f->evidence['allocations'] = [array_replace($f->evidence['allocations'][0], ['amount' => '50.00'])];
            $payment = $this->seedRefund($f, '40.00');
            if ($defect !== 'no-exit') {
                $uuid = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
                $f->db->state['funds'][$uuid] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE],
                    ['ID' => 4, 'UUID_MOVEMENT' => $uuid, 'MOVEMENT_TYPE' => 'REFUND_EXIT', 'UUID_PAYMENT' => $payment,
                        'ID_INSC_ORIGEN' => 28, 'ID_INSC_DESTI' => null, 'IMPORT' => '40.00']);
                if ($defect === 'partial-provenance') $this->edge($f, $uuid, RefundWorkflowPdo::SOURCE_ONE, '20.00');
            }
            $f->evidence['external_refund_id'] = 'NEW-RETURN'; $f->evidence['reference'] = 'NEW-RETURN-REF';
            Assert::throws(SifException::class, fn () => $this->preview($f), 409); Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testUnknownCurrentCreditStatePreservesHistoricalRefundButPreventsNewSpending(): void
    {
        $f = $this->creditFixture(); $p = $this->preview($f); $first = $this->confirm($f, $p);
        $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['ESTAT'] = 'LEGACY_UNRECOGNIZED';
        $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
        Assert::same('COMPLETED', $status['state']); Assert::same($first['uuid_payment'], $status['uuid_payment']);
        Assert::same(true, $status['credit_review_required']);
        Assert::same('LEGACY_UNRECOGNIZED', $status['credit_states'][0]['state']);
        $f->evidence['external_refund_id'] = 'SECOND-RETURN'; $f->evidence['reference'] = 'SECOND-REFERENCE'; $f->evidence['evidence_id'] = str_repeat('b', 64);
        Assert::throws(SifException::class, fn () => $this->preview($f), 409); Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testHistoricalMixedPurchaseReceiptUsesFullCommittedNativeScope(): void
    {
        $f = $this->fixture(); $preview = $this->preview($f); $result = $this->confirm($f, $preview);
        $db=$f->db;$pay=$result['uuid_payment'];$before=$db->state;
        $exits=array_values(array_filter($before['funds'],static fn($r)=>$r['MOVEMENT_TYPE']==='REFUND_EXIT'));
        usort($exits,static fn($a,$b)=>strcmp($a['UUID_MOVEMENT'],$b['UUID_MOVEMENT']));
        $alloc=array_values(array_filter($before['allocations'],static fn($r)=>$r['UUID_PAYMENT']===$pay));
        usort($alloc,static fn($a,$b)=>strcmp($a['UUID_FACTURA'],$b['UUID_FACTURA']));
        $db->beginTransaction();
        try {
            foreach($exits as $m){
                $scope=RefundRegistrationMonetaryLineage::inspectCompletedHistoricalRefund($db,$m);
                Assert::same(2,count($scope['parts']));
                $entry=['movement'=>$m,'payment'=>$before['payments'][$pay],
                    'allocations'=>$alloc,'receipt_movements'=>$exits,'receipt_scope'=>$scope];
                $observed=\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::refundPayments(
                    ['refunds'=>[$m['UUID_MOVEMENT']=>$entry]],100+(int)$m['ID_INSC_ORIGEN'],
                    [(int)$m['ID_INSC_ORIGEN']],[$m['UUID_FACTURA']])[$pay];
                Assert::same('60.00',$observed['payment']['IMPORT']);
                Assert::same(1,count($observed['allocations']));
                Assert::same($m['UUID_FACTURA'],$observed['allocations'][0]['UUID_FACTURA']);
                Assert::same($m['IMPORT'],$observed['allocations'][0]['IMPORT_ASSIGNAT']);
                Assert::same($alloc,$observed['complete_allocations']);
            }
            Assert::same($before,$db->state);
            // The other purchase's effect also has to be present in the
            // native journal; a local-only proof is not sufficient.
            array_pop($db->state['provenance']);
            Assert::throws(SifException::class,fn()=>RefundRegistrationMonetaryLineage::inspectCompletedHistoricalRefund($db,$exits[0]),409);
        } finally { $db->rollBack(); }
        Assert::same($before,$db->state);
    }

    public function testSharedApprovalSeamRequiresCompletedCaseAndWholeImmutableEffect(): void
    {
        $f = $this->fixture(); $p = $this->preview($f); $this->confirm($f, $p);
        $exits = array_values(array_filter($f->db->state['funds'], static fn ($r) => $r['MOVEMENT_TYPE'] === 'REFUND_EXIT'));
        $f->db->beginTransaction();
        Assert::same(true, RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']));
        $this->mutateLatestCase($f->db, static function (&$case) { $case['state'] = 'PREVIEWED'; });
        Assert::same(false, RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']));
        $this->mutateLatestCase($f->db, static function (&$case) { $case['state'] = 'COMPLETED'; $case['evidence_hash'] = str_repeat('0', 64); });
        Assert::throws(SifException::class, fn () => RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']), 409);
        $f->db->rollBack(); $f->db->beginTransaction(); array_pop($f->db->state['provenance']);
        Assert::throws(SifException::class, fn () => RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']), 409);
        $f->db->rollBack();
    }

    public function testSharedApprovalRejectsMissingMalformedJournalPaymentPlanAndDuplicateExit(): void
    {
        foreach (['absent', 'malformed', 'payment', 'plan', 'duplicate-exit'] as $defect) {
            $f = $this->fixture(); $this->confirm($f, $this->preview($f));
            $exits = array_values(array_filter($f->db->state['funds'], static fn ($r) => $r['MOVEMENT_TYPE'] === 'REFUND_EXIT'));
            $f->db->beginTransaction();
            if ($defect === 'absent') {
                $f->db->state['sif_audit'] = [];
                Assert::same(false, RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']));
                $f->db->rollBack(); continue;
            }
            if ($defect === 'malformed') $f->db->state['sif_audit'][array_key_last($f->db->state['sif_audit'])]['CHANGESET_JSON'] = '{broken';
            if ($defect === 'payment') $this->mutateLatestCase($f->db, static function (&$case) { $case['result']['uuid_payment'] = RefundWorkflowPdo::CHARGE; });
            if ($defect === 'plan') $this->mutateLatestCase($f->db, static function (&$case) {
                $case['evidence']['allocations'][0]['source_enrollment_id'] = 99;
                $case['evidence_hash'] = (new RefundRegistrationJournal())->hash($case['evidence']);
            });
            if ($defect === 'duplicate-exit') {
                $uuid = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
                $f->db->state['funds'][$uuid] = array_replace($exits[0], ['ID' => 99, 'UUID_MOVEMENT' => $uuid, 'IDEMPOTENCY_KEY' => 'UNAPPROVED-DUPLICATE']);
            }
            Assert::throws(SifException::class, fn () => RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']), 409);
            $f->db->rollBack();
        }
    }

    public function testSharedApprovalRequiresCompleteReceiptClaimsWithoutWritingMoney(): void
    {
        foreach (['missing-provider', 'missing-bank', 'another-owner'] as $defect) {
            $f = $this->fixture(); $this->confirm($f, $this->preview($f));
            $exits = array_values(array_filter($f->db->state['funds'], static fn ($r) => $r['MOVEMENT_TYPE'] === 'REFUND_EXIT'));
            $f->db->beginTransaction();
            foreach ($f->db->state['claims'] as $key => &$claim) {
                if (($defect === 'missing-provider' && str_starts_with($key, 'PROVIDER_REF|'))
                    || ($defect === 'missing-bank' && (str_starts_with($key, 'BANK_REFERENCE|') || str_starts_with($key, 'BANK_REF|')))) {
                    unset($f->db->state['claims'][$key]);
                } elseif ($defect === 'another-owner') $claim['UUID_PAYMENT'] = RefundWorkflowPdo::CHARGE;
            }
            unset($claim);
            $before = $f->db->state;
            Assert::throws(SifException::class,
                fn () => RefundRegistrationMonetaryLineage::assertCompletedRefund($f->db, $exits[0]['UUID_MOVEMENT']),
                $defect === 'another-owner' ? 409 : 503);
            Assert::same($before, $f->db->state);
            Assert::same(1, $f->db->paymentInsertAttempts);
            $f->db->rollBack();
        }
    }

    public function testCanonicalCourseChangeCreditUsesSignedOwnerWithoutFiscalAliasOrSecondFundExit(): void
    {
        $f = $this->courseChangeFixture('CREDIT'); $credit = $f->courseCredit['uuid_credit'];
        Assert::same('BILLING_PARTY', $f->db->state['credits'][$credit]['HOLDER_TYPE']);
        Assert::notSame($f->evidence['beneficiary']['ref'], $f->db->state['credits'][$credit]['HOLDER_NIF_CIF']);
        $before = $this->money($f->db); $p = $this->preview($f); $result = $this->confirm($f, $p);
        Assert::same('COMPLETED', $result['state']); Assert::same('40.00', $f->db->state['credits'][$credit]['IMPORT_DISPONIBLE']);
        Assert::same($before[2], count($f->db->state['funds'])); Assert::same($before[3], count($f->db->state['provenance']));
        Assert::same([], array_values(array_filter($f->db->state['funds'], static fn ($r) => $r['MOVEMENT_TYPE'] === 'REFUND_EXIT')));
        Assert::same($result['uuid_payment'], $this->confirm($f, $p)['uuid_payment']);
        $f->db->state['credits'][$credit]['ESTAT'] = 'LEGACY_REVIEW';
        $status = $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']]);
        Assert::same('COMPLETED', $status['state']); Assert::same(true, $status['credit_review_required']);
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testCanonicalCourseChangeUnscopedTransferHasVirtualScopeAndCompatibleReplay(): void
    {
        foreach (['TRANSFER', 'NONE'] as $kind) {
            $f = $this->courseChangeFixture($kind); $uuid = $f->courseTransfer['uuid_movement'];
            $raw = $f->db->state['funds'][$uuid]; Assert::same(null, $raw['SOURCE_UUID_FACTURA']); Assert::same(null, $raw['DESTINATION_UUID_FACTURA']);
            $f->db->beginTransaction();
            $lineage = (new RefundRegistrationMonetaryLineage($f->db, $f->evidence['allocations'][0]))->availableSources();
            $binding = $lineage['lineage']['course_change_bindings']['transfer:' . $uuid];
            Assert::same(RefundWorkflowPdo::INVOICE, $binding['source_invoice']);
            Assert::same($f->evidence['allocations'][0]['uuid_factura'], $binding['destination_invoice']);
            Assert::same([['uuid_source_movement' => $uuid, 'amount' => '10.00']], $lineage['selection']);
            Assert::same($raw, $f->db->state['funds'][$uuid]); $f->db->rollBack();
            $p = $this->preview($f);
            $this->assertCompatibleIndirectExit($f, $p);
            Assert::same($raw, $f->db->state['funds'][$uuid]);
            Assert::same('COMPLETED', $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']])['state']);
        }
    }

    public function testCourseChangeImmutableProofDriftRejectsButAcademicProgressKeepsThePreview(): void
    {
        $f = $this->courseChangeFixture('CREDIT'); $p = $this->preview($f);
        $f->db->state['course_change']['event']['STATUS'] = 'COMPLETED';
        Assert::same('COMPLETED', $this->confirm($f, $p)['state']);
        $f = $this->courseChangeFixture('CREDIT'); $p = $this->preview($f);
        $f->db->state['course_change']['event']['REASON'] = 'Changed immutable producer reason';
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testCourseChangeAppliedCreditPreservesExplicitSignedBindingsAndStillRequiresSharedCompatibility(): void
    {
        $f = $this->courseChangeAppliedFixture();
        $bytes = 'Synthetic settled course-credit refund source'; $pair = sodium_crypto_sign_keypair();
        $document = $f->evidence; unset($document['evidence_id']);
        $document['source_evidence_sha256'] = hash('sha256', $bytes);
        $document['signature'] = base64_encode(sodium_crypto_sign_detached(RefundRegistrationEvidenceVerifier::signingMessage($document), sodium_crypto_sign_secretkey($pair)));
        $f->config['refund_registration']['evidence_keys'] = ['SYNTHETIC' => ['public_key_hex' => bin2hex(sodium_crypto_sign_publickey($pair)),
            'environment' => 'test', 'methods' => ['TRANSFERENCIA'], 'providers' => ['SYNTHETIC-BANK']]];
        $f->evidence = (new RefundRegistrationEvidenceVerifier($f->config))->verify($document, $bytes);
        $originalEvidence = $f->evidence;
        $sources = new RefundRegistrationSourceResolver(); $plan = $sources->plan($f->evidence);
        Assert::same($f->evidence['allocations'][0]['credit_ownership_bindings'], $plan['parts'][0]['credit_ownership_bindings']);
        $f->db->beginTransaction(); $snapshot = $sources->resolve($f->db, $f->evidence); $f->db->rollBack();
        Assert::same([$plan['parts'][0]['credit_ownership_bindings']], array_values($snapshot['credit_ownership_bindings']));
        Assert::same($originalEvidence, $f->evidence);
        $p = $this->preview($f);
        $this->assertCompatibleIndirectExit($f, $p);
        Assert::same('30.00', $f->db->state['credits'][$f->courseCredit['uuid_credit']]['IMPORT_DISPONIBLE']);
    }

    public function testCourseChangeAppliedCreditCannotUseMissingWrongOrAmbiguousOwnershipProof(): void
    {
        foreach (['missing', 'another-credit', 'another-owner', 'duplicate', 'missing-consent'] as $defect) {
            $f = $this->courseChangeAppliedFixture();
            $bindings = &$f->evidence['allocations'][0]['credit_ownership_bindings'];
            if ($defect === 'missing') unset($f->evidence['allocations'][0]['credit_ownership_bindings']);
            if ($defect === 'another-credit') $bindings[0]['uuid_credit'] = RefundWorkflowPdo::CREDIT;
            if ($defect === 'another-owner') $bindings[0]['owner_ref'] = 'ANOTHER-OWNER';
            if ($defect === 'duplicate') $bindings[] = $bindings[0];
            if ($defect === 'missing-consent') $bindings[0]['ownership_basis'] = 'ASSIGNMENT';
            unset($bindings);
            Assert::throws(SifException::class, fn () => $this->preview($f), 409);
            Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testForeignCourseChangeAppliedCreditIsIntactWithoutAClaimFromTheNewOwner(): void
    {
        $f = $this->courseChangeAppliedFixture(); $credit = $f->courseCredit['uuid_credit'];
        $this->addForeignPayerSource($f, $f->invoiceThree, 30);
        unset($f->evidence['allocations'][0]['credit_ownership_bindings']);
        $beforeCredit = $f->db->state['credits'][$credit]; $beforeLot = $f->db->state['funds'][$f->compensationLot];
        $result = $this->confirm($f, $this->preview($f)); Assert::same('COMPLETED', $result['state']);
        Assert::same($beforeCredit, $f->db->state['credits'][$credit]); Assert::same($beforeLot, $f->db->state['funds'][$f->compensationLot]);
        $exits = array_values(array_filter($f->db->state['funds'], static fn ($r) => $r['UUID_PAYMENT'] === $result['uuid_payment']));
        $edges = array_values(array_filter($f->db->state['provenance'], static fn ($r) => $r['UUID_MOVEMENT'] === $exits[0]['UUID_MOVEMENT']));
        Assert::same([RefundWorkflowPdo::SOURCE_THREE], array_column($edges, 'UUID_SOURCE_MOVEMENT'));
    }

    public function testCourseChangeTransferBoundToAnotherInvoiceIsPreservedWhole(): void
    {
        $f = $this->courseChangeFixture('TRANSFER'); $f->invoiceThree = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $f->db->state['invoices'][$f->invoiceThree] = array_replace($f->db->state['invoices'][RefundWorkflowPdo::INVOICE_TWO],
            ['UUID_FACTURA' => $f->invoiceThree, 'NUM_VISIBLE' => 'A2026/30', 'TOTAL' => '60.00']);
        $this->addForeignPayerSource($f, $f->invoiceThree, 29);
        $raw = $f->db->state['funds'][$f->courseTransfer['uuid_movement']];
        Assert::same('COMPLETED', $this->confirm($f, $this->preview($f))['state']);
        Assert::same($raw, $f->db->state['funds'][$f->courseTransfer['uuid_movement']]);
    }

    public function testCourseChangeAmbiguousOrCorruptedProducerEvidenceRejectsBeforeMoney(): void
    {
        foreach (['duplicate-phase', 'changed-execution', 'different-target'] as $defect) {
            $f = $this->courseChangeFixture('CREDIT');
            if ($defect === 'duplicate-phase') $f->db->state['course_change']['phases'][] = $f->db->state['course_change']['phases'][0];
            if ($defect === 'changed-execution') {
                $operation = &$f->db->state['course_change']['operational'][RefundCourseChangeFixture::OPERATIONAL];
                $after = json_decode($operation['AFTER_SNAPSHOT_JSON'], true, 64, JSON_THROW_ON_ERROR);
                $after['executions']['CREATE_CREDIT_EXCESS']['uuid_credit'] = RefundWorkflowPdo::CREDIT;
                $operation['AFTER_SNAPSHOT_JSON'] = RefundCourseChangeFixture::json($after);
                unset($operation);
            }
            if ($defect === 'different-target') $f->db->state['course_change']['event']['TARGET_ENROLLMENT_ID'] = 30;
            Assert::throws(SifException::class, fn () => $this->preview($f), 409);
            Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testCompletedCourseChangeBindingDriftBlocksReplayStatusAndNoticeUntilReconciled(): void
    {
        $f = $this->courseChangeFixture('CREDIT'); $p = $this->preview($f); $result = $this->confirm($f, $p);
        $case = (new RefundRegistrationJournal())->load($f->db, $p['case_id'], false);
        Assert::same(1, count($case['source_binding_hashes']));
        Assert::same(['UC071|credit:' . $f->courseCredit['uuid_credit']], array_keys(array_values($case['source_binding_hashes'])[0]));
        $money = $this->money($f->db); $notices = $f->db->state['notices'];
        $originalReason = $f->db->state['course_change']['event']['REASON'];
        // This still forms a self-consistent current producer tuple. Only the frozen approval detects its drift.
        $f->db->state['course_change']['event']['REASON'] = 'Coherent but rewritten immutable course-change reason';
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        foreach (['refund_status', 'queue_refund_notice'] as $action) {
            Assert::throws(SifException::class, fn () => $this->command($f, ['action' => $action, 'case_id' => $p['case_id']]), 409);
        }
        $f->db->beginTransaction();
        Assert::throws(SifException::class, fn () => (new RefundRegistrationSourceResolver())->verifyRecorded(
            $f->db, $f->evidence, $result['uuid_payment'], $p['case_id']), 409);
        $f->db->rollBack();
        Assert::same($money, $this->money($f->db)); Assert::same($notices, $f->db->state['notices']);
        $f->db->state['course_change']['event']['REASON'] = $originalReason;
        Assert::same($result['uuid_payment'], $this->confirm($f, $p)['uuid_payment']);
        Assert::same($result['uuid_payment'], $this->command($f, ['action' => 'refund_status', 'case_id' => $p['case_id']])['uuid_payment']);
        Assert::same(1, $f->db->paymentInsertAttempts); Assert::same($money, $this->money($f->db));
    }

    public function testMissingCommittedBindingHashFailsClosedWhileLegacyDirectCasesRemainReadable(): void
    {
        $f = $this->courseChangeFixture('CREDIT'); $p = $this->preview($f); $result = $this->confirm($f, $p);
        $this->mutateLatestCase($f->db, static function (&$case) { unset($case['source_binding_hashes']); });
        Assert::throws(SifException::class, fn () => $this->confirm($f, $p), 409);
        Assert::same(1, $f->db->paymentInsertAttempts);
        Assert::same('REFUND', $f->db->state['payments'][$result['uuid_payment']]['TIPUS_MOVIMENT']);
        $f = $this->fixture(); $p = $this->preview($f); $result = $this->confirm($f, $p);
        $this->mutateLatestCase($f->db, static function (&$case) { unset($case['source_binding_hashes']); });
        Assert::same($result['uuid_payment'], $this->confirm($f, $p)['uuid_payment']);
        Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testCanonicalCancellationCreditHasRealProducerHistoryAndNoSecondFundExit(): void
    {
        $f = $this->cancellationFixture('CREDIT'); $credit = $f->cancellationCredit['uuid_credit'];
        Assert::same('ECONOMIC_FISCAL_APPLIED', $f->cancellationExecution['state']);
        Assert::same('CANCELLATION', $f->db->state['credits'][$credit]['SOURCE_TYPE']);
        Assert::same('BILLING_PARTY', $f->db->state['credits'][$credit]['HOLDER_TYPE']);
        Assert::notSame($f->evidence['beneficiary']['ref'], $f->db->state['credits'][$credit]['HOLDER_NIF_CIF']);
        $before = $this->money($f->db); $p = $this->preview($f); $r = $this->confirm($f, $p);
        Assert::same('COMPLETED', $r['state']); Assert::same('90.00', $f->db->state['credits'][$credit]['IMPORT_DISPONIBLE']);
        Assert::same($before[2], count($f->db->state['funds'])); Assert::same($before[3], count($f->db->state['provenance']));
        $case = (new RefundRegistrationJournal())->load($f->db, $p['case_id'], false);
        Assert::same(['CANCELLATION|credit:' . $credit], array_keys(array_values($case['source_binding_hashes'])[0]));
        $f->db->state['cancellation']['case']['STATE'] = 'COMPLETED';
        Assert::same($r['uuid_payment'], $this->confirm($f, $p)['uuid_payment']); Assert::same(1, $f->db->paymentInsertAttempts);
    }

    public function testCanonicalCancellationTransferUsesUniqueTargetAndCompatibleReplay(): void
    {
        $f = $this->cancellationFixture('TRANSFER'); $uuid = $f->cancellationTransfer['uuid_movement'];
        $raw = $f->db->state['funds'][$uuid]; Assert::same(null, $raw['SOURCE_UUID_FACTURA']); Assert::same(null, $raw['DESTINATION_UUID_FACTURA']);
        $f->db->beginTransaction();
        $proof = (new RefundRegistrationMonetaryLineage($f->db, $f->evidence['allocations'][0]))->availableSources();
        Assert::same(RefundWorkflowPdo::INVOICE_TWO, $proof['lineage']['cancellation_bindings']['transfer:' . $uuid]['destination_invoice']);
        Assert::same([['uuid_source_movement' => $uuid, 'amount' => '10.00']], $proof['selection']); $f->db->rollBack();
        $p = $this->preview($f);
        $this->assertCompatibleIndirectExit($f, $p);
        Assert::same($raw, $f->db->state['funds'][$uuid]);
    }

    public function testCancellationMissingAmbiguousOrContradictoryProducerBindingCannotCreateMoney(): void
    {
        foreach (['missing-target', 'ambiguous-target', 'changed-execution', 'unknown-credit-source'] as $defect) {
            $f = $this->cancellationFixture($defect === 'unknown-credit-source' ? 'CREDIT' : 'TRANSFER');
            if ($defect === 'missing-target') {
                foreach (['relations', 'direct_lines'] as $key) $f->db->state['cancellation'][$key] = array_values(array_filter(
                    $f->db->state['cancellation'][$key], static fn ($r) => $r['SOURCE_ID'] !== 29));
            }
            if ($defect === 'ambiguous-target') {
                $f->db->state['cancellation']['direct_lines'][] = ['ID' => 20, 'UUID_FACTURA' => RefundWorkflowPdo::INVOICE,
                    'SOURCE_ID' => 29, 'ORDRE' => 2, 'TOTAL' => '100.00'];
            }
            if ($defect === 'changed-execution') {
                $case = &$f->db->state['cancellation']['case']; $result = json_decode($case['RESULT_JSON'], true, 64, JSON_THROW_ON_ERROR);
                $result['economic']['compensation']['uuid_movement'] = RefundCancellationFixture::TRANSFER;
                $case['RESULT_JSON'] = RefundCancellationFixture::json($result); unset($case);
            }
            if ($defect === 'unknown-credit-source') $f->db->state['credits'][$f->cancellationCredit['uuid_credit']]['SOURCE_TYPE'] = 'LEGACY_UNPROVEN';
            Assert::throws(SifException::class, fn () => $this->preview($f), 409); Assert::same(0, $f->db->paymentInsertAttempts);
        }
    }

    public function testCancellationAppliedCreditRequiresExplicitOwnershipAndRealSharedCompatibility(): void
    {
        $f = $this->cancellationAppliedFixture(); $p = $this->preview($f);
        $this->assertCompatibleIndirectExit($f, $p);
        Assert::same('80.00', $f->db->state['credits'][$f->cancellationCredit['uuid_credit']]['IMPORT_DISPONIBLE']);
        $f = $this->cancellationAppliedFixture(); unset($f->evidence['allocations'][0]['credit_ownership_bindings']);
        Assert::throws(SifException::class, fn () => $this->preview($f), 409); Assert::same(0, $f->db->paymentInsertAttempts);
    }

    public function testCancellationCreditAndDirectMoneyShareOneRefundAndRollbackTogether(): void
    {
        foreach ([false, true] as $failTerminal) {
            $f = $this->cancellationFixture('CREDIT'); $part = $this->fixture()->evidence['allocations'][1];
            $f->evidence['allocations'][] = $part; $f->evidence['amount'] = '30.00';
            $before = $this->money($f->db); $p = $this->preview($f);
            if ($failTerminal) {
                $f->db->failure = 'operational';
                Assert::throws(\RuntimeException::class, fn () => $this->confirm($f, $p));
                Assert::same($before, $this->money($f->db));
                Assert::same('100.00', $f->db->state['credits'][$f->cancellationCredit['uuid_credit']]['IMPORT_DISPONIBLE']);
            } else {
                $r = $this->confirm($f, $p); Assert::same('COMPLETED', $r['state']); Assert::same(2, $r['result']['allocation_count']);
                Assert::same(1, $f->db->paymentInsertAttempts); Assert::same($before[2] + 1, count($f->db->state['funds']));
                Assert::same('90.00', $f->db->state['credits'][$f->cancellationCredit['uuid_credit']]['IMPORT_DISPONIBLE']);
            }
        }
    }

    public function testForeignCancellationCreditLotNeedsNoNewOwnerClaimAndIsNeverSpent(): void
    {
        $f = $this->cancellationAppliedFixture(); $credit = $f->cancellationCredit['uuid_credit'];
        $this->addForeignPayerSource($f, $f->invoiceThree, 30); unset($f->evidence['allocations'][0]['credit_ownership_bindings']);
        $before = $f->db->state['credits'][$credit]; $lot = $f->db->state['funds'][$f->compensationLot];
        $p = $this->preview($f); $r = $this->confirm($f, $p); Assert::same('COMPLETED', $r['state']);
        Assert::same($before, $f->db->state['credits'][$credit]); Assert::same($lot, $f->db->state['funds'][$f->compensationLot]);
        $case = (new RefundRegistrationJournal())->load($f->db, $p['case_id'], false);
        Assert::same([], $case['source_binding_hashes']);
    }

    /** Full economic cancellation execution, snapshot, decision and repositories; fiscal issuance/academic work is simulated. */
    private function cancellationFixture(string $kind): \stdClass
    {
        $f = $this->fixture(); $f->cancellationRequest = 'synthetic-uc028-cancellation-producer';
        $dummy = $kind === 'CREDIT' ? ['credit' => ['uuid_credit' => RefundCancellationFixture::CREDIT, 'import_disponible' => '100.00']]
            : ['compensation' => ['uuid_movement' => RefundCancellationFixture::TRANSFER, 'amount' => '100.00']];
        $seed = RefundCancellationFixture::make($dummy, ['request_id' => $f->cancellationRequest,
            'fiscal_action' => 'RECTIFICATION_COMPLETED', 'rectification_mode' => 'SUBSTITUCIO', 'rectification_total' => '50.00']);
        $input = json_decode($seed['case']['DECISION_JSON'], true, 64, JSON_THROW_ON_ERROR);
        // Only fiscal and target context is seeded. The producer below creates the case, revision, event, operation and money.
        $seed['case'] = null; $seed['revisions'] = []; $seed['operational'] = []; $seed['cancellation_events'] = [];
        $seed['relations'] = [
            ['ID' => 1, 'UUID_FACTURA' => RefundWorkflowPdo::INVOICE, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 28,
                'ID_FACTURA_LINIA' => 10, 'RELATION_TYPE' => 'ORIGIN', 'LINE_UUID_FACTURA' => RefundWorkflowPdo::INVOICE, 'LINE_TOTAL' => '100.00'],
            ['ID' => 2, 'UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 29,
                'ID_FACTURA_LINIA' => 11, 'RELATION_TYPE' => 'ORIGIN', 'LINE_UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO, 'LINE_TOTAL' => '60.00'],
        ];
        $seed['direct_lines'] = [
            ['ID' => 10, 'UUID_FACTURA' => RefundWorkflowPdo::INVOICE, 'SOURCE_ID' => 28, 'ORDRE' => 1, 'TOTAL' => '100.00'],
            ['ID' => 11, 'UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO, 'SOURCE_ID' => 29, 'ORDRE' => 1, 'TOTAL' => '60.00'],
            ['ID' => 12, 'UUID_FACTURA' => RefundCancellationFixture::RECTIFICATION, 'SOURCE_ID' => 28, 'ORDRE' => 1, 'TOTAL' => '50.00'],
        ];
        $f->db->state['cancellation'] = $seed;
        $f->db->state['invoices'] = array_replace($f->db->state['invoices'], $seed['invoices']);
        $f->db->state['invoices'][RefundWorkflowPdo::INVOICE_TWO]['TIPUS_FACTURA'] = 'F1';
        $f->db->state['invoices'][RefundWorkflowPdo::INVOICE_TWO]['TIPUS_SERIE'] = 'F';
        $f->db->state['invoice'] = $f->db->state['invoices'][RefundWorkflowPdo::INVOICE];
        $uuid = new \Prisma\Sif\Domain\UuidGenerator();
        $funds = new \Prisma\Sif\Repository\EnrollmentFundMovementRepository($uuid);
        $invoices = new \Prisma\Sif\Repository\InvoiceReadRepository();
        $cases = new \Prisma\Sif\Repository\EnrollmentCancellationCaseRepository($uuid);
        $snapshots = new \Prisma\Sif\Service\EnrollmentCancellationSnapshotService($f->db, $invoices, $funds);
        $payments = new \Prisma\Sif\Repository\PaymentRepository($uuid, new \Prisma\Sif\Domain\PaymentStatusCalculator());
        $runner = new \Prisma\Sif\Database\TransactionRunner($f->db);
        $validator = new \Prisma\Sif\Service\PaymentPayloadValidator();
        $manualInvoices = new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository();
        $credits = new \Prisma\Sif\Service\CreditBalanceService($runner, new \Prisma\Sif\Repository\CreditBalanceRepository($uuid),
            $manualInvoices, new \Prisma\Sif\Service\CreditBalancePayloadBuilder(), $validator, $payments, null, $funds);
        $producer = new \Prisma\Sif\Service\EnrollmentCancellationExecutionService($f->db, $cases, $invoices, $funds,
            new \Prisma\Sif\Service\EnrollmentCancellationDecisionValidator(), $snapshots,
            new \Prisma\Sif\Service\EnrollmentCancellationFundReconciliationService($f->db, $invoices, $funds),
            new \Prisma\Sif\Service\ManualRefundService($manualInvoices, new \Prisma\Sif\Service\ManualRefundPayloadBuilder(),
                new \Prisma\Sif\Service\PaymentService($runner, $validator, $payments), $funds), $credits,
            new \Prisma\Sif\Repository\FiscalCorrectionDecisionRepository(), new \Prisma\Sif\Repository\OperationalEventRepository($uuid),
            new \Prisma\Sif\Repository\EnrollmentCancellationEventRepository($uuid));
        $f->db->beginTransaction();
        $cases->begin($f->db, $f->cancellationRequest, 28, 'UC027_CANCELLATION', 'synthetic-operator-027', ['ADMIN'],
            ['enrollment_id' => 28, 'reason_code' => 'UC027_CANCELLATION']);
        $cases->attachSnapshot($f->db, $f->cancellationRequest, $snapshots->resolve(28));
        $f->cancellationExecution = $producer->executeInTransaction($f->cancellationRequest, 'synthetic-operator-027', ['ADMIN'], $input);
        $f->db->commit();
        $part = $f->evidence['allocations'][0]; $part['amount'] = '10.00';
        if ($kind === 'CREDIT') {
            $f->cancellationCredit = $f->cancellationExecution['result']['economic']['credit'];
            $part['uuid_credit'] = $f->cancellationCredit['uuid_credit'];
        } else {
            $f->cancellationTransfer = $f->cancellationExecution['result']['economic']['compensation'];
            $part['uuid_factura'] = RefundWorkflowPdo::INVOICE_TWO; $part['source_enrollment_id'] = 29;
        }
        $f->evidence['amount'] = '10.00'; $f->evidence['allocations'] = [$part];
        $f->db->paymentInsertAttempts = 0; $f->db->fundInsertAttempts = 0; $f->db->provenanceInsertAttempts = 0;
        return $f;
    }

    /** Real economic producer methods and repositories; fiscal/academic persistence is explicitly simulated. */
    private function courseChangeFixture(string $kind): \stdClass
    {
        $f = $this->fixture();
        unset($f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE], $f->db->state['payments'][RefundWorkflowPdo::CHARGE_TWO]);
        $f->db->state['allocations'] = [$f->db->state['allocations'][0]];
        $f->courseEvent = 'a1000000-0000-4000-8000-000000000001'; $correlation = 'UC028-CC-SYNTHETIC';
        $invoice = ['uuid_factura' => RefundWorkflowPdo::INVOICE, 'billing_name' => 'Synthetic fiscal recipient', 'billing_nif' => 'SYNTHETIC-FISCAL-NIF'];
        $uuid = new \Prisma\Sif\Domain\UuidGenerator();
        $funds = new \Prisma\Sif\Repository\EnrollmentFundMovementRepository($uuid);
        $credits = new \Prisma\Sif\Service\CreditBalanceService(new \Prisma\Sif\Database\TransactionRunner($f->db),
            new \Prisma\Sif\Repository\CreditBalanceRepository($uuid), new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository(),
            new \Prisma\Sif\Service\CreditBalancePayloadBuilder(), new \Prisma\Sif\Service\PaymentPayloadValidator(),
            new \Prisma\Sif\Repository\PaymentRepository($uuid, new \Prisma\Sif\Domain\PaymentStatusCalculator()), null, $funds);
        $reflection = new \ReflectionClass(\Prisma\Sif\Service\CourseChangeEconomicExecutionService::class);
        $producer = $reflection->newInstanceWithoutConstructor();
        foreach (['db' => $f->db, 'funds' => $funds, 'credits' => $credits] as $name => $value) $reflection->getProperty($name)->setValue($producer, $value);
        $f->db->beginTransaction();
        $f->courseTransfer = $reflection->getMethod('executeTransfer')->invoke($producer, $f->courseEvent, 28, 29,
            $kind === 'NONE' ? '100.00' : '50.00', $correlation);
        $executions = ['REALLOCATE_COLLECTED_FUNDS' => $f->courseTransfer];
        if ($kind !== 'NONE') {
            $f->courseCredit = $reflection->getMethod('executeCredit')->invoke($producer, $f->courseEvent, 28, '50.00', $correlation, ['invoice' => $invoice]);
            $executions['CREATE_CREDIT_EXCESS'] = $f->courseCredit;
        }
        $f->db->commit();
        $f->db->state['course_change'] = RefundCourseChangeFixture::make($executions, ['event_id' => $f->courseEvent,
            'correlation_id' => $correlation, 'billing_name' => $invoice['billing_name'], 'billing_nif' => $invoice['billing_nif'],
            'fiscal_action' => $kind === 'NONE' ? 'NONE' : 'RECTIFY_AND_REISSUE']);
        $f->db->state['invoices'] = array_replace($f->db->state['invoices'], $f->db->state['course_change']['invoices']);
        $f->db->state['invoice'] = $f->db->state['invoices'][RefundWorkflowPdo::INVOICE];
        $part = $f->evidence['allocations'][0]; $part['amount'] = '10.00';
        if ($kind === 'CREDIT') $part['uuid_credit'] = $f->courseCredit['uuid_credit'];
        else { $part['uuid_factura'] = $kind === 'NONE' ? RefundWorkflowPdo::INVOICE : RefundWorkflowPdo::INVOICE_TWO; $part['source_enrollment_id'] = 29; }
        $f->evidence['amount'] = '10.00'; $f->evidence['allocations'] = [$part];
        $f->db->paymentInsertAttempts = 0; $f->db->fundInsertAttempts = 0; $f->db->provenanceInsertAttempts = 0;
        return $f;
    }

    private function courseChangeAppliedFixture(): \stdClass
    {
        $f = $this->courseChangeFixture('CREDIT');
        return $this->applyCreditToThirdInvoice($f, $f->courseCredit['uuid_credit']);
    }

    private function cancellationAppliedFixture(): \stdClass
    {
        $f = $this->cancellationFixture('CREDIT');
        return $this->applyCreditToThirdInvoice($f, $f->cancellationCredit['uuid_credit']);
    }

    private function applyCreditToThirdInvoice(\stdClass $f, string $credit): \stdClass
    {
        $f->invoiceThree = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'; $f->compensation = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        $f->compensationLot = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'; $key = 'COURSE-CREDIT-APPLICATION';
        $f->db->state['invoices'][$f->invoiceThree] = array_replace($f->db->state['invoices'][RefundWorkflowPdo::INVOICE_TWO],
            ['UUID_FACTURA' => $f->invoiceThree, 'NUM_VISIBLE' => 'A2026/30', 'TOTAL' => '20.00']);
        $f->db->state['payments'][$f->compensation] = ['UUID_PAYMENT' => $f->compensation, 'IDEMPOTENCY_KEY' => $key,
            'TIPUS_MOVIMENT' => 'COMPENSATION', 'METODE' => 'COMPENSACIO', 'IMPORT' => '20.00', 'ESTAT' => 'CONFIRMED',
            'PROVIDER_REF' => CreditCompensationReceiptIdentity::reference($credit, $key)];
        $f->db->state['allocations'][] = ['ID' => max(array_column($f->db->state['allocations'], 'ID')) + 1, 'UUID_PAYMENT' => $f->compensation, 'UUID_FACTURA' => $f->invoiceThree,
            'IMPORT_ASSIGNAT' => '20.00', 'TIPUS_ASSIGNACIO' => 'CREDIT_COMPENSATION'];
        $f->db->state['funds'][$f->compensationLot] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE],
            ['ID' => max(array_column($f->db->state['funds'], 'ID')) + 1, 'UUID_MOVEMENT' => $f->compensationLot,
                'IDEMPOTENCY_KEY' => 'COURSE-CREDIT-APPLICATION-LOT', 'MOVEMENT_TYPE' => 'COMPENSATION_ALLOCATION',
                'UUID_PAYMENT' => $f->compensation, 'UUID_CREDIT' => $credit, 'UUID_FACTURA' => $f->invoiceThree,
                'ID_INSC_DESTI' => 30, 'IMPORT' => '20.00']);
        $f->db->state['credits'][$credit]['IMPORT_DISPONIBLE'] = RefundRegistrationSourceResolver::amount(
            RefundRegistrationSourceResolver::cents($f->db->state['credits'][$credit]['IMPORT_DISPONIBLE']) - 2000);
        $part = &$f->evidence['allocations'][0]; $part['uuid_factura'] = $f->invoiceThree; $part['source_enrollment_id'] = 30; $part['uuid_credit'] = null;
        $part['credit_ownership_bindings'] = [['uuid_credit' => $credit] + array_intersect_key($part,
            array_flip(['owner_type', 'owner_ref', 'ownership_basis', 'ownership_evidence_ref', 'consent_evidence_ref']))];
        return $f;
    }

    private function addForeignPayerSource(\stdClass $f, string $invoice, int $enrollment): void
    {
        $base = $this->fixture();
        $f->db->state['payments'][RefundWorkflowPdo::CHARGE_TWO] = $base->db->state['payments'][RefundWorkflowPdo::CHARGE_TWO];
        $f->db->state['allocations'] = array_values(array_filter($f->db->state['allocations'], static fn ($r) => $r['UUID_PAYMENT'] !== RefundWorkflowPdo::CHARGE_TWO));
        $f->db->state['allocations'][] = array_replace($base->db->state['allocations'][1],
            ['ID' => count($f->db->state['allocations']) + 1, 'UUID_FACTURA' => $invoice]);
        $f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE] = array_replace($base->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE],
            ['ID' => max(array_column($f->db->state['funds'], 'ID')) + 1, 'UUID_FACTURA' => $invoice, 'ID_INSC_DESTI' => $enrollment]);
        $f->evidence['beneficiary']['ref'] = 'SECOND-ATTESTED-OWNER';
        $part = &$f->evidence['allocations'][0]; $part['uuid_factura'] = $invoice; $part['source_enrollment_id'] = $enrollment;
        $part['origin_payment_uuids'] = [RefundWorkflowPdo::CHARGE_TWO]; $part['owner_ref'] = 'SECOND-ATTESTED-OWNER'; $part['uuid_credit'] = null;
    }

    private function transferFixture(): \stdClass
    {
        $f = $this->fixture(); $f->invoiceThree = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $f->transferOne = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'; $f->transferTwo = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        $f->db->state['invoices'][$f->invoiceThree] = array_replace($f->db->state['invoices'][RefundWorkflowPdo::INVOICE_TWO], ['UUID_FACTURA' => $f->invoiceThree, 'NUM_VISIBLE' => 'A2026/30', 'TOTAL' => '30.00']);
        $base = $f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE];
        $f->db->state['funds'][$f->transferOne] = array_replace($base, ['ID' => 4, 'UUID_MOVEMENT' => $f->transferOne,
            'MOVEMENT_TYPE' => 'INTERNAL_TRANSFER', 'IDEMPOTENCY_KEY' => 'TRANSFER-1', 'UUID_PAYMENT' => null, 'UUID_FACTURA' => null,
            'ID_INSC_ORIGEN' => 28, 'ID_INSC_DESTI' => 29, 'IMPORT' => '80.00', 'SOURCE_UUID_FACTURA' => RefundWorkflowPdo::INVOICE, 'DESTINATION_UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO]);
        $f->db->state['funds'][$f->transferTwo] = array_replace($f->db->state['funds'][$f->transferOne], ['ID' => 5,
            'UUID_MOVEMENT' => $f->transferTwo, 'IDEMPOTENCY_KEY' => 'TRANSFER-2', 'ID_INSC_ORIGEN' => 29, 'ID_INSC_DESTI' => 30,
            'IMPORT' => '30.00', 'SOURCE_UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO, 'DESTINATION_UUID_FACTURA' => $f->invoiceThree]);
        $this->edge($f, $f->transferOne, RefundWorkflowPdo::SOURCE_ONE, '20.00');
        $this->edge($f, $f->transferOne, RefundWorkflowPdo::SOURCE_TWO, '60.00');
        $this->edge($f, $f->transferTwo, $f->transferOne, '30.00');
        $f->evidence['amount'] = '10.00'; $f->evidence['allocations'] = [array_replace($f->evidence['allocations'][0],
            ['uuid_factura' => $f->invoiceThree, 'source_enrollment_id' => 30, 'amount' => '10.00'])];
        return $f;
    }

    private function transferredCreditFixture(): \stdClass
    {
        $f = $this->transferFixture(); $uuid = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
        $f->db->state['funds'][$uuid] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE], ['ID' => 6,
            'UUID_MOVEMENT' => $uuid, 'IDEMPOTENCY_KEY' => 'TRANSFERRED-CREDIT', 'MOVEMENT_TYPE' => 'CREDIT_CREATE',
            'UUID_PAYMENT' => null, 'UUID_CREDIT' => RefundWorkflowPdo::CREDIT, 'UUID_FACTURA' => $f->invoiceThree,
            'ID_INSC_ORIGEN' => 30, 'ID_INSC_DESTI' => null, 'IMPORT' => '30.00']);
        $this->edge($f, $uuid, $f->transferTwo, '30.00');
        $f->db->state['credits'][RefundWorkflowPdo::CREDIT] = array_replace($this->creditFixture()->db->state['credits'][RefundWorkflowPdo::CREDIT],
            ['UUID_FACTURA_ORIGEN' => $f->invoiceThree, 'IMPORT_ORIGINAL' => '30.00', 'IMPORT_DISPONIBLE' => '30.00']);
        $f->evidence['allocations'][0]['uuid_credit'] = RefundWorkflowPdo::CREDIT;
        return $f;
    }

    private function appliedCreditFixture(): \stdClass
    {
        $f = $this->creditFixture(); $f->compensation = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        unset($f->db->state['funds'][RefundWorkflowPdo::SOURCE_THREE], $f->db->state['payments'][RefundWorkflowPdo::CHARGE_TWO]);
        $f->db->state['allocations'] = [$f->db->state['allocations'][0]];
        $key = 'COMPENSATION-APPLICATION';
        $f->db->state['payments'][$f->compensation] = ['UUID_PAYMENT' => $f->compensation, 'IDEMPOTENCY_KEY' => $key,
            'TIPUS_MOVIMENT' => 'COMPENSATION', 'METODE' => 'COMPENSACIO', 'IMPORT' => '20.00', 'ESTAT' => 'CONFIRMED',
            'PROVIDER_REF' => CreditCompensationReceiptIdentity::reference(RefundWorkflowPdo::CREDIT, $key)];
        $f->db->state['allocations'][] = ['ID' => 2, 'UUID_PAYMENT' => $f->compensation, 'UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO,
            'IMPORT_ASSIGNAT' => '20.00', 'TIPUS_ASSIGNACIO' => 'CREDIT_COMPENSATION'];
        $uuid = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        $f->db->state['funds'][$uuid] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE], ['ID' => 5,
            'UUID_MOVEMENT' => $uuid, 'IDEMPOTENCY_KEY' => 'CREDIT-APPLICATION-LOT', 'MOVEMENT_TYPE' => 'COMPENSATION_ALLOCATION',
            'UUID_PAYMENT' => $f->compensation, 'UUID_CREDIT' => RefundWorkflowPdo::CREDIT, 'UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO,
            'ID_INSC_DESTI' => 29, 'IMPORT' => '20.00']);
        $f->db->state['credits'][RefundWorkflowPdo::CREDIT]['IMPORT_DISPONIBLE'] = '30.00';
        $f->evidence['amount'] = '10.00'; $f->evidence['allocations'][0] = array_replace($f->evidence['allocations'][0],
            ['uuid_factura' => RefundWorkflowPdo::INVOICE_TWO, 'source_enrollment_id' => 29, 'amount' => '10.00', 'uuid_credit' => null]);
        return $f;
    }

    private function edge(\stdClass $f, string $consumer, string $source, string $amount): void
    {
        $order = count(array_filter($f->db->state['provenance'], static fn ($r) => $r['UUID_MOVEMENT'] === $consumer)) + 1;
        $f->db->state['provenance'][] = ['ID' => count($f->db->state['provenance']) + 1, 'UUID_MOVEMENT' => $consumer,
            'UUID_SOURCE_MOVEMENT' => $source, 'RELATION_TYPE' => 'CONSUMES', 'ORDRE' => $order, 'IMPORT' => $amount];
    }

    private function seedRefund(\stdClass $f, string $amount): string
    {
        $uuid = 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee';
        $f->db->state['payments'][$uuid] = ['UUID_PAYMENT' => $uuid, 'IDEMPOTENCY_KEY' => 'LEGACY-REFUND', 'TIPUS_MOVIMENT' => 'REFUND',
            'METODE' => $f->evidence['method'], 'SOURCE_CHANNEL' => 'INTRANET', 'IMPORT' => $amount, 'ESTAT' => 'CONFIRMED',
            'DATA_MOVIMENT' => $f->evidence['settled_at'], 'PROVIDER_REF' => $f->evidence['external_refund_id'],
            'REFERENCIA_BANCARIA' => $f->evidence['reference'], 'BANK_NAME' => $f->evidence['bank'], 'DS_ORDER' => null];
        $f->db->state['allocations'][] = ['ID' => count($f->db->state['allocations']) + 1, 'UUID_PAYMENT' => $uuid,
            'UUID_FACTURA' => $f->evidence['allocations'][0]['uuid_factura'], 'IMPORT_ASSIGNAT' => $amount, 'TIPUS_ASSIGNACIO' => 'INVOICE_REFUND'];
        return $uuid;
    }

    private function fixture(): \stdClass
    {
        $f = new \stdClass(); $f->db = new RefundWorkflowPdo(); $f->evidenceUnavailable = false; $f->failNotice = false; $f->evidenceReads = 0;
        $f->actor = ['actor_id' => 'accounting-test', 'roles' => ['ACCOUNTING']];
        $f->config = ['env' => 'test', 'refund_registration' => ['enabled' => true, 'write_roles' => ['ACCOUNTING'], 'read_roles' => ['AUDITOR'], 'preview_ttl_seconds' => 1800]];
        $part = ['uuid_factura' => RefundWorkflowPdo::INVOICE, 'source_enrollment_id' => 28, 'amount' => '40.00',
            'origin_payment_uuids' => [RefundWorkflowPdo::CHARGE], 'owner_type' => 'PERSON', 'owner_ref' => 'PERSON-PRIVATE-28',
            'ownership_basis' => 'DIRECT', 'ownership_evidence_ref' => 'OWNERSHIP-PRIVATE-28', 'consent_evidence_ref' => null, 'uuid_credit' => null];
        $f->evidence = ['version' => 'UC028-EXTERNAL-REFUND-v1', 'key_id' => 'SYNTHETIC', 'environment' => 'test',
            'external_refund_id' => 'OUTGOING-RETURN-28', 'provider' => 'SYNTHETIC-BANK', 'method' => 'TRANSFERENCIA',
            'reference' => 'PRIVATE-RETURN-REFERENCE-2026-28', 'bank' => 'SYNTHETIC-BANK', 'status' => 'SETTLED',
            'amount' => '60.00', 'currency' => 'EUR', 'settled_at' => '2026-10-01 12:00:00',
            'source_evidence_sha256' => str_repeat('c', 64), 'verified_by' => 'independent-test-attestor', 'verified_at' => '2026-10-02 12:00:00',
            'beneficiary' => ['type' => 'PERSON', 'ref' => 'PERSON-PRIVATE-28', 'name' => 'Synthetic Beneficiary', 'destination_sha256' => str_repeat('d', 64)],
            'allocations' => [$part, array_replace($part, ['uuid_factura' => RefundWorkflowPdo::INVOICE_TWO, 'source_enrollment_id' => 29,
                'amount' => '20.00', 'origin_payment_uuids' => [RefundWorkflowPdo::CHARGE_TWO]])],
            'notification' => null, 'evidence_id' => str_repeat('a', 64)];
        $f->db->state['imported_refund_evidence'][$f->evidence['source_evidence_sha256']] = [['RESOURCE_ID' => $f->evidence['evidence_id']]];
        $f->readEvidence = static function ($id) use ($f): array {
            ++$f->evidenceReads;
            if ($f->evidenceUnavailable) throw SifException::unavailable('synthetic evidence unavailable');
            return $f->evidence;
        };
        $f->queueNotice = static function ($db, $case, $context) use ($f): array {
            Assert::same(true, $db->inTransaction()); Assert::same('COMPLETED', $case['state']);
            $existing = isset($db->state['notices'][$case['case_id']]);
            $db->state['notices'][$case['case_id']] = $context['request_id'];
            if ($f->failNotice) throw SifException::unavailable('synthetic notification failure');
            return ['state' => 'QUEUED', 'uuid_notification' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee', 'outbox_status' => 'PENDING', 'idempotency_reused' => $existing];
        };
        return $f;
    }

    private function creditFixture(): \stdClass
    {
        $f = $this->fixture(); $f->evidence['amount'] = '20.00'; $f->evidence['allocations'] = [array_replace($f->evidence['allocations'][0], ['amount' => '20.00', 'uuid_credit' => RefundWorkflowPdo::CREDIT])];
        $f->db->state['credits'][RefundWorkflowPdo::CREDIT] = ['UUID_CREDIT' => RefundWorkflowPdo::CREDIT, 'HOLDER_TYPE' => 'PERSON',
            'HOLDER_ID' => 'PERSON-PRIVATE-28', 'HOLDER_NIF_CIF' => null, 'HOLDER_NOM_RAO' => 'Synthetic Beneficiary',
            'UUID_FACTURA_ORIGEN' => RefundWorkflowPdo::INVOICE, 'IMPORT_ORIGINAL' => '50.00', 'IMPORT_DISPONIBLE' => '50.00', 'ESTAT' => 'ACTIVE', 'SOURCE_TYPE' => 'RECTIFICATION'];
        $uuid = '99999999-9999-4999-8999-999999999999';
        $f->db->state['funds'][$uuid] = array_replace($f->db->state['funds'][RefundWorkflowPdo::SOURCE_ONE], ['ID' => 4,
            'UUID_MOVEMENT' => $uuid, 'MOVEMENT_TYPE' => 'CREDIT_CREATE', 'IDEMPOTENCY_KEY' => 'SYNTHETIC-CREDIT',
            'UUID_PAYMENT' => null, 'UUID_CREDIT' => RefundWorkflowPdo::CREDIT, 'ID_INSC_ORIGEN' => 28, 'ID_INSC_DESTI' => null, 'IMPORT' => '50.00']);
        foreach ([RefundWorkflowPdo::SOURCE_ONE => '20.00', RefundWorkflowPdo::SOURCE_TWO => '30.00'] as $source => $amount) {
            $f->db->state['provenance'][] = ['ID' => count($f->db->state['provenance']) + 1, 'UUID_MOVEMENT' => $uuid,
                'UUID_SOURCE_MOVEMENT' => $source, 'RELATION_TYPE' => 'CONSUMES', 'ORDRE' => count($f->db->state['provenance']) + 1, 'IMPORT' => $amount];
        }
        return $f;
    }

    private function command(\stdClass $f, array $input): array
    {
        $actor = $f->actor + ['request_id' => 'request-' . bin2hex(random_bytes(8))];
        // Synthetic provider only: no WEB database or all-channel fence is
        // exercised by this suite. Production uses the concrete shared reader.
        $provider = ($f->withoutProjectionBaseline ?? false) ? null :
            new class implements \Prisma\Sif\Service\RefundRegistrationBaselineProvider {
                public function capture(\PDO $sif, array $parts): array
                {
                    Assert::same(true, $sif->inTransaction());
                    $rows = [];
                    foreach ($parts as $part) {
                        $id = $part['source_enrollment_id'];
                        $rows[$id] = ['idpag' => 1000 + $id, 'before_cents' => 10000000];
                    }
                    return $rows;
                }
            };
        return (new RefundRegistrationWorkflow($f->db, $f->config, $f->readEvidence, $f->queueNotice, $provider))->run($actor, $input);
    }
    private function previewInput(\stdClass $f): array { return ['action' => 'preview_refund', 'evidence_id' => $f->evidence['evidence_id'], 'reason_code' => 'VERIFIED_RETURN', 'reason' => 'Independent settled refund verified', 'decision_ref' => ($f->config['refund_registration']['transitional_only'] ?? false) ? 'FAC044:' . RefundWorkflowPdo::PENDING_CASE : 'DEC-UC028/28']; }
    private function preview(\stdClass $f): array { return $this->command($f, $this->previewInput($f)); }
    private function confirm(\stdClass $f, array $p): array { return $this->command($f, ['action' => 'confirm_refund', 'case_id' => $p['case_id'], 'preview_hash' => $p['preview_hash']]); }
    private function money(RefundWorkflowPdo $db): array { return [count($db->state['payments']), count($db->state['allocations']), count($db->state['funds']), count($db->state['provenance'])]; }
    private function mutateLatestCase(RefundWorkflowPdo $db, callable $mutation): void
    {
        $i = array_key_last($db->state['sif_audit']); $stored = json_decode($db->state['sif_audit'][$i]['CHANGESET_JSON'], true);
        $mutation($stored['case']); $stored['case_sha256'] = (new RefundRegistrationJournal())->hash($stored['case']);
        $db->state['sif_audit'][$i]['CHANGESET_JSON'] = json_encode($stored, JSON_THROW_ON_ERROR);
    }
}
