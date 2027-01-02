<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\AcademicEconomicStateEventRepository;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;

final class EnrollmentCancellationFinalizeService
{
    public function __construct(
        private \PDO $db,
        private EnrollmentCancellationCaseRepository $cases,
        private AcademicEconomicStateEventRepository $academicEvents,
        private NotificationOutboxRepository $outbox
    ) {
    }

    /**
     * Persist the outcome of the legacy/Moodle phase independently from
     * notification delivery. External academic side effects cannot participate
     * in the SIF transaction, so a technical Moodle failure is represented as
     * ACADEMIC_REVIEW_REQUIRED instead of rolling the case back to the
     * economic/fiscal phase.
     */
    public function recordAcademic(string $requestId, string $actorId, array $academic): array
    {
        if ($this->db->inTransaction()) { throw new \LogicException('Cancellation finalization owns its transaction'); }
        return (new TransactionRunner($this->db))->run(fn (): array => $this->recordAcademicLocked($requestId, $actorId, $academic));
    }

    private function recordAcademicLocked(
        string $requestId,
        string $actorId,
        array $academic
    ): array {
        $case = $this->caseForActor($requestId, $actorId);
        $state = (string) $case['STATE'];
        if (($case['REASON_CODE']??null)==='UC012_FINAL') {
            $finalEvent=FinalDebtClaimExecution::requireCancellationBinding($this->db,$case);
            // The economic executor already holds the canonical payment-flow
            // lock. Revalidate its durable audit before accepting a WEB ACK.
            FinalDebtClaimExecution::assertCancellationApplied($this->db,$case,$finalEvent,false);
        }

        if (in_array(
            $state,
            ['ACADEMIC_APPLIED', 'COMMUNICATION_QUEUED', 'COMPLETED'],
            true
        )) {
            $result = $this->decode(
                (string) ($case['RESULT_JSON'] ?? '{}')
            );

            return [
                'ok' => true,
                'request_id' => $requestId,
                'state' => $state,
                'academic' => $result['academic'] ?? null,
                'can_communicate' => $state !== 'ACADEMIC_REVIEW_REQUIRED',
                'idempotency_reused' => true,
            ];
        }

        if (!in_array(
            $state,
            ['ECONOMIC_FISCAL_APPLIED', 'ACADEMIC_REVIEW_REQUIRED'],
            true
        )) {
            throw SifException::conflict(
                'Cancellation academic phase cannot start from current state'
            );
        }

        $academicResult = $this->normalizeAcademic($academic);
        $economic = $this->decode(
            (string) ($case['RESULT_JSON'] ?? '{}')
        );
        $reviewRequired =
            $academicResult['moodle_status'] === 'REVIEW_REQUIRED';

        $uuidAcademicEvent = $this->academicEvents->append(
            $this->db,
            [
                'enrollment_key' => (string) $case['ENROLLMENT_ID'],
                'action' => $reviewRequired
                    ? 'CANCELLATION_ACCESS_REVIEW'
                    : 'CANCELLATION_APPLIED',
                'result' => $reviewRequired
                    ? 'REVIEW_REQUIRED'
                    : 'SUCCEEDED',
                'academic_state_before' => $academicResult[
                    'academic_state_before'
                ],
                'academic_state_after' => 'CANCELLED',
                'access_state_before' => $academicResult[
                    'access_state_before'
                ],
                'access_state_after' => $academicResult[
                    'access_state_after'
                ],
                'economic_state_snapshot' => 'CANCELLATION_RESOLVED',
                'economic_snapshot' => $economic,
                'rule_version' => 'UC095-CANCELLATION-V1',
                'actor_type' => 'INTERNAL_USER',
                'actor_id' => $actorId,
                'correlation_id' => 'CANCELLATION|' . $requestId,
                'reason_code' => (string) $case['REASON_CODE'],
                'metadata' => [
                    'moodle_status' => $academicResult['moodle_status'],
                    'legacy_status' => $academicResult['legacy_status'],
                    'academic_review_reason' => $academicResult[
                        'academic_review_reason'
                    ],
                ],
                'occurred_at' => $this->now(),
            ]
        );

        $academicResult['uuid_academic_event'] = $uuidAcademicEvent;

        if ($reviewRequired) {
            $case = $this->cases->markAcademicReviewRequired(
                $this->db,
                $requestId,
                $academicResult,
                (string) $academicResult['academic_review_reason']
            );
        } else {
            $case = $this->cases->markAcademicApplied(
                $this->db,
                $requestId,
                $academicResult
            );
        }

        return [
            'ok' => true,
            'request_id' => $requestId,
            'state' => (string) $case['STATE'],
            'academic' => $academicResult,
            'can_communicate' => !$reviewRequired,
            'idempotency_reused' => false,
        ];
    }

    /**
     * Queue the communication only after the academic/access outcome has been
     * persisted. If the outbox write fails, a retry starts from
     * ACADEMIC_APPLIED and never repeats Moodle or any economic/fiscal effect.
     */
    public function communicate(string $requestId, string $actorId, bool $suppressStudentNotification, ?array $notices = null): array
    {
        if ($this->db->inTransaction()) { throw new \LogicException('Cancellation finalization owns its transaction'); }
        return (new TransactionRunner($this->db))->run(fn (): array => $this->communicateLocked($requestId, $actorId, $suppressStudentNotification, $notices));
    }

    private function communicateLocked(
        string $requestId,
        string $actorId,
        bool $suppressStudentNotification,
        ?array $notices
    ): array {
        $case = $this->caseForActor($requestId, $actorId);
        if (($case['REASON_CODE']??null)==='UC012_FINAL')
            throw SifException::conflict('Use the bound UC012 FINAL communication command, never ordinary cancellation mail');
        $state = (string) $case['STATE'];

        // A transitional cancellation keeps the original student notification
        // preference on replay. A different checkbox value is not a new order.
        if (in_array($state, ['COMMUNICATION_QUEUED', 'COMPLETED'], true)) {
            $saved = $this->decode((string) ($case['RESULT_JSON'] ?? '{}'))['communication'] ?? null;
            if ($notices !== null || isset($saved['internal'])) {
                if (!is_array($saved) || !isset($saved['internal'])
                    || ($saved['status'] ?? null) === null
                    || (($saved['status'] === 'SUPPRESSED') !== $suppressStudentNotification)) {
                    throw SifException::conflict('Cancellation student notification preference cannot change after queuing');
                }
            }
        }

        if ($state === 'COMPLETED') {
            return [
                'ok' => true,
                'request_id' => $requestId,
                'state' => 'COMPLETED',
                'result' => $this->decode(
                    (string) ($case['RESULT_JSON'] ?? '{}')
                ),
                'idempotency_reused' => true,
            ];
        }

        if ($state === 'ACADEMIC_REVIEW_REQUIRED') {
            throw SifException::conflict(
                'Cancellation access/Moodle reconciliation is still pending'
            );
        }

        if (!in_array(
            $state,
            ['ACADEMIC_APPLIED', 'COMMUNICATION_QUEUED'],
            true
        )) {
            throw SifException::conflict(
                'Cancellation communication cannot start before academic state is applied'
            );
        }

        $result = $this->decode(
            (string) ($case['RESULT_JSON'] ?? '{}')
        );
        $academic = is_array($result['academic'] ?? null)
            ? $result['academic']
            : [];

        $notification = $result['communication'] ?? null;

        if ($state === 'ACADEMIC_APPLIED') {
            $decision = $this->decode((string)($case['DECISION_JSON'] ?? '{}'));
            $binding = [];
            if (($decision['mode'] ?? null) === 'INTRA_2008') {
                $choice = $decision['economic_action'] ?? '';
                if (!TransitionalBusinessRuntime::individualCancellation() || getenv('SIF_CANCELLATION_2008_PAID') !== '1'
                    || $notices === null || ($decision['skip'] ?? null) !== $suppressStudentNotification
                    || ($decision['tutor_hash'] ?? null) !== $notices['tutor_hash']
                    || ($choice==='NO_PAYMENT'
                        ? (($decision['obligation_disposition']??null)!=='UNCHANGED'
                            || ($decision['paid']??null)!==0 || ($decision['refund']??null)!==0
                            || ($decision['keep']??null)!==0 || ($decision['hold']??null)!==0
                            || !in_array($decision['fiscal_action']??null,['NO_FISCAL_EFFECT','RECTIFICATION_COMPLETED'],true))
                        : ((($decision['fiscal_action']??null)!=='RECTIFICATION_COMPLETED'
                            && !(($decision['fiscal_action']??null)==='NO_FISCAL_EFFECT' && $choice==='KEEP'
                                && ($decision['obligation_disposition']??null)==='RETAINED'
                                && is_int($decision['protected_cents']??null)
                                && $decision['protected_cents']>0
                                && $decision['protected_cents']===($decision['price_cents']??null)))
                            || !in_array($choice,['KEEP','REFUND_TOTAL','REFUND_PARTIAL','REVIEW'],true)))
                    || !array_key_exists('reservation_id',$result)
                    || $result['reservation_id'] !== (in_array($choice,['KEEP','NO_PAYMENT'],true) ? null : $case['UUID_CASE'])
                    || ($result['refund_confirmed'] ?? null) !== false) {
                    throw SifException::conflict('Invalid approved notification plan');
                }
                // Opaque binding only. No amounts, decision or WEB notes in tutor payloads.
                $binding=['plan_hash'=>hash('sha256',json_encode([$requestId,$decision['input_hash'],$choice,
                    $decision['paid'],$decision['refund'],$decision['keep'],$decision['hold'],
                    $suppressStudentNotification,$notices['tutor_hash']],JSON_THROW_ON_ERROR))];
            }
            if ($suppressStudentNotification) {
                // Do not report suppression if a student message already
                // exists. Leave it for reconciliation, never enqueue or delete it.
                if ($notices !== null && $this->outbox->findByIdempotencyKey(
                    $this->db, 'NOTIFY|ENROLLMENT_CANCELLATION|' . $requestId
                ) !== null) {
                    throw SifException::conflict('Existing cancellation student notification requires reconciliation');
                }
                $notification = [
                    'status' => 'SUPPRESSED',
                    'idempotency_reused' => false,
                ];
            } else {
                $recipientHash = strtolower(trim((string) (
                    $academic['recipient_hash'] ?? ''
                )));
                if (preg_match('/^[a-f0-9]{64}$/D', $recipientHash) !== 1) {
                    throw SifException::validation(
                        'Cancellation student recipient hash is required'
                    );
                }

                $notification = $this->outbox->enqueue(
                    $this->db,
                    [
                        'idempotency_key' =>
                            'NOTIFY|ENROLLMENT_CANCELLATION|' . $requestId,
                        'template_code' =>
                            'ENROLLMENT_CANCELLATION_RESULT',
                        'template_version' => 'v1',
                        'recipient_type' => 'ALUMNE',
                        'recipient_hash' => $recipientHash,
                        'correlation_id' =>
                            'CANCELLATION|' . $requestId,
                        'payload' => $binding + ($notices!==null && getenv('SIF_ENV')==='preproduction'
                            ? ['environment'=>'preproduction'] : []) + [
                            'enrollment_id' =>
                                (int) $case['ENROLLMENT_ID'],
                            'request_id' => $requestId,
                            'case_state' => 'ACADEMIC_APPLIED',
                            'economic_decision' =>
                                $this->decisionField(
                                    $case,
                                    'economic_action'
                                ),
                            'fiscal_decision' =>
                                $this->decisionField(
                                    $case,
                                    'fiscal_action'
                                ),
                            'legacy_status' =>
                                $academic['legacy_status'] ?? null,
                            'moodle_status' =>
                                $academic['moodle_status'] ?? null,
                            'recipient_resolution' =>
                                'LEGACY_INSCRIPTION_EMAIL_HASH',
                        ],
                    ]
                );
            }

            // Never route the student's financial text or operator notes to a tutor.
            if ($notices !== null) {
                $snapshot = $this->decode((string) $case['SNAPSHOT_JSON']);
                if (!TransitionalBusinessRuntime::individualCancellation() || (!$binding && (
                    ($snapshot['related_invoice_count'] ?? null) !== 0 || ($snapshot['available_funds'] ?? null) !== '0.00'))) {
                    throw SifException::conflict('Unexpected cancellation notification scope');
                }
                $archive = hash('sha256','resguard.secretaria@formacio.prisma.cat');
                $targets = [
                    'RESGUARD'=>['SECRETARIA',$archive,'ALUMNE'],
                    'INSCRIPCIONS'=>['SECRETARIA',hash('sha256','inscripcions@formacio.prisma.cat'),'ALUMNE'],
                ];
                if ($notices['tutor_hash'] !== null) {
                    $targets['TUTOR']=['TUTOR',$notices['tutor_hash'],'TUTOR'];
                    $targets['RESGUARD_TUTOR']=['SECRETARIA',$archive,'TUTOR'];
                }
                foreach ($targets as $key=>[$type,$hash,$template]) {
                    $notification['internal'][$key]=$this->outbox->enqueue($this->db,[
                        'idempotency_key'=>'NOTIFY|ENROLLMENT_CANCELLATION|'.$requestId.'|'.$key,
                        'template_code'=>'INTRA_BAIXA_'.$template,
                        'template_version'=>'v1',
                        'recipient_type'=>$type,
                        'recipient_hash'=>$hash,
                        'correlation_id'=>'CANCELLATION|'.$requestId,
                        'payload'=>$binding+['enrollment_id'=>(int)$case['ENROLLMENT_ID'],'request_id'=>$requestId,
                            'destination'=>$key,'environment'=>getenv('SIF_ENV')],
                    ]);
                }
            }

            $case = $this->cases->markCommunicationQueued(
                $this->db,
                $requestId,
                is_array($notification)
                    ? $notification
                    : ['status' => 'UNKNOWN']
            );
        }

        $case = $this->cases->complete(
            $this->db,
            $requestId
        );
        if ((string) $case['STATE'] !== 'COMPLETED') {
            throw SifException::conflict(
                'Cancellation communication was not durably completed'
            );
        }

        return [
            'ok' => true,
            'request_id' => $requestId,
            'state' => 'COMPLETED',
            'communication' => $notification,
            'idempotency_reused' => $state === 'COMMUNICATION_QUEUED',
        ];
    }

    /**
     * Compatibility wrapper for callers that still provide both phases in one
     * call. New code should call recordAcademic() and communicate() separately.
     */
    public function finalize(
        string $requestId,
        string $actorId,
        array $academic,
        ?string $recipientHash,
        bool $suppressStudentNotification
    ): array {
        if ($recipientHash !== null
            && !array_key_exists('recipient_hash', $academic)
        ) {
            $academic['recipient_hash'] = $recipientHash;
        }

        $recorded = $this->recordAcademic(
            $requestId,
            $actorId,
            $academic
        );
        if (($recorded['can_communicate'] ?? false) !== true) {
            return $recorded;
        }

        return $this->communicate(
            $requestId,
            $actorId,
            $suppressStudentNotification
        );
    }

    private function normalizeAcademic(array $input): array
    {
        $legacy = strtoupper(trim((string) (
            $input['legacy_status'] ?? ''
        )));
        $moodle = strtoupper(trim((string) (
            $input['moodle_status'] ?? ''
        )));

        if (!in_array(
            $legacy,
            ['CANCELLED', 'ALREADY_CANCELLED'],
            true
        )) {
            throw SifException::validation(
                'Legacy enrollment cancellation was not confirmed'
            );
        }
        if (!in_array(
            $moodle,
            [
                'REVOKED',
                'NOT_ENROLLED',
                'NOT_APPLICABLE',
                'REVIEW_REQUIRED',
            ],
            true
        )) {
            throw SifException::validation(
                'Invalid Moodle/access cancellation result'
            );
        }

        $reviewReason = trim((string) (
            $input['academic_review_reason'] ?? ''
        ));
        if ($moodle === 'REVIEW_REQUIRED' && $reviewReason === '') {
            throw SifException::validation(
                'Academic review requires a reconciliation reason'
            );
        }

        $recipientHash = strtolower(trim((string) (
            $input['recipient_hash'] ?? ''
        )));
        if ($recipientHash !== ''
            && preg_match('/^[a-f0-9]{64}$/D', $recipientHash) !== 1
        ) {
            throw SifException::validation(
                'Invalid cancellation recipient hash'
            );
        }

        return [
            'result' => $moodle === 'REVIEW_REQUIRED'
                ? 'REVIEW_REQUIRED'
                : 'SUCCEEDED',
            'academic_state_before' =>
                $input['academic_state_before'] ?? null,
            'access_state_before' =>
                $input['access_state_before'] ?? null,
            'access_state_after' => match ($moodle) {
                'NOT_APPLICABLE' => 'NOT_APPLICABLE',
                'REVIEW_REQUIRED' => 'UNKNOWN_REQUIRES_REVIEW',
                default => 'REVOKED',
            },
            'legacy_status' => $legacy,
            'moodle_status' => $moodle,
            'academic_review_reason' =>
                $reviewReason !== '' ? $reviewReason : null,
            'recipient_hash' =>
                $recipientHash !== '' ? $recipientHash : null,
        ];
    }

    private function caseForActor(
        string $requestId,
        string $actorId
    ): array {
        $case = $this->cases->findByRequestId(
            $this->db,
            $requestId,
            true
        );
        if ($case === null) {
            throw SifException::conflict(
                'Cancellation case not found'
            );
        }
        if ((string) $case['ACTOR_ID'] !== $actorId) {
            throw SifException::forbidden(
                'Cancellation case belongs to another actor'
            );
        }

        return $case;
    }

    private function decisionField(array $case, string $field): ?string
    {
        $decision = $this->decode(
            (string) ($case['DECISION_JSON'] ?? '{}')
        );
        $value = trim((string) ($decision[$field] ?? ''));

        return $value === '' ? null : $value;
    }

    private function decode(string $json): array
    {
        $value = json_decode($json, true);

        return is_array($value) ? $value : [];
    }

    private function now(): string
    {
        return (new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Europe/Madrid')
        ))->format('Y-m-d H:i:s');
    }
}
