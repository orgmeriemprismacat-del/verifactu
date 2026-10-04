<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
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

    public function finalize(
        string $requestId,
        string $actorId,
        array $academic,
        ?string $recipientHash,
        bool $suppressStudentNotification
    ): array {
        $case = $this->cases->findByRequestId($this->db, $requestId);
        if ($case === null) {
            throw SifException::conflict('Cancellation case not found');
        }
        if ((string) $case['ACTOR_ID'] !== $actorId) {
            throw SifException::forbidden(
                'Cancellation case belongs to another actor'
            );
        }
        if ((string) $case['STATE'] === 'COMPLETED') {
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
        if ((string) $case['STATE'] !== 'ECONOMIC_FISCAL_APPLIED'
            && (string) $case['STATE'] !== 'ACADEMIC_APPLIED'
            && (string) $case['STATE'] !== 'COMMUNICATION_QUEUED'
        ) {
            throw SifException::conflict(
                'Cancellation cannot finalize before economic/fiscal resolution'
            );
        }

        $enrollmentId = (int) $case['ENROLLMENT_ID'];
        $academicResult = $this->normalizeAcademic($academic);
        $economic = $this->decode(
            (string) ($case['RESULT_JSON'] ?? '{}')
        );

        $owns = !$this->db->inTransaction();
        if ($owns) {
            $this->db->beginTransaction();
        }

        try {
            if ((string) $case['STATE'] === 'ECONOMIC_FISCAL_APPLIED') {
                $uuidAcademicEvent = $this->academicEvents->append(
                    $this->db,
                    [
                        'enrollment_key' => (string) $enrollmentId,
                        'action' => 'CANCELLATION_APPLIED',
                        'result' => $academicResult['result'],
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
                        ],
                        'occurred_at' => $this->now(),
                    ]
                );
                $academicResult['uuid_academic_event'] = $uuidAcademicEvent;
                $case = $this->cases->markAcademicApplied(
                    $this->db,
                    $requestId,
                    $academicResult
                );
            }

            $notification = null;
            if ((string) $case['STATE'] === 'ACADEMIC_APPLIED') {
                if (!$suppressStudentNotification) {
                    $recipientHash = strtolower(trim((string) $recipientHash));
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
                            'template_code' => 'ENROLLMENT_CANCELLATION_RESULT',
                            'template_version' => 'v1',
                            'recipient_type' => 'ALUMNE',
                            'recipient_hash' => $recipientHash,
                            'correlation_id' => 'CANCELLATION|' . $requestId,
                            'payload' => [
                                'enrollment_id' => $enrollmentId,
                                'request_id' => $requestId,
                                'case_state' => 'ACADEMIC_APPLIED',
                                'economic_decision' => $this->decisionField(
                                    $case,
                                    'economic_action'
                                ),
                                'fiscal_decision' => $this->decisionField(
                                    $case,
                                    'fiscal_action'
                                ),
                                'legacy_status' => $academicResult[
                                    'legacy_status'
                                ],
                                'moodle_status' => $academicResult[
                                    'moodle_status'
                                ],
                                'recipient_resolution' =>
                                    'LEGACY_INSCRIPTION_EMAIL_HASH',
                            ],
                        ]
                    );
                } else {
                    $notification = [
                        'status' => 'SUPPRESSED',
                        'idempotency_reused' => false,
                    ];
                }

                $case = $this->cases->markCommunicationQueued(
                    $this->db,
                    $requestId,
                    $notification
                );
            }

            $case = $this->cases->complete($this->db, $requestId);

            if ($owns) {
                $this->db->commit();
            }

            return [
                'ok' => true,
                'request_id' => $requestId,
                'state' => (string) $case['STATE'],
                'academic' => $academicResult,
                'communication' => $notification,
                'idempotency_reused' => false,
            ];
        } catch (\Throwable $exception) {
            if ($owns && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    private function normalizeAcademic(array $input): array
    {
        $legacy = strtoupper(trim((string) (
            $input['legacy_status'] ?? ''
        )));
        $moodle = strtoupper(trim((string) (
            $input['moodle_status'] ?? ''
        )));
        if (!in_array($legacy, ['CANCELLED', 'ALREADY_CANCELLED'], true)) {
            throw SifException::validation(
                'Legacy enrollment cancellation was not confirmed'
            );
        }
        if (!in_array(
            $moodle,
            ['REVOKED', 'NOT_ENROLLED', 'NOT_APPLICABLE'],
            true
        )) {
            throw SifException::validation(
                'Moodle/access cancellation was not confirmed'
            );
        }

        return [
            'result' => 'SUCCEEDED',
            'academic_state_before' => $input[
                'academic_state_before'
            ] ?? null,
            'access_state_before' => $input[
                'access_state_before'
            ] ?? null,
            'access_state_after' => $moodle === 'NOT_APPLICABLE'
                ? 'NOT_APPLICABLE'
                : 'REVOKED',
            'legacy_status' => $legacy,
            'moodle_status' => $moodle,
        ];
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
