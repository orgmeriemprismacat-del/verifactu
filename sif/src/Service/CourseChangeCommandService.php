<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;

final class CourseChangeCommandService
{
    public function __construct(
        private \PDO $db,
        private CourseChangePreviewService $preview,
        private CourseChangeEconomicPlanner $economics,
        private CourseChangeRepository $events,
        private NotificationOutboxRepository $notifications,
        private array $writeRoles,
        private ?CourseChangeEconomicExecutionService $economicExecutor = null
    ) {
        $this->writeRoles = $this->normalizeRoles($this->writeRoles);
    }

    public function preview(array $actor, array $input): array
    {
        $this->assertActor($actor, false);
        $result = $this->preview->preview($input);
        $result['economic_plan'] = $this->economics->plan($result, $input, false);
        $result['preview_fingerprint'] = $this->fingerprint($result, $input);
        $result['orchestration'] = [
            'phase_order' => [
                'PREVIEW', 'CONFIRMATION', 'EVENT',
                'FISCAL_IF_REQUIRED', 'ECONOMIC_EXECUTION',
                'ACADEMIC', 'COMMUNICATIONS',
            ],
            'legacy_executor_is_authority' => false,
        ];
        return $result;
    }

    public function confirm(array $actor, array $input): array
    {
        $resolvedActor = $this->assertActor($actor, true);
        $key = $this->required($input, 'idempotency_key', 160);
        $reason = $this->required($input, 'reason', 500);
        $expected = strtolower($this->required($input, 'expected_preview_fingerprint', 64));
        if (preg_match('/^[a-f0-9]{64}$/D', $expected) !== 1) {
            throw SifException::validation('Invalid course-change preview fingerprint');
        }

        // Existing immutable commands must be replayable after their ledger
        // balances have moved. Never recalculate the preview for an identical
        // request once its event has been safely persisted.
        $requestSignature = $this->confirmedRequestSignature($input);
        $existing = $this->events->findByIdempotencyKey($this->db, $key);
        if (is_array($existing)) {
            $decision = json_decode(
                (string) ($existing['DECISION_JSON'] ?? ''),
                true
            );
            $storedSignature = is_array($decision)
                ? (string) ($decision['request_signature'] ?? '')
                : '';
            if ($storedSignature !== '') {
                if (!hash_equals(
                    (string) $existing['PREVIEW_FINGERPRINT'],
                    $expected
                ) || !hash_equals($storedSignature, $requestSignature)) {
                    throw SifException::conflict(
                        'Course change idempotency key already exists with another payload'
                    );
                }
                return $this->statusResult(
                    (string) $existing['UUID_EVENT'],
                    true
                );
            }
            // Backward compatibility: events persisted before introducing
            // the request signature retain the previous preview validation.
        }

        $preview = $this->preview->preview($input);
        $actual = $this->fingerprint($preview, $input);
        if (!hash_equals($expected, $actual)) {
            throw SifException::conflict(
                'Course-change preview changed before confirmation'
            );
        }

        if (($preview['can_confirm'] ?? false) !== true) {
            $provenance = strtoupper((string) (
                $preview['source_funds']['provenance'] ?? ''
            ));
            if ($provenance === 'REVIEW_REQUIRED') {
                throw SifException::conflict(
                    'Course change paid funds have no confirmed SIF or ledger provenance'
                );
            }
            if ($provenance === 'SIF_INVOICE_ATTRIBUTION_REVIEW') {
                throw SifException::conflict(
                    'Course change invoice payments cannot be attributed unambiguously to the source enrollment'
                );
            }
            if ($provenance === 'LEDGER_PAYMENT_MISMATCH') {
                throw SifException::conflict(
                    'Course change source ledger differs from the confirmed paid amount'
                );
            }
            if (($preview['invoice_resolution'] ?? '') !== 'MULTIPLE'
                && (($preview['impact']['fiscal_decision'] ?? '')
                    !== 'REVIEW_REQUIRED')
            ) {
                throw SifException::conflict(
                    'Course change preview requires review before confirmation'
                );
            }
        }

        if (($preview['invoice_resolution'] ?? '') === 'MULTIPLE'
            || (($preview['impact']['fiscal_decision'] ?? '') === 'REVIEW_REQUIRED')
        ) {
            throw SifException::conflict(
                'Course change has ambiguous invoice context and requires review'
            );
        }

        $plan = $this->economics->plan($preview, $input, true);
        $fiscalAction = (string) ($preview['impact']['fiscal_decision'] ?? 'NONE');
        $requiresFiscal = in_array(
            $fiscalAction,
            ['RECTIFY_DIFFERENCE', 'RECTIFY_AND_REISSUE'],
            true
        );
        $pendingEconomicTypes = $this->pendingEconomicExecutionTypes($plan);
        $status = $requiresFiscal
            ? 'FISCAL_PENDING'
            : ($pendingEconomicTypes !== []
                ? 'ECONOMIC_PENDING'
                : 'ACADEMIC_PENDING');
        $correlation = trim((string) ($input['correlation_id'] ?? ''));
        if ($correlation === '') {
            $correlation = 'UC071|' . substr(hash('sha256', $key), 0, 40);
        }
        if (mb_strlen($correlation, 'UTF-8') > 120) {
            throw SifException::validation('Course-change correlation ID is too long');
        }

        $sourceEnrollmentId = (int) $preview['source_enrollment_id'];

        $this->db->beginTransaction();
        try {
            $this->events->lockEnrollment($this->db, $sourceEnrollmentId);

            $active = $this->events->activeForEnrollment(
                $this->db,
                $sourceEnrollmentId
            );
            if ($active !== null
                && (string) $active['IDEMPOTENCY_KEY'] !== $key
            ) {
                throw SifException::conflict(
                    'Another course change for this enrollment is still pending or requires review'
                );
            }

            $parent = $this->events->latestForEnrollment(
                $this->db,
                $sourceEnrollmentId
            );
            $parentUuid = is_array($parent) ? (string) $parent['UUID_EVENT'] : null;

            $created = $this->events->createOrReuse($this->db, [
                'idempotency_key' => $key,
                'source_enrollment_id' => (int) $preview['source_enrollment_id'],
                'parent_uuid_event' => $parentUuid,
                'source_course' => (string) $preview['source_course'],
                'target_course' => (string) $preview['target_course'],
                'preview_fingerprint' => $actual,
                'preview' => $preview,
                'decision' => [
                    'economic_plan' => $plan,
                    'fiscal_action' => $fiscalAction,
                    'notification_recipients' => $input['notification_recipients'] ?? [],
                    'request_signature' => $requestSignature,
                ],
                'economic_action' => $plan['action'],
                'fiscal_action' => $fiscalAction,
                'status' => $status,
                'actor_id' => $resolvedActor['actor_id'],
                'actor_role' => $resolvedActor['actor_role'],
                'correlation_id' => $correlation,
                'reason' => $reason,
            ]);
            $row = $created['row'];
            $uuid = (string) $row['UUID_EVENT'];

            if (!$created['idempotency_reused']) {
                $this->events->appendPhase(
                    $this->db, $uuid, 'CONFIRMATION', 'SUCCEEDED',
                    ['preview_fingerprint' => $actual], $resolvedActor['actor_id']
                );
                $this->events->appendPhase(
                    $this->db, $uuid, 'EVENT', 'COMMITTED',
                    ['parent_uuid_event' => $parentUuid], $resolvedActor['actor_id']
                );

                foreach ($plan['movements'] as $index => $movement) {
                    $type = strtoupper((string) ($movement['type'] ?? ''));
                    $movement['status'] = in_array(
                        $type,
                        $pendingEconomicTypes,
                        true
                    ) ? 'PLANNED' : 'COMMITTED';

                    $this->events->appendEconomicMovement(
                        $this->db,
                        $uuid,
                        $key . '|ECONOMIC|' . ($index + 1),
                        $movement
                    );
                }

                $economicPhaseDetails = $plan;
                $economicPhaseDetails['pending_execution_types'] =
                    $pendingEconomicTypes;

                $this->events->appendPhase(
                    $this->db,
                    $uuid,
                    'ECONOMIC',
                    $pendingEconomicTypes !== []
                        ? 'PENDING_EXECUTION'
                        : 'COMMITTED',
                    $economicPhaseDetails,
                    $resolvedActor['actor_id']
                );

                $this->events->appendPhase(
                    $this->db,
                    $uuid,
                    'FISCAL',
                    $requiresFiscal ? 'PENDING_UC074' : 'NO_EFFECT',
                    [
                        'action' => $fiscalAction,
                        'economic_pending_types' => $pendingEconomicTypes,
                    ],
                    $resolvedActor['actor_id']
                );
            }

            $this->db->commit();

            return $this->statusResult($uuid, (bool) $created['idempotency_reused']);
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function completeFiscal(array $actor, array $input): array
    {
        $resolved = $this->assertActor($actor, true);
        $uuid = strtolower($this->required($input, 'uuid_event', 36));
        $classificationEventUuid = strtolower(
            $this->required($input, 'classification_event_uuid', 36)
        );
        $rectificationUuid = strtolower(
            $this->required($input, 'rectification_invoice_uuid', 36)
        );
        $replacementUuid = strtolower(trim((string) (
            $input['replacement_invoice_uuid'] ?? ''
        )));

        $this->db->beginTransaction();
        try {
            $event = $this->events->findByUuid($this->db, $uuid, true);
            if ($event === null) {
                throw SifException::notFound('Course change event not found');
            }
            $currentStatus = strtoupper((string) $event['STATUS']);
            if ($currentStatus !== 'FISCAL_PENDING') {
                $effect = $this->events->fiscalEffect(
                    $this->db,
                    $uuid
                );
                if ($effect !== null
                    && in_array(
                        $currentStatus,
                        [
                            'ECONOMIC_PENDING',
                            'ACADEMIC_PENDING',
                            'COMMUNICATION_PENDING',
                            'COMPLETED',
                        ],
                        true
                    )
                ) {
                    $storedReplacement = strtolower(trim((string) (
                        $effect['UUID_FACTURA_REEMESA'] ?? ''
                    )));
                    if (hash_equals(
                            strtolower((string) (
                                $effect['CLASSIFICATION_EVENT_UUID'] ?? ''
                            )),
                            $classificationEventUuid
                        )
                        && hash_equals(
                            strtolower((string) (
                                $effect['UUID_FACTURA_RECTIFICATIVA'] ?? ''
                            )),
                            $rectificationUuid
                        )
                        && hash_equals(
                            $storedReplacement,
                            $replacementUuid
                        )
                    ) {
                        $this->db->commit();
                        return $this->statusResult($uuid, true);
                    }

                    throw SifException::conflict(
                        'Course change fiscal evidence is already immutable and differs from the retry'
                    );
                }

                throw SifException::conflict(
                    'Course change is not waiting for fiscal completion'
                );
            }

            $preview = json_decode((string) $event['PREVIEW_JSON'], true);
            if (!is_array($preview)) {
                throw SifException::conflict('Course change preview snapshot is malformed');
            }
            $invoice = is_array($preview['invoice'] ?? null) ? $preview['invoice'] : [];
            $originalUuid = strtolower(trim((string) ($invoice['uuid_factura'] ?? '')));
            if ($originalUuid === '') {
                throw SifException::conflict(
                    'Fiscal course change has no unique original SIF invoice'
                );
            }

            $classification = $this->one(
                'SELECT ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
                        REASON_CODE, CHANGESET_JSON
                 FROM sif_audit_event WHERE UUID_EVENT = ? LIMIT 1',
                [$classificationEventUuid]
            );
            if ($classification === null
                || strtoupper((string) $classification['ACTION']) !== 'FISCAL_CORRECTION_CLASSIFIED'
                || strtoupper((string) $classification['RESULT']) !== 'SUCCEEDED'
                || strtoupper((string) $classification['RESOURCE_TYPE']) !== 'FACTURA'
                || strtolower(trim((string) $classification['RESOURCE_ID'])) !== $originalUuid
            ) {
                throw SifException::conflict(
                    'Fiscal completion is not backed by an approved UC-74 decision for the original invoice'
                );
            }

            $classificationPayload = $this->decodeClassificationEvidence(
                $classification['CHANGESET_JSON'] ?? null
            );
            $classificationDecision = strtoupper(trim((string) (
                $classificationPayload['decision'] ?? ''
            )));
            $classificationSource = strtoupper(trim((string) (
                $classificationPayload['source_uc'] ?? ''
            )));
            $classificationReason = strtoupper(trim((string) (
                $classificationPayload['reason_code'] ?? ''
            )));
            $recordedReason = strtoupper(trim((string) (
                $classification['REASON_CODE'] ?? ''
            )));
            if ($classificationDecision !== 'RECTIFICATION'
                || $classificationSource !== 'UC-74'
                || $classificationReason === ''
                || $recordedReason === ''
                || !hash_equals($recordedReason, $classificationReason)
            ) {
                throw SifException::conflict(
                    'Fiscal completion requires immutable UC-74 rectification classification evidence'
                );
            }

            $rectification = $this->one(
                'SELECT fr.UUID_FACTURA_RECTIFICATIVA
                 FROM factura_rectificacio fr
                 JOIN factura f
                   ON f.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICATIVA
                 WHERE fr.UUID_FACTURA_RECTIFICATIVA = ?
                   AND fr.UUID_FACTURA_RECTIFICADA = ?
                 LIMIT 1',
                [$rectificationUuid, $originalUuid]
            );
            if ($rectification === null) {
                throw SifException::conflict(
                    'Fiscal completion requires a committed rectification linked to the original invoice'
                );
            }

            $rectificationExecution =
                $this->assertUc005RectificationExecutionEvidence(
                    $rectificationUuid,
                    $classificationEventUuid,
                    $classificationReason,
                    (string) $classificationPayload[
                        'correction_fingerprint'
                    ]
                );

            $fiscalAction = strtoupper((string) $event['FISCAL_ACTION']);
            if ($fiscalAction === 'RECTIFY_AND_REISSUE') {
                if ($replacementUuid === '') {
                    throw SifException::validation(
                        'Replacement invoice UUID is required for RECTIFY_AND_REISSUE'
                    );
                }
                if ($replacementUuid === $originalUuid || $replacementUuid === $rectificationUuid) {
                    throw SifException::conflict(
                        'Replacement invoice must be a distinct SIF invoice'
                    );
                }
                $replacement = $this->one(
                    'SELECT UUID_FACTURA, TIPUS_FACTURA, BILLING_NIF_CIF, TOTAL
                     FROM factura WHERE UUID_FACTURA = ? LIMIT 1',
                    [$replacementUuid]
                );
                if ($replacement === null) {
                    throw SifException::conflict('Replacement SIF invoice was not found');
                }
                if (str_starts_with(
                    strtoupper(trim((string) $replacement['TIPUS_FACTURA'])),
                    'R'
                )) {
                    throw SifException::conflict(
                        'Replacement invoice must be a normal SIF invoice, not another rectification'
                    );
                }

                $original = $this->one(
                    'SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA = ? LIMIT 1',
                    [$originalUuid]
                );
                if ($original === null
                    || !$this->sameIdentifier(
                        (string) $original['BILLING_NIF_CIF'],
                        (string) $replacement['BILLING_NIF_CIF']
                    )
                ) {
                    throw SifException::conflict(
                        'Replacement invoice belongs to a different billing holder'
                    );
                }

                $expectedReplacementTotal = trim((string) (
                    $preview['impact']['target_total'] ?? ''
                ));
                if (!$this->sameMoney(
                    $expectedReplacementTotal,
                    (string) $replacement['TOTAL']
                )) {
                    throw SifException::conflict(
                        'Replacement invoice total does not match the confirmed course-change target'
                    );
                }
            } else {
                $replacementUuid = '';
            }

            $evidence = [
                'classification_event_uuid' => $classificationEventUuid,
                'rectification_audit_event_uuid' =>
                    $rectificationExecution['audit_event_uuid'],
                'rectification_operational_event_uuid' =>
                    $rectificationExecution['operational_event_uuid'],
                'correction_fingerprint' =>
                    $classificationPayload['correction_fingerprint'],
                'original_invoice_uuid' => $originalUuid,
                'rectification_invoice_uuid' => $rectificationUuid,
                'replacement_invoice_uuid' => $replacementUuid !== '' ? $replacementUuid : null,
                'fiscal_action' => $fiscalAction,
            ];

            $this->db->prepare(
                'INSERT INTO course_change_fiscal_effect (
                    UUID_EVENT, CLASSIFICATION_EVENT_UUID,
                    RECTIFICATION_AUDIT_EVENT_UUID,
                    RECTIFICATION_OPERATIONAL_EVENT_UUID,
                    UUID_FACTURA_ORIGINAL, UUID_FACTURA_RECTIFICATIVA,
                    UUID_FACTURA_REEMESA, STATUS
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $uuid,
                $classificationEventUuid,
                $rectificationExecution['audit_event_uuid'],
                $rectificationExecution['operational_event_uuid'],
                $originalUuid,
                $rectificationUuid,
                $replacementUuid !== '' ? $replacementUuid : null,
                'VERIFIED',
            ]);

            $nextStatus = $this->events->hasPendingEconomicMovements(
                $this->db,
                $uuid
            ) ? 'ECONOMIC_PENDING' : 'ACADEMIC_PENDING';

            $this->events->transition(
                $this->db,
                $uuid,
                ['FISCAL_PENDING'],
                $nextStatus
            );
            $this->events->appendPhase(
                $this->db, $uuid, 'FISCAL', 'COMPLETED',
                array_merge($evidence, ['next_status' => $nextStatus]),
                $resolved['actor_id']
            );
            $this->db->commit();
            return $this->statusResult($uuid, false);
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Persist the target reserved by the authenticated intranet adapter before
     * any transfer, credit or refund is allowed to run. The adapter must read
     * the inactive target row in the legacy DB and validate its SIF_EVENT
     * marker, holder and destination. SIF cannot query that external DB here.
     */
    public function reserveTarget(array $actor, array $input): array
    {
        $resolved = $this->assertActor($actor, true);
        $uuid = strtolower($this->required($input, 'uuid_event', 36));
        $targetId = $this->positiveInt($input['target_enrollment_id'] ?? null);
        $sourceId = $this->positiveInt($input['source_enrollment_id'] ?? null);
        $targetCourse = $this->required($input, 'target_course', 180);
        $projectionStatus = strtoupper(
            $this->required($input, 'projection_status', 30)
        );
        if ($projectionStatus !== 'INACTIVE') {
            throw SifException::conflict(
                'Course-change target reservation must be inactive in the legacy database'
            );
        }
        if ($targetId === $sourceId) {
            throw SifException::conflict(
                'Course-change source and target enrollment cannot be the same'
            );
        }

        $this->db->beginTransaction();
        try {
            $event = $this->events->findByUuid($this->db, $uuid, true);
            if ($event === null) {
                throw SifException::notFound(
                    'Course change event not found for target reservation'
                );
            }

            $status = strtoupper((string) $event['STATUS']);
            if (!in_array($status, ['ECONOMIC_PENDING', 'ACADEMIC_PENDING'], true)
                || (int) $event['SOURCE_ENROLLMENT_ID'] !== $sourceId
                || !hash_equals((string) $event['TARGET_COURSE'], $targetCourse)
            ) {
                throw SifException::conflict(
                    'Course-change target reservation does not match a pending confirmed event'
                );
            }

            // Serialize competing reservations of the same legacy ID and
            // reject an active course change belonging to another event.
            $this->events->lockEnrollment($this->db, $targetId);
            $collision = $this->db->prepare(
                "SELECT UUID_EVENT FROM course_change_event
                 WHERE (SOURCE_ENROLLMENT_ID = ?
                        OR TARGET_ENROLLMENT_ID = ?)
                   AND STATUS <> 'COMPLETED'
                   AND UUID_EVENT <> ?
                 LIMIT 1 FOR UPDATE"
            );
            $collision->execute([$targetId, $targetId, $uuid]);
            if ($collision->fetchColumn() !== false) {
                throw SifException::conflict(
                    'Another pending course change already owns this target enrollment'
                );
            }

            $storedTarget = (int) ($event['TARGET_ENROLLMENT_ID'] ?? 0);
            if ($storedTarget > 0) {
                if ($storedTarget !== $targetId) {
                    throw SifException::conflict(
                        'Course-change event is already reserved for another target enrollment'
                    );
                }
                $this->db->commit();
                return $this->statusResult($uuid, true);
            }

            $stmt = $this->db->prepare(
                'UPDATE course_change_event
                 SET TARGET_ENROLLMENT_ID = ?
                 WHERE UUID_EVENT = ?
                   AND TARGET_ENROLLMENT_ID IS NULL
                   AND STATUS IN (\'ECONOMIC_PENDING\', \'ACADEMIC_PENDING\')'
            );
            $stmt->execute([$targetId, $uuid]);
            if ($stmt->rowCount() !== 1) {
                throw SifException::conflict(
                    'Course-change target reservation could not be persisted'
                );
            }

            $this->events->appendPhase(
                $this->db,
                $uuid,
                'ACADEMIC',
                'RESERVED',
                [
                    'source_enrollment_id' => $sourceId,
                    'target_enrollment_id' => $targetId,
                    'target_course' => $targetCourse,
                    'projection_status' => 'INACTIVE',
                    'verification_source' => 'INTRANET_LEGACY_DB',
                    'reservation_verified_at' => (new \DateTimeImmutable())
                        ->format(\DateTimeInterface::ATOM),
                ],
                $resolved['actor_id']
            );

            $this->db->commit();
            return $this->statusResult($uuid, false);
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function completeEconomic(array $actor, array $input): array
    {
        $resolved = $this->assertActor($actor, true);
        if ($this->economicExecutor === null) {
            throw SifException::conflict(
                'Course-change economic executor is not configured'
            );
        }

        $uuid = strtolower($this->required($input, 'uuid_event', 36));
        $targetId = $this->positiveInt(
            $input['target_enrollment_id'] ?? null
        );

        return $this->economicExecutor->execute(
            $uuid,
            $targetId,
            $resolved['actor_id'],
            $resolved['actor_role'],
            $input
        );
    }

    public function completeAcademic(array $actor, array $input): array
    {
        $resolved = $this->assertActor($actor, true);
        $uuid = strtolower($this->required($input, 'uuid_event', 36));
        $targetId = $this->positiveInt($input['target_enrollment_id'] ?? null);
        $academic = $input['academic_result'] ?? null;
        if (!is_array($academic)) {
            throw SifException::validation('Academic/Moodle result is required');
        }

        $this->db->beginTransaction();
        try {
            $current = $this->events->findByUuid(
                $this->db,
                $uuid,
                true
            );
            if ($current === null) {
                throw SifException::notFound(
                    'Course change event not found'
                );
            }

            $currentStatus = strtoupper((string) $current['STATUS']);
            $storedTarget = (int) (
                $current['TARGET_ENROLLMENT_ID'] ?? 0
            );
            if ($storedTarget <= 0) {
                throw SifException::conflict(
                    'Course-change academic completion requires a previously reserved target enrollment'
                );
            }
            if ($storedTarget !== $targetId) {
                throw SifException::conflict(
                    'Course change academic target changed'
                );
            }

            if ($currentStatus === 'COMPLETED') {
                $this->db->commit();
                return $this->statusResult($uuid, true);
            }

            if ($currentStatus !== 'ACADEMIC_PENDING') {
                throw SifException::conflict(
                    'Course change is not waiting for academic completion'
                );
            }

            $this->events->transition(
                $this->db, $uuid, ['ACADEMIC_PENDING'], 'COMMUNICATION_PENDING', $targetId
            );
            $this->events->appendPhase(
                $this->db, $uuid, 'ACADEMIC', 'COMPLETED',
                array_merge($academic, ['target_enrollment_id' => $targetId]),
                $resolved['actor_id']
            );

            $row = $this->events->findByUuid($this->db, $uuid, true);
            if ($row === null) {
                throw SifException::notFound('Course change event not found');
            }
            $decision = json_decode((string) $row['DECISION_JSON'], true);
            $recipients = is_array($decision) ? ($decision['notification_recipients'] ?? []) : [];
            $notificationResults = [];
            foreach ((array) $recipients as $index => $recipient) {
                if (!is_array($recipient)) {
                    continue;
                }
                $hash = strtolower(trim((string) ($recipient['recipient_hash'] ?? '')));
                $type = strtoupper(trim((string) ($recipient['recipient_type'] ?? 'STUDENT')));
                if (preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
                    throw SifException::validation('Invalid course-change notification recipient hash');
                }
                $notificationResults[] = $this->notifications->enqueue($this->db, [
                    'idempotency_key' => (string) $row['IDEMPOTENCY_KEY'] . '|NOTIFY|' . ($index + 1),
                    'template_code' => 'COURSE_CHANGE_CONFIRMED',
                    'template_version' => 'UC071-V1',
                    'recipient_type' => $type,
                    'recipient_hash' => $hash,
                    'payload' => [
                        'uuid_event' => $uuid,
                        'source_course' => (string) $row['SOURCE_COURSE'],
                        'target_course' => (string) $row['TARGET_COURSE'],
                        'target_enrollment_id' => $targetId,
                    ],
                    'correlation_id' => (string) $row['CORRELATION_ID'],
                ]);
            }

            $this->events->appendPhase(
                $this->db, $uuid, 'COMMUNICATIONS', 'QUEUED',
                ['notifications' => $notificationResults], $resolved['actor_id']
            );
            $this->events->transition(
                $this->db, $uuid, ['COMMUNICATION_PENDING'], 'COMPLETED'
            );
            $this->db->commit();

            $result = $this->statusResult($uuid, false);
            $result['notifications'] = $notificationResults;
            return $result;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function status(array $actor, array $input): array
    {
        $this->assertActor($actor, false);
        return $this->statusResult(
            strtolower($this->required($input, 'uuid_event', 36)),
            false
        );
    }

    private function statusResult(string $uuid, bool $reused): array
    {
        $row = $this->events->findByUuid($this->db, $uuid);
        if ($row === null) {
            throw SifException::notFound('Course change event not found');
        }
        $status = (string) $row['STATUS'];
        return [
            'ok' => true,
            'uuid_event' => $uuid,
            'status' => $status,
            'next_phase' => match ($status) {
                'FISCAL_PENDING' => 'FISCAL',
                'ECONOMIC_PENDING' => 'ECONOMIC',
                'ACADEMIC_PENDING' => 'ACADEMIC',
                'COMMUNICATION_PENDING' => 'COMMUNICATIONS',
                'COMPLETED' => null,
                default => 'REVIEW',
            },
            'idempotency_reused' => $reused,
            'economic_action' => (string) $row['ECONOMIC_ACTION'],
            'fiscal_action' => (string) $row['FISCAL_ACTION'],
            'source_enrollment_id' => (int) $row['SOURCE_ENROLLMENT_ID'],
            'source_course' => (string) $row['SOURCE_COURSE'],
            'target_course' => (string) $row['TARGET_COURSE'],
            'preview_fingerprint' => (string) $row['PREVIEW_FINGERPRINT'],
            'target_enrollment_id' => $row['TARGET_ENROLLMENT_ID'] === null ? null : (int) $row['TARGET_ENROLLMENT_ID'],
            'parent_uuid_event' => $row['PARENT_UUID_EVENT'] === null ? null : (string) $row['PARENT_UUID_EVENT'],
            'correlation_id' => (string) $row['CORRELATION_ID'],
            'movements' => $this->events->movements($this->db, $uuid),
            'phases' => $this->events->phases($this->db, $uuid),
        ];
    }

    /**
     * Economic movement rows describe the confirmed decision, but these
     * movement types still need a canonical UC-006 executor before academic
     * state may change. Fail closed instead of treating the plan as money
     * already moved.
     */
    private function pendingEconomicExecutionTypes(array $plan): array
    {
        $requiresExecution = [
            'REALLOCATE_COLLECTED_FUNDS',
            'APPLY_CREDIT',
            'REFUND_EXCESS',
            'CREATE_CREDIT_EXCESS',
        ];
        $pending = [];

        foreach ((array) ($plan['movements'] ?? []) as $movement) {
            if (!is_array($movement)) {
                continue;
            }
            $type = strtoupper(trim((string) ($movement['type'] ?? '')));
            if (in_array($type, $requiresExecution, true)) {
                $pending[$type] = true;
            }
        }

        return array_keys($pending);
    }

    /**
     * Bind an idempotent confirmation to the business payload that was
     * accepted before the first economic movement. Do not include transport
     * correlation_id: it is not a financial decision.
     */
    private function confirmedRequestSignature(array $input): string
    {
        $fields = [
            'idempotency_key',
            'expected_preview_fingerprint',
            'source_enrollment_id',
            'source_course',
            'target_course',
            'original_amount',
            'standard_target_amount',
            'proposed_target_amount',
            'paid_amount',
            'management_fee',
            'manual_price_reason',
            'holder_nif_cif',
            'holder_name',
            'discounts',
            'excess_resolution',
            'compensation_amount',
            'uuid_credit',
            'notification_recipients',
            'reason',
        ];
        $stable = [];
        foreach ($fields as $field) {
            $stable[$field] = $input[$field] ?? null;
        }
        $this->sortRecursive($stable);
        return hash('sha256', json_encode(
            $stable,
            JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
                | JSON_THROW_ON_ERROR
        ));
    }

    private function fingerprint(array $preview, array $input): string
    {
        $stable = [
            'source_enrollment_id' => $preview['source_enrollment_id'] ?? null,
            'source_course' => $preview['source_course'] ?? null,
            'target_course' => $preview['target_course'] ?? null,
            'holder' => $preview['holder'] ?? [],
            'invoice_resolution' => $preview['invoice_resolution'] ?? null,
            'invoices' => $preview['invoices'] ?? [],
            'invoice_before_payment' => $preview['invoice_before_payment'] ?? null,
            'original_amount_source' =>
                $preview['original_amount_source'] ?? null,
            'paid_amount_source' =>
                $preview['paid_amount_source'] ?? null,
            'source_funds' => $preview['source_funds'] ?? [],
            'balance' => $preview['balance'] ?? [],
            'discounts' => $preview['discounts'] ?? [],
            'impact' => $preview['impact'] ?? [],
            'manual_price_reason' => $input['manual_price_reason'] ?? null,
        ];
        $this->sortRecursive($stable);
        return hash('sha256', json_encode(
            $stable,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        ));
    }

    private function assertUc005RectificationExecutionEvidence(
        string $rectificationUuid,
        string $classificationEventUuid,
        string $classificationReason,
        string $correctionFingerprint
    ): array {
        $stmt = $this->db->prepare(
            "SELECT UUID_EVENT, RESULT, REASON_CODE, CHANGESET_JSON
             FROM sif_audit_event
             WHERE ACTION = 'RECTIFICATION_CONFIRM'
               AND RESOURCE_TYPE = 'FACTURA'
               AND RESOURCE_ID = ?
               AND RESULT IN ('SUCCEEDED', 'REUSED')
             ORDER BY ID"
        );
        $stmt->execute([$rectificationUuid]);
        $auditRows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $auditEventUuid = '';
        foreach ($auditRows as $audit) {
            $reason = strtoupper(trim((string) (
                $audit['REASON_CODE'] ?? ''
            )));
            if ($reason === ''
                || !hash_equals($classificationReason, $reason)
            ) {
                continue;
            }

            try {
                $changeset = json_decode(
                    (string) ($audit['CHANGESET_JSON'] ?? ''),
                    true,
                    64,
                    JSON_THROW_ON_ERROR
                );
            } catch (\JsonException) {
                continue;
            }
            if (!is_array($changeset)
                || !is_array($changeset['classification'] ?? null)
            ) {
                continue;
            }

            $terminalClassification = $changeset['classification'];
            $terminalDecisionEvent = strtolower(trim((string) (
                $terminalClassification['decision_event_uuid'] ?? ''
            )));
            $terminalCorrectionFingerprint = strtolower(trim((string) (
                $terminalClassification['correction_fingerprint'] ?? ''
            )));

            if (!hash_equals(
                    strtolower($classificationEventUuid),
                    $terminalDecisionEvent
                )
                || !hash_equals(
                    strtolower($correctionFingerprint),
                    $terminalCorrectionFingerprint
                )
            ) {
                continue;
            }

            $auditEventUuid = strtolower(trim((string) (
                $audit['UUID_EVENT'] ?? ''
            )));
            if ($auditEventUuid !== '') {
                break;
            }
        }

        if ($auditEventUuid === '') {
            throw SifException::conflict(
                'Fiscal completion requires terminal UC-005 audit evidence linked to the approved UC-74 decision'
            );
        }

        $operational = $this->one(
            "SELECT UUID_OPERATIONAL_EVENT
             FROM operational_event
             WHERE OPERATION_TYPE = 'RECTIFICATION'
               AND UUID_FACTURA = ?
               AND STATUS IN ('COMMITTED', 'REUSED')
               AND REASON_CODE = ?
             ORDER BY ID DESC
             LIMIT 1",
            [$rectificationUuid, $classificationReason]
        );
        $operationalEventUuid = strtolower(trim((string) (
            $operational['UUID_OPERATIONAL_EVENT'] ?? ''
        )));
        if ($operationalEventUuid === '') {
            throw SifException::conflict(
                'Fiscal completion requires terminal UC-005 operational evidence'
            );
        }

        return [
            'audit_event_uuid' => $auditEventUuid,
            'operational_event_uuid' => $operationalEventUuid,
        ];
    }

    private function decodeClassificationEvidence(mixed $value): array
    {
        if (!is_string($value) || trim($value) === '') {
            throw SifException::conflict('UC-74 classification evidence is empty');
        }

        try {
            $decoded = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC-74 classification evidence is malformed');
        }

        $classification = is_array($decoded)
            ? ($decoded['classification'] ?? null)
            : null;
        if (!is_array($classification)) {
            throw SifException::conflict(
                'UC-74 classification evidence has no immutable classification payload'
            );
        }

        $fingerprint = strtolower(trim((string) (
            $decoded['correction_fingerprint']
            ?? $classification['correction_fingerprint']
            ?? ''
        )));
        if (preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
            throw SifException::conflict(
                'UC-74 classification evidence has no valid correction fingerprint'
            );
        }
        $classification['correction_fingerprint'] = $fingerprint;

        return $classification;
    }

    private function sameIdentifier(string $left, string $right): bool
    {
        $normalize = static fn (string $value): string => strtoupper(
            preg_replace('/[^A-Z0-9]/i', '', trim($value))
        );

        $left = $normalize($left);
        $right = $normalize($right);

        return $left !== '' && $right !== '' && hash_equals($left, $right);
    }

    private function sameMoney(string $left, string $right): bool
    {
        $normalize = static function (string $value): ?int {
            $value = str_replace(',', '.', trim($value));
            if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $value) !== 1) {
                return null;
            }
            [$whole, $decimals] = array_pad(explode('.', $value, 2), 2, '');
            $decimals = str_pad($decimals, 2, '0');

            return ((int) $whole * 100) + (int) substr($decimals, 0, 2);
        };

        $leftCents = $normalize($left);
        $rightCents = $normalize($right);

        return $leftCents !== null
            && $rightCents !== null
            && $leftCents === $rightCents;
    }

    private function one(string $sql, array $params): ?array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function sortRecursive(array &$value): void
    {
        foreach ($value as &$item) {
            if (is_array($item)) {
                $this->sortRecursive($item);
            }
        }
        unset($item);
        if (!array_is_list($value)) {
            ksort($value);
        }
    }

    private function assertActor(array $actor, bool $write): array
    {
        $actorId = trim((string) ($actor['actor_id'] ?? ''));
        $roles = $this->normalizeRoles((array) ($actor['roles'] ?? []));
        if ($actorId === '' || $roles === []) {
            throw SifException::forbidden('Authenticated course-change actor is required');
        }
        if (mb_strlen($actorId, 'UTF-8') > 100) {
            throw SifException::validation('Course-change actor ID is too long');
        }
        foreach ($roles as $role) {
            if (mb_strlen($role, 'UTF-8') > 100) {
                throw SifException::validation('Course-change actor role is too long');
            }
        }
        if ($write && ($this->writeRoles === [] || array_intersect($roles, $this->writeRoles) === [])) {
            throw SifException::forbidden('Course-change write role is not authorized');
        }
        return [
            'actor_id' => $actorId,
            'actor_role' => $roles[0] ?? null,
            'roles' => $roles,
        ];
    }

    private function normalizeRoles(array $roles): array
    {
        $out = [];
        foreach ($roles as $role) {
            $role = strtoupper(trim((string) $role));
            if ($role !== '') {
                $out[$role] = true;
            }
        }
        return array_keys($out);
    }

    private function required(array $input, string $field, int $max): string
    {
        $value = trim((string) ($input[$field] ?? ''));
        if ($value === '' || mb_strlen($value, 'UTF-8') > $max) {
            throw SifException::validation('Invalid course-change field: ' . $field);
        }
        return $value;
    }

    private function positiveInt(mixed $value): int
    {
        $text = trim((string) $value);
        if (!ctype_digit($text) || (int) $text <= 0) {
            throw SifException::validation('Invalid target enrollment id');
        }
        return (int) $text;
    }
}
