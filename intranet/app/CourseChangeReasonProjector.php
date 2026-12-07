<?php
declare(strict_types=1);

/**
 * UC-071: project a COMPLETED SIF course-change event into the administrative
 * INTRANET reason history. The SIF remains authoritative for financial/fiscal
 * effects. This class is staged only; no legacy endpoint is enabled by adding it.
 */
final class CourseChangeReasonProjector
{
    /**
     * @return array{uuid:string, source:int, target:int, reason:string, actor:string, correlation:string, reason_code:?string}
     */
    public static function normalize(array $event): array
    {
        if (strtoupper(trim((string) ($event['status'] ?? ''))) !== 'COMPLETED') {
            throw new DomainException('Only a completed SIF course change may be projected');
        }

        $uuid = strtolower(trim((string) ($event['uuid_event'] ?? '')));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $uuid) !== 1) {
            throw new DomainException('Invalid SIF course change event UUID');
        }
        $source = filter_var($event['source_enrollment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $target = filter_var($event['target_enrollment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($source === false || $target === false) {
            throw new DomainException('Completed course change requires both enrollment IDs');
        }
        if ($source === $target) {
            throw new DomainException('Course change requires distinct source and target enrollments');
        }

        $reason = trim((string) ($event['reason'] ?? ''));
        $actor = trim((string) ($event['actor_id'] ?? ''));
        $correlation = trim((string) ($event['correlation_id'] ?? ''));
        $reasonCode = trim((string) ($event['reason_code'] ?? ''));

        if ($reason === '' || self::unicodeLength($reason) > 500) {
            throw new DomainException('Invalid course change reason');
        }
        if ($actor === '' || self::unicodeLength($actor) > 100) {
            throw new DomainException('Invalid course change actor');
        }
        if ($correlation === '' || self::unicodeLength($correlation) > 120) {
            throw new DomainException('Invalid course change correlation');
        }
        if (self::unicodeLength($reasonCode) > 60) {
            throw new DomainException('Invalid optional course change reason code');
        }
        return [
            'uuid' => $uuid,
            'source' => (int) $source,
            'target' => (int) $target,
            'reason' => $reason,
            'actor' => $actor,
            'correlation' => $correlation,
            'reason_code' => $reasonCode === '' ? null : $reasonCode,
        ];
    }

    /** Validate code points without requiring the optional mbstring extension. */
    private static function unicodeLength(string $value): int
    {
        $n = preg_match_all('/./us', $value);
        if ($n === false) {
            throw new DomainException('Invalid UTF-8 in course change reason fields');
        }
        return $n;
    }

    /**
     * The caller must authenticate/authorize the actor and check the SIF result.
     * The unique nullable SIF_UUID_EVENT index is mandatory: without it this
     * upsert would not be idempotent. No cross-database FK is introduced.
     *
     * @throws Throwable On any SQL failure or conflicting replay; caller must
     *                   reconcile with SIF instead of silently reporting success.
     */
    public static function persist(mysqli $db, array $event): int
    {
        $data = self::normalize($event);
        if (!$db->set_charset('utf8mb4')) {
            throw new RuntimeException('Cannot select utf8mb4 for course change history');
        }

        $source = $data['source'];
        $target = $data['target'];
        $uuid = $data['uuid'];
        $reason = $data['reason'];
        $actor = $data['actor'];
        $correlation = $data['correlation'];
        $reasonCode = $data['reason_code'];
        // ANTIBUG is a legacy required integer without a documented taxonomy.
        // Zero means "not populated by this SIF projection", not a date or code.
        $legacyAntibug = 0;

        if (!$db->begin_transaction()) {
            throw new RuntimeException('Cannot begin course change reason projection transaction');
        }
        try {
            $stmt = $db->prepare(
                'INSERT INTO motiu_canvi
                 (ID_INSC, DETAILS, ANTIBUG, SIF_UUID_EVENT, ID_INSC_DESTI,
                  ACTOR_ID, CORRELATION_ID, REASON_CODE, OCCURRED_AT)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6))
                 ON DUPLICATE KEY UPDATE ID = LAST_INSERT_ID(ID)'
            );
            if (!$stmt) {
                throw new RuntimeException('Cannot prepare course change history insert');
            }
            try {
                $stmt->bind_param(
                    'isisisss',
                    $source,
                    $reason,
                    $legacyAntibug,
                    $uuid,
                    $target,
                    $actor,
                    $correlation,
                    $reasonCode
                );
                if (!$stmt->execute()) {
                    throw new RuntimeException('Cannot insert or reuse course change reason');
                }
            } finally {
                $stmt->close();
            }

            $stmt = $db->prepare(
                'SELECT ID, ID_INSC, ID_INSC_DESTI, DETAILS, ACTOR_ID, CORRELATION_ID, REASON_CODE
                 FROM motiu_canvi WHERE SIF_UUID_EVENT = ? FOR UPDATE'
            );
            if (!$stmt) {
                throw new RuntimeException('Cannot inspect persisted course change history');
            }
            try {
                $stmt->bind_param('s', $uuid);
                if (!$stmt->execute()) {
                    throw new RuntimeException('Cannot load course change reason');
                }
                $stmt->bind_result($id, $dbSource, $dbTarget, $dbReason, $dbActor, $dbCorrelation, $dbReasonCode);
                if (!$stmt->fetch()) {
                    throw new RuntimeException('Missing course change history after insert');
                }
            } finally {
                $stmt->close();
            }

            if ((int) $dbSource !== $source || (int) $dbTarget !== $target
                || (string) $dbReason !== $reason || (string) $dbActor !== $actor
                || (string) $dbCorrelation !== $correlation
                || $dbReasonCode !== $reasonCode) {
                throw new DomainException('SIF event UUID already belongs to a different administrative payload');
            }
            if (!$db->commit()) {
                throw new RuntimeException('Cannot commit course change reason projection');
            }
            return (int) $id;
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }
}
