<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DebtClaimPaymentReplayInvariant;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DebtClaimCaseRepository;

final class DebtClaimLifecycleService
{
    public function __construct(
        private \PDO $db,
        private DebtClaimCaseRepository $cases,
        private DebtClaimPolicy $policy,
        private array $manageRoles,
        private ?DebtClaimNotificationService $notifications = null,
        private ?NotificationOutboxDeliveryService $deliveries = null
    ) {
        $this->manageRoles = $this->roles($this->manageRoles);
    }

    public function prepareNotice(array $actor, array $input): array
    {
        $this->assertManageRole($actor);

        $sourceType = strtoupper(trim((string) ($input['source_type'] ?? '')));
        $sourceId = trim((string) ($input['source_id'] ?? ''));
        $stage = strtoupper(trim((string) ($input['stage'] ?? '')));
        if ($stage === 'FINAL') throw SifException::conflict('Use the FAC027 academic lifecycle');
        $idempotencyKey = trim((string) ($input['idempotency_key'] ?? ''));
        $reasonCode = strtoupper(trim((string) ($input['reason_code'] ?? 'LEGACY_CLAIM_NOTICE')));

        if ($sourceType !== 'LEGACY_INSCRIPTION') {
            throw SifException::validation(
                'Debt claim source type is not supported yet'
            );
        }
        if (filter_var(
            $sourceId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        ) === false) {
            throw SifException::validation('Invalid debt claim source id');
        }
        if ($idempotencyKey === ''
            || strlen($idempotencyKey) > 180
            || preg_match('/^[A-Za-z0-9._:@|\/-]+$/D', $idempotencyKey) !== 1
        ) {
            throw SifException::validation(
                'Invalid debt claim idempotency key'
            );
        }

        $extensionActive = $input['extension_active'] ?? false;
        if (!is_bool($extensionActive)) {
            throw SifException::validation(
                'Debt claim extension flag must be boolean'
            );
        }

        $legacyLastNoticeAt = $this->optionalDate(
            $input['last_notice_at'] ?? null
        );
        $uuidFactura = $this->optionalString(
            $input['uuid_factura'] ?? null
        );
        $payerType = $this->optionalString(
            $input['payer_type'] ?? null
        );
        $payerKeyHash = $this->optionalString(
            $input['payer_key_hash'] ?? null
        );
        $enrollmentAt = $this->optionalString(
            $input['enrollment_at'] ?? null
        );
        $courseStartAt = $this->optionalString(
            $input['course_start_at'] ?? null
        );
        $courseEndAt = $this->optionalString(
            $input['course_end_at'] ?? null
        );
        $enrollmentState = $this->optionalString(
            $input['enrollment_state'] ?? null
        );
        $totalDue = $this->optionalString(
            $input['total_due'] ?? null
        );
        $paidAmount = $this->optionalString(
            $input['paid_amount'] ?? null
        );
        $pendingAmount = $this->optionalString(
            $input['pending_amount'] ?? null
        );
        $hasPreviousClaim = $this->optionalBool(
            $input,
            'has_previous_claim'
        );
        $courseEndClaimed = $this->optionalBool(
            $input,
            'course_end_claimed'
        );
        $certificatePresent = $this->optionalBool(
            $input,
            'certificate_present'
        );

        $policyContext = [
            'enrollment_at' => $enrollmentAt,
            'course_start_at' => $courseStartAt,
            'course_end_at' => $courseEndAt,
            'enrollment_state' => $enrollmentState,
            'total_due' => $totalDue,
            'paid_amount' => $paidAmount,
            'pending_amount' => $pendingAmount,
            'has_previous_claim' => $hasPreviousClaim,
            'course_end_claimed' => $courseEndClaimed,
            'certificate_present' => $certificatePresent,
            'payer_type' => $payerType,
            'reason_code' => $reasonCode,
        ];

        $eventPayload = [
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'stage' => $stage,
            'reason_code' => $reasonCode,
            'legacy_last_notice_at' => $legacyLastNoticeAt?->format(
                'Y-m-d H:i:s.u'
            ),
            'extension_active' => $extensionActive,
            'uuid_factura' => $uuidFactura,
            'payer_type' => $payerType !== null
                ? strtoupper($payerType)
                : null,
            'payer_key_hash' => $payerKeyHash,
            'total_due' => $totalDue,
            'paid_amount' => $paidAmount,
            'pending_amount' => $pendingAmount,
            'has_previous_claim' => $hasPreviousClaim,
            'course_end_claimed' => $courseEndClaimed,
            'certificate_present' => $certificatePresent,
            'enrollment_at' => $enrollmentAt,
            'course_start_at' => $courseStartAt,
            'course_end_at' => $courseEndAt,
            'enrollment_state' => $enrollmentState,
            'policy_version' => $this->policy->version(),
        ];

        if (array_key_exists('source_evidence_sha256',$input)) {
            if ($stage!=='DEFAULTER' || !is_string($input['source_evidence_sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D',$input['source_evidence_sha256'])
                || !is_int($input['source_idpag']??null) || $input['source_idpag']<=0)
                throw SifException::validation('Invalid defaulter source evidence');
            $eventPayload['source_evidence_sha256']=$input['source_evidence_sha256'];
            $eventPayload['source_idpag']=$input['source_idpag'];
        }

        $now = new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Madrid')
        );

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $case = $this->cases->openOrReuse(
                $this->db,
                $sourceType,
                $sourceId,
                $stage,
                $this->policy->version(),
                $reasonCode,
                (string) $actor['actor_id'],
                (array) ($actor['roles'] ?? []),
                $uuidFactura,
                $payerType,
                $payerKeyHash
            );

            if ((string) $case['STATE'] !== 'OPEN') {
                if ($ownsTransaction) {
                    $this->db->commit();
                }

                return [
                    'ok' => true,
                    'allowed' => false,
                    'should_execute' => false,
                    'reason' => 'CASE_' . (string) $case['STATE'],
                    'case' => $this->caseResult($case),
                ];
            }

            $pending = $this->cases->findRequestedNoticeForCase(
                $this->db,
                (string) $case['UUID_CASE'],
                true
            );
            if ($pending !== null) {
                $pending['_reused'] = true;
                $notification = null;
                $canResume = false;

                $sameRequest = hash_equals(
                    (string) $pending['IDEMPOTENCY_KEY'],
                    $idempotencyKey
                );
                if ($sameRequest) {
                    // Re-enter the repository with the current canonical
                    // payload so the stored hash/stage is verified before a
                    // pending delivery can ever be resumed.
                    $pending = $this->cases->prepareNotice(
                        $this->db,
                        (string) $case['UUID_CASE'],
                        $idempotencyKey,
                        (string) ($actor['request_id'] ?? $idempotencyKey),
                        $stage,
                        $eventPayload,
                        (string) $actor['actor_id'],
                        $this->primaryRole($actor),
                        (string) (
                            $actor['source_channel'] ?? 'INTERNAL_API'
                        ),
                        $now->format('Y-m-d H:i:s.u')
                    );

                    $resumePolicy = $this->policy->evaluate(
                        $stage,
                        $this->latest(
                            $this->optionalDate(
                                $case['LAST_NOTICE_AT'] ?? null
                            ),
                            $legacyLastNoticeAt
                        ),
                        $extensionActive,
                        $now,
                        $policyContext
                    );

                    if (($resumePolicy['allowed'] ?? false) === true
                        && $this->notifications !== null
                    ) {
                        $notification = $this->notifications->enqueue(
                            $this->db,
                            $case,
                            $pending
                        );
                        $canResume = strtoupper((string) (
                            $notification['status'] ?? ''
                        )) === 'PENDING';
                    }
                }

                if ($ownsTransaction) {
                    $this->db->commit();
                }

                return [
                    'ok' => true,
                    'allowed' => true,
                    'should_execute' => $canResume,
                    'reason' => $canResume
                        ? 'RESUME_PENDING_DELIVERY'
                        : 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
                    'case' => $this->caseResult($case),
                    'event' => $this->eventResult($pending),
                    'notification' => $notification,
                ];
            }

            if ($stage !== 'DEFAULTER') {
                $applied = $this->cases->findAppliedNoticeForStage(
                    $this->db,
                    (string) $case['UUID_CASE'],
                    $stage,
                    true
                );
                if ($applied !== null) {
                    $applied['_reused'] = true;
                    if ($ownsTransaction) {
                        $this->db->commit();
                    }

                    return [
                        'ok' => true,
                        'allowed' => true,
                        'should_execute' => false,
                        'reason' => 'ALREADY_STAGE_APPLIED',
                        'case' => $this->caseResult($case),
                        'event' => $this->eventResult($applied),
                    ];
                }
            }

            $caseLastNoticeAt = $this->optionalDate(
                $case['LAST_NOTICE_AT'] ?? null
            );
            $effectiveLastNotice = $this->latest(
                $caseLastNoticeAt,
                $legacyLastNoticeAt
            );

            $policy = $this->policy->evaluate(
                $stage,
                $effectiveLastNotice,
                $extensionActive,
                $now,
                $policyContext
            );

            if (($policy['allowed'] ?? false) !== true) {
                if ($ownsTransaction) {
                    $this->db->commit();
                }

                return [
                    'ok' => true,
                    'allowed' => false,
                    'should_execute' => false,
                    'reason' => (string) $policy['reason'],
                    'policy' => $policy,
                    'case' => $this->caseResult($case),
                ];
            }

            $event = $this->cases->prepareNotice(
                $this->db,
                (string) $case['UUID_CASE'],
                $idempotencyKey,
                (string) ($actor['request_id'] ?? $idempotencyKey),
                $stage,
                $eventPayload,
                (string) $actor['actor_id'],
                $this->primaryRole($actor),
                (string) ($actor['source_channel'] ?? 'INTERNAL_API'),
                $now->format('Y-m-d H:i:s.u')
            );

            $case = $this->cases->findByUuid(
                $this->db,
                (string) $case['UUID_CASE'],
                true
            ) ?? throw SifException::conflict(
                'Debt claim case disappeared after notice preparation'
            );

            $notification = null;
            if ($this->notifications !== null) {
                $notification = $this->notifications->enqueue(
                    $this->db,
                    $case,
                    $event
                );
            }

            $reused = (bool) ($event['_reused'] ?? false);
            $eventResult = strtoupper((string) $event['RESULT']);
            $shouldExecute = !$reused;
            $reason = 'PREPARED';

            if ($reused) {
                $shouldExecute = false;
                $reason = match ($eventResult) {
                    'APPLIED' => 'ALREADY_APPLIED',
                    'FAILED' => 'FAILED_REQUIRES_NEW_REQUEST',
                    'REVIEW_REQUIRED' => 'REVIEW_REQUIRED',
                    default => 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
                };
            }

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return [
                'ok' => true,
                'allowed' => true,
                'should_execute' => $shouldExecute,
                'reason' => $reason,
                'policy' => $policy,
                'case' => $this->caseResult($case),
                'event' => $this->eventResult($event),
                'notification' => $notification,
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function completeNotice(array $actor, array $input): array
    {
        $this->assertManageRole($actor);

        $uuidEvent = trim((string) ($input['uuid_event'] ?? ''));
        if (!array_key_exists('accepted', $input)
            || !is_bool($input['accepted'])
        ) {
            throw SifException::validation(
                'Debt claim completion accepted flag is required'
            );
        }

        $result = $input['result'] ?? [];
        if (!is_array($result)) {
            throw SifException::validation(
                'Debt claim completion result must be an object'
            );
        }

        $completedAt = new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Madrid')
        );

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $before = $this->cases->findEventByUuid(
                $this->db,
                $uuidEvent,
                true
            );
            if ($before === null) {
                throw SifException::notFound(
                    'Debt claim event not found'
                );
            }

            if (strtoupper((string)$before['STAGE'])==='FINAL') {
                throw SifException::conflict('FINAL completion requires its dedicated communication adapter');
            }
            $nextActionAt = null;
            if ((bool) $input['accepted']
                && strtoupper((string) $before['STAGE']) === 'DEFAULTER'
            ) {
                $beforePayload = json_decode(
                    (string) $before['PAYLOAD_JSON'],
                    true
                );
                if (!is_array($beforePayload)) {
                    throw SifException::conflict(
                        'Debt claim event payload is invalid'
                    );
                }

                $nextPolicy = $this->policy->evaluate(
                    'DEFAULTER',
                    $completedAt,
                    false,
                    $completedAt,
                    $beforePayload
                );
                $nextActionAt = $nextPolicy['next_action_at'] ?? null;
            }

            $event = $this->cases->completeNotice(
                $this->db,
                $uuidEvent,
                (bool) $input['accepted'],
                $result,
                $completedAt->format('Y-m-d H:i:s.u'),
                is_string($nextActionAt) ? $nextActionAt : null
            );

            $case = $this->cases->findByUuid(
                $this->db,
                (string) $event['UUID_CASE'],
                true
            ) ?? throw SifException::conflict(
                'Debt claim case disappeared'
            );

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return [
                'ok' => true,
                'event' => $this->eventResult($event),
                'case' => $this->caseResult($case),
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function claimNotificationDelivery(
        array $actor,
        string $uuidNotification
    ): array {
        $this->assertManageRole($actor);
        if ($this->deliveries === null) {
            throw SifException::conflict(
                'Debt claim notification delivery is not configured'
            );
        }

        $notification = $this->notificationScope(
            $uuidNotification
        );

        if (strtoupper((string) $notification['STATUS']) === 'PENDING') {
            $payload = json_decode(
                (string) $notification['PAYLOAD_JSON'],
                true
            );
            if (!is_array($payload)) {
                throw SifException::conflict(
                    'Debt claim notification payload is invalid'
                );
            }

            $uuidCase = trim((string) (
                $payload['uuid_case'] ?? ''
            ));
            $uuidEvent = trim((string) (
                $payload['uuid_event'] ?? ''
            ));
            $case = $this->cases->findByUuid(
                $this->db,
                $uuidCase
            );
            $event = $this->cases->findEventByUuid(
                $this->db,
                $uuidEvent
            );

            if ($case === null || $event === null
                || (string) $event['UUID_CASE'] !== $uuidCase
            ) {
                throw SifException::conflict(
                    'Debt claim notification has invalid lifecycle links'
                );
            }

            if ((string) $case['STATE'] !== 'OPEN') {
                $cancelled = $this->deliveries->cancelPending(
                    $this->db,
                    $uuidNotification,
                    'CASE_' . strtoupper((string) $case['STATE'])
                );

                return [
                    'should_send' => false,
                    'status' => (string) $cancelled['status'],
                    'reason' => (string) $cancelled['reason'],
                    'uuid_notification' => $uuidNotification,
                ];
            }

            $eventPayload = json_decode(
                (string) $event['PAYLOAD_JSON'],
                true
            );
            if (!is_array($eventPayload)) {
                throw SifException::conflict(
                    'Debt claim event payload is invalid'
                );
            }

            $policy = $this->policy->evaluate(
                (string) $event['STAGE'],
                $this->latest(
                    $this->optionalDate(
                        $case['LAST_NOTICE_AT'] ?? null
                    ),
                    $this->optionalDate(
                        $eventPayload['legacy_last_notice_at'] ?? null
                    )
                ),
                (bool) ($eventPayload['extension_active'] ?? false),
                new \DateTimeImmutable(
                    'now',
                    new \DateTimeZone('Europe/Madrid')
                ),
                $eventPayload
            );

            if (($policy['allowed'] ?? false) !== true) {
                $cancelReason = 'POLICY_' . strtoupper((string) (
                    $policy['reason'] ?? 'OBSOLETE'
                ));
                $cancelReason = (string) preg_replace(
                    '/[^A-Z0-9._:-]+/',
                    '_',
                    $cancelReason
                );
                $cancelReason = substr($cancelReason, 0, 120);

                $cancelled = $this->deliveries->cancelPending(
                    $this->db,
                    $uuidNotification,
                    $cancelReason
                );

                return [
                    'should_send' => false,
                    'status' => (string) $cancelled['status'],
                    'reason' => (string) $cancelled['reason'],
                    'uuid_notification' => $uuidNotification,
                ];
            }
        }

        return $this->deliveries->claim(
            $this->db,
            $uuidNotification,
            'SMTP'
        );
    }

    public function completeNotificationDelivery(
        array $actor,
        array $input
    ): array {
        $this->assertManageRole($actor);
        if ($this->deliveries === null) {
            throw SifException::conflict(
                'Debt claim notification delivery is not configured'
            );
        }
        if (!array_key_exists('accepted', $input)
            || !is_bool($input['accepted'])
        ) {
            throw SifException::validation(
                'Debt claim delivery accepted flag is required'
            );
        }

        $uuidNotification = trim((string) (
            $input['uuid_notification'] ?? ''
        ));
        $this->notificationScope($uuidNotification);

        return $this->deliveries->complete(
            $this->db,
            $uuidNotification,
            trim((string) ($input['uuid_delivery_attempt'] ?? '')),
            (bool) $input['accepted'],
            $this->optionalMetadata(
                $input['provider_ref'] ?? null,
                120
            ),
            (bool) $input['accepted']
                ? null
                : $this->optionalMetadata(
                    $input['error_code'] ?? 'LEGACY_SMTP_FAILED',
                    80
                )
        );
    }

    public function resolveAfterPayment(
        array $actor,
        array $input,
        bool $verifiedExistingReceipt = false
    ): array
    {
        $this->assertManageRole($actor);

        $sourceId = trim((string) ($input['source_id'] ?? ''));
        if (filter_var(
            $sourceId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        ) === false) {
            throw SifException::validation(
                'Invalid debt claim payment source id'
            );
        }

        $uuidPayment = strtolower(trim((string) (
            $input['uuid_payment'] ?? ''
        )));
        $uuidFactura = strtolower(trim((string) (
            $input['uuid_factura'] ?? ''
        )));
        $outstandingAfter = trim((string) (
            $input['outstanding_after'] ?? ''
        ));
        $outstandingCents = $this->amountCents(
            $outstandingAfter,
            'outstanding balance'
        );

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $paymentKey = 'UC012|PAYMENT|' . $uuidPayment;
            $existing = $this->cases->findEventByIdempotencyKey(
                $this->db,
                $paymentKey,
                true
            );
            if ($existing !== null) {
                $case = $this->cases->findByUuid(
                    $this->db,
                    (string) $existing['UUID_CASE'],
                    true
                ) ?? throw SifException::conflict(
                    'Debt claim payment event has no case'
                );

                // A payment UUID is not permission to return a different
                // inscription's claim. Validate case identity before exposing
                // either the original case or its event to the caller.
                DebtClaimPaymentReplayInvariant::assertCaseSource(
                    $case,
                    $sourceId
                );

                // The repository's canonical hash also binds uuid_factura
                // and outstanding_after. The old fast path returned before
                // this check, silently accepting contradictory payment replays.
                // A separately verified historic receipt may reuse its
                // original snapshot; unverified replays remain strict.
                if ($verifiedExistingReceipt) {
                    // The signed UC-024 API supplies the trusted third
                    // argument only after resolving a confirmed receipt
                    // with the original invoice, IDPAG and amount checked.
                    // A flag embedded in $input is deliberately ignored.
                    // Its present-day outstanding snapshot may have changed
                    // because of subsequent genuine payments.
                    $verified = $this->cases->verifyHistoricalPaymentLink(
                        $this->db,
                        (string) $case['UUID_CASE'],
                        $uuidPayment,
                        $uuidFactura
                    );
                } else {
                    // Without an authoritative receipt revalidation, preserve
                    // strict equality of the whole economic payload.
                    $verified = $this->cases->recordPaymentLink(
                        $this->db,
                        (string) $case['UUID_CASE'],
                        $uuidPayment,
                        $uuidFactura,
                        (string) ($actor['request_id'] ?? $paymentKey),
                        (string) $actor['actor_id'],
                        $this->primaryRole($actor),
                        (string) ($actor['source_channel'] ?? 'INTERNAL_API'),
                        $outstandingAfter,
                        null,
                        (new \DateTimeImmutable(
                            'now',
                            new \DateTimeZone('Europe/Madrid')
                        ))->format('Y-m-d H:i:s.u')
                    );
                }
                if ((string) ($verified['UUID_CASE'] ?? '')
                    !== (string) $case['UUID_CASE']
                ) {
                    throw SifException::conflict(
                        'Debt claim payment replay changed claim case'
                    );
                }

                if ($ownsTransaction) {
                    $this->db->commit();
                }

                return [
                    'ok' => true,
                    'case_found' => true,
                    'case' => $this->caseResult($case),
                    'event' => $this->eventResult($verified),
                    'case_closed' => (string) $case['STATE'] === 'CLOSED',
                ];
            }

            $case = $this->cases->findOpenBySource(
                $this->db,
                'LEGACY_INSCRIPTION',
                $sourceId,
                true
            );
            if ($case === null) {
                if ($ownsTransaction) {
                    $this->db->commit();
                }

                return [
                    'ok' => true,
                    'case_found' => false,
                    'case_closed' => false,
                ];
            }

            $now = new \DateTimeImmutable(
                'now',
                new \DateTimeZone('Europe/Madrid')
            );

            $nextActionAt = null;
            if ($outstandingCents > 0
                && (string) $case['STATE'] === 'OPEN'
            ) {
                $storedNext = trim((string) (
                    $case['NEXT_ACTION_AT'] ?? ''
                ));
                $nextActionAt = $storedNext !== ''
                    ? $storedNext
                    : null;
            }

            $event = $this->cases->recordPaymentLink(
                $this->db,
                (string) $case['UUID_CASE'],
                $uuidPayment,
                $uuidFactura,
                (string) ($actor['request_id'] ?? $paymentKey),
                (string) $actor['actor_id'],
                $this->primaryRole($actor),
                (string) ($actor['source_channel'] ?? 'INTERNAL_API'),
                $outstandingAfter,
                $nextActionAt,
                $now->format('Y-m-d H:i:s.u')
            );

            $case = $this->cases->findByUuid(
                $this->db,
                (string) $case['UUID_CASE'],
                true
            ) ?? throw SifException::conflict(
                'Debt claim case disappeared after payment'
            );

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return [
                'ok' => true,
                'case_found' => true,
                'case' => $this->caseResult($case),
                'event' => $this->eventResult($event),
                'case_closed' => (string) $case['STATE'] === 'CLOSED',
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /** FINAL reconciliation is read-only and uses the same UC012 role policy. */
    public function viewFinalHistory(array $actor, array $input): array
    {
        $this->assertManageRole($actor);
        if (($input['source_type'] ?? null) !== 'LEGACY_INSCRIPTION'
            || !is_string($input['source_id'] ?? null)
            || preg_match('/^[1-9][0-9]*$/D', $input['source_id']) !== 1
            || ($id = filter_var($input['source_id'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) === false) {
            throw SifException::validation('Invalid final claim source');
        }
        return FinalDebtClaimHistory::read($this->db, $id);
    }

    /** Internal-only projection of an existing owner-verified shared receipt.
     * Caller has already matched receipt/operation/member and the complete
     * SIF ledger with WEB under the shared FLOW locks. No HTTP caller can
     * supply a shared flag to resolveAfterPayment. */
    public function resolveVerifiedSharedPayment(array $actor,int $sourceId,string $uuidPayment,
        string $uuidFactura,string $pending): array
    {
        $this->assertManageRole($actor);
        if (!$this->db->inTransaction() || $sourceId<=0 || $this->amountCents($pending,'shared pending')<0)
            throw SifException::conflict('Shared payment proof requires locked scope');
        $key=DebtClaimCaseRepository::paymentLinkKey($uuidPayment,$sourceId);
        $existing=$this->cases->findEventByIdempotencyKey($this->db,$key,true);
        if ($existing!==null) {
            $case=$this->cases->findByUuid($this->db,(string)$existing['UUID_CASE'],true)
                ?? throw SifException::conflict('Shared claim case disappeared');
            $event=$this->cases->verifyHistoricalPaymentLink($this->db,(string)$case['UUID_CASE'],$uuidPayment,$uuidFactura,$sourceId);
        } else {
            $case=$this->cases->findOpenBySource($this->db,'LEGACY_INSCRIPTION',(string)$sourceId,true);
            if (!$case) return ['ok'=>true,'case_found'=>false,'case_closed'=>false];
            if (!in_array($case['PAYER_TYPE'],['GROUP','PACK','ENTITY'],true))
                throw SifException::conflict('Shared payer case requires review');
            $event=$this->cases->recordPaymentLink($this->db,(string)$case['UUID_CASE'],$uuidPayment,$uuidFactura,
                (string)($actor['request_id']??$key),(string)$actor['actor_id'],$this->primaryRole($actor),
                (string)($actor['source_channel']??'INTERNAL_API'),$pending,
                $case['NEXT_ACTION_AT']??null,(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u'),$sourceId);
            $case=$this->cases->findByUuid($this->db,(string)$case['UUID_CASE'],true)
                ?? throw SifException::conflict('Shared claim case disappeared');
        }
        return ['ok'=>true,'case_found'=>true,'case_closed'=>$case['STATE']==='CLOSED','event'=>$this->eventResult($event)];
    }

    public function viewOpen(array $actor, array $input): array
    {
        $this->assertManageRole($actor);

        $sourceType = strtoupper(trim((string) ($input['source_type'] ?? '')));
        $sourceId = trim((string) ($input['source_id'] ?? ''));
        if ($sourceType === '' || $sourceId === '') {
            throw SifException::validation(
                'Debt claim source is required'
            );
        }

        $case = $this->cases->findOpenBySource(
            $this->db,
            $sourceType,
            $sourceId
        );

        return [
            'ok' => true,
            'case' => $case === null ? null : $this->caseResult($case),
        ];
    }

    private function notificationScope(
        string $uuidNotification
    ): array {
        $uuidNotification = trim($uuidNotification);
        if ($uuidNotification === '') {
            throw SifException::validation(
                'Debt claim notification UUID is required'
            );
        }

        $stmt = $this->db->prepare(
            'SELECT TEMPLATE_CODE, STATUS, PAYLOAD_JSON
             FROM notification_outbox
             WHERE UUID_NOTIFICATION = ?'
        );
        $stmt->execute([$uuidNotification]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            throw SifException::notFound(
                'Debt claim notification not found'
            );
        }
        if (!str_starts_with(
            strtoupper(trim((string) $row['TEMPLATE_CODE'])),
            'UC012_DEBT_CLAIM_'
        )) {
            throw SifException::forbidden(
                'Notification is outside UC-012 scope'
            );
        }

        if (str_starts_with(strtoupper((string)$row['TEMPLATE_CODE']),'UC012_DEBT_CLAIM_FINAL')) {
            throw SifException::conflict('FINAL delivery requires the post-academic adapter of UC012');
        }
        return $row;
    }

    private function optionalMetadata(
        mixed $value,
        int $maxLength
    ): ?string {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (strlen($value) > $maxLength) {
            throw SifException::validation(
                'Debt claim delivery metadata is too long'
            );
        }
        return $value;
    }

    /** Same management ACL for the private reminder delivery composition. */
    public function assertReminderDeliveryAccess(array $actor): void
    {
        $this->assertManageRole($actor);
    }

    private function assertManageRole(array $actor): void
    {
        $actorRoles = $this->roles((array) ($actor['roles'] ?? []));
        if ($this->manageRoles === []
            || array_intersect($actorRoles, $this->manageRoles) === []
        ) {
            throw SifException::forbidden(
                'Debt claim management role is not authorized'
            );
        }

        if (trim((string) ($actor['actor_id'] ?? '')) === '') {
            throw SifException::unauthorized(
                'Debt claim actor is required'
            );
        }
    }

    private function primaryRole(array $actor): ?string
    {
        $roles = $this->roles((array) ($actor['roles'] ?? []));
        $matches = array_values(
            array_intersect($roles, $this->manageRoles)
        );
        return $matches[0] ?? ($roles[0] ?? null);
    }

    private function roles(array $roles): array
    {
        $result = [];
        foreach ($roles as $role) {
            $value = strtoupper(trim((string) $role));
            if ($value !== '') {
                $result[$value] = $value;
            }
        }
        // Numeric legacy role keys become integers in PHP arrays; preserve
        // the string value for the strict primaryRole() audit contract.
        $result = array_values($result);
        sort($result, SORT_STRING);
        return $result;
    }

    private function amountCents(string $value, string $label): int
    {
        $value = str_replace(',', '.', trim($value));
        if (preg_match('/^-?\d+(?:\.\d{1,2})?$/D', $value) !== 1) {
            throw SifException::validation(
                'Invalid debt claim ' . $label
            );
        }

        $negative = str_starts_with($value, '-');
        if ($negative) {
            $value = substr($value, 1);
        }

        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '0');
        $cents = ((int) $whole * 100)
            + (int) substr(str_pad($decimal, 2, '0'), 0, 2);

        return $negative ? -$cents : $cents;
    }

    private function optionalDate(mixed $value): ?\DateTimeImmutable
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable(
                trim((string) $value),
                new \DateTimeZone('Europe/Madrid')
            );
        } catch (\Throwable) {
            throw SifException::validation(
                'Invalid debt claim last notice date'
            );
        }
    }

    private function latest(
        ?\DateTimeImmutable $a,
        ?\DateTimeImmutable $b
    ): ?\DateTimeImmutable {
        if ($a === null) {
            return $b;
        }
        if ($b === null) {
            return $a;
        }
        return $a >= $b ? $a : $b;
    }

    private function optionalBool(
        array $input,
        string $field
    ): ?bool {
        if (!array_key_exists($field, $input)) {
            return null;
        }
        if (!is_bool($input[$field])) {
            throw SifException::validation(
                'Debt claim ' . $field . ' flag must be boolean'
            );
        }

        return $input[$field];
    }

    private function optionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    private function caseResult(array $case): array
    {
        return [
            'uuid_case' => (string) $case['UUID_CASE'],
            'source_type' => (string) $case['SOURCE_TYPE'],
            'source_id' => (string) $case['SOURCE_ID'],
            'uuid_factura' => $case['UUID_FACTURA'] !== null
                ? (string) $case['UUID_FACTURA']
                : null,
            'state' => (string) $case['STATE'],
            'current_stage' => (string) $case['CURRENT_STAGE'],
            'policy_version' => (string) $case['POLICY_VERSION'],
            'last_notice_at' => $case['LAST_NOTICE_AT'] !== null
                ? (string) $case['LAST_NOTICE_AT']
                : null,
            'next_action_at' => $case['NEXT_ACTION_AT'] !== null
                ? (string) $case['NEXT_ACTION_AT']
                : null,
            'correlation_id' => (string) $case['CORRELATION_ID'],
            'lock_version' => (int) $case['LOCK_VERSION'],
        ];
    }

    private function eventResult(array $event): array
    {
        return [
            'uuid_event' => (string) $event['UUID_EVENT'],
            'uuid_case' => (string) $event['UUID_CASE'],
            'idempotency_key' => (string) $event['IDEMPOTENCY_KEY'],
            'stage' => (string) $event['STAGE'],
            'result' => (string) $event['RESULT'],
            'correlation_id' => (string) $event['CORRELATION_ID'],
            'idempotency_reused' => (bool) ($event['_reused'] ?? false),
        ];
    }
}
