<?php
/**
 * Read-only UC-108 coordinator: pessimistically recheck under the same named lock
 * and transaction that a future INSERT would use. Never grants permission to write.
 * The caller provides an open DB connection; no email/HTTP/Moodle side effects.
 */
final class Uc108EnrollmentReadCoordinator
{
    public static function inspect(object $db, array $command, int $timeoutSeconds = 10): array
    {
        // The initial read resolves a course from the trusted, active URL.
        // It is NOT transactionally authoritative and may race with other writers.
        $preflight = Uc108LegacyRegistrationReadModel::inspect($db, $command);
        if (($preflight['decision'] ?? '') !== 'CANDIDATE_UNVERIFIED') {
            return self::response(self::allowKnownDecision($preflight['decision'] ?? null, 'REVIEW_INVALID_PREFLIGHT'), 'PREFLIGHT_ONLY');
        }

        $course = $preflight['courseCode'] ?? null;
        $type = $command['documentType'] ?? null;
        $document = $command['document'] ?? null;
        if (!is_string($course) || trim($course) === '' || !is_string($type) || !is_string($document)) {
            return self::response('REVIEW_INVALID_PREFLIGHT', 'PREFLIGHT_ONLY');
        }

        return Uc108AtomicEnrollment::run(
            $db,
            $course,
            $type,
            $document,
            static function (object $lockedDb) use ($command, $course): array {
                // Re-resolve both route and enrollment AFTER acquiring the lock.
                $current = Uc108LegacyRegistrationReadModel::inspect($lockedDb, $command);
                if (($current['decision'] ?? '') === 'REJECT_COURSE_MISMATCH') {
                    return self::response('REVIEW_COURSE_CHANGED_UNDER_LOCK', 'UNDER_LOCK');
                }
                if (($current['decision'] ?? '') === 'CANDIDATE_UNVERIFIED') {
                    $recheckedCode = $current['courseCode'] ?? null;
                    if (!is_string($recheckedCode) || !hash_equals($course, $recheckedCode)) {
                        return self::response('REVIEW_COURSE_CHANGED_UNDER_LOCK', 'UNDER_LOCK');
                    }
                    return self::response('CANDIDATE_UNVERIFIED', 'UNDER_LOCK');
                }
                return self::response(self::allowKnownDecision($current['decision'] ?? null, 'REVIEW_INVALID_RECHECK'), 'UNDER_LOCK');
            },
            $timeoutSeconds
        );
    }

    private static function allowKnownDecision(mixed $decision, string $fallback): string
    {
        $known = [
            'DUPLICATE_ACTIVE', 'REVIEW_INACTIVE_REGISTRATION',
            'REVIEW_UNKNOWN_ENROLLMENT_STATE', 'REVIEW_MULTIPLE_REGISTRATIONS',
            'REVIEW_ROUTE_NOT_UNIQUE_OR_MISSING', 'REVIEW_COURSE_NOT_UNIQUE_OR_INACTIVE',
            'REJECT_COURSE_MISMATCH',
        ];
        return is_string($decision) && in_array($decision, $known, true) ? $decision : $fallback;
    }

    private static function response(string $decision, string $phase): array
    {
        return ['decision' => $decision, 'phase' => $phase, 'writeAllowed' => false];
    }
}
